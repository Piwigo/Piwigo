<?php
// +-----------------------------------------------------------------------+
// | This file is part of Piwigo.                                          |
// |                                                                       |
// | For copyright and license information, please view the COPYING.txt    |
// | file that was distributed with this source code.                      |
// +-----------------------------------------------------------------------+

// provides data for site synchronization from the local file system
class LocalSiteReader
{

var $site_url;

function __construct($url)
{
  $this->site_url = $url;
  global $conf;
  if (!isset($conf['flip_file_ext']))
  {
    $conf['flip_file_ext'] = array_flip($conf['file_ext']);
  }
  if (!isset($conf['flip_picture_ext']))
  {
    $conf['flip_picture_ext'] = array_flip($conf['picture_ext']);
  }
}

/**
 * Is this local site ok ?
 *
 * @return true on success, false otherwise
 */
function open()
{
  global $errors;

  if (!is_dir($this->site_url))
  {
    $errors[] = array(
      'path' => $this->site_url,
      'type' => 'PWG-ERROR-NO-FS'
      );

    return false;
  }

  return true;
}

// retrieve file system sub-directories fulldirs
function get_full_directories($basedir)
{
  $fs_fulldirs = get_fs_directories($basedir);
  return $fs_fulldirs;
}

/**
 * Returns an array with all file system files according to $conf['file_ext']
 * and $conf['picture_ext']
 * @param string $path recurse in this directory
 * @return array like "pic.jpg"=>array('representative_ext'=>'jpg' ... )
 */
function get_elements($path)
{
  global $conf;

  $subdirs = array();
  $fs = array();
  if (is_dir($path) && $contents = opendir($path) )
  {
    while (($node = readdir($contents)) !== false)
    {
      if ($node == '.' or $node == '..') continue;

      if (is_file($path.'/'.$node))
      {
        $extension = strtolower(get_extension($node));
        $filename_wo_ext = get_filename_wo_extension($node);

        if ( isset($conf['flip_file_ext'][$extension]) )
        {
          $representative_ext = null;
          if (! isset($conf['flip_picture_ext'][$extension]) )
          {
            $representative_ext = $this->get_representative_ext($path, $filename_wo_ext);
          }

          $fs[ $path.'/'.$node ] = array('representative_ext' => $representative_ext);

          if ($conf['enable_formats'])
          {
            $fs[ $path.'/'.$node ]['formats'] = $this->get_formats($path, $filename_wo_ext);
          }
        }
      }
      else if (is_dir($path.'/'.$node)
               and $node != 'pwg_high'
               and $node != 'pwg_representative'
               and $node != 'pwg_format'
               and $node != 'thumbnail' )
      {
        $subdirs[] = $node;
      }
    } //end while readdir
    closedir($contents);

    foreach ($subdirs as $subdir)
    {
      $tmp_fs = $this->get_elements($path.'/'.$subdir);
      $fs = array_merge($fs, $tmp_fs);
    }
    ksort($fs);
  } //end if is_dir
  return $fs;
}

// returns the name of the attributes that are supported for
// files update/synchronization
function get_update_attributes()
{
  return array('representative_ext');
}

function get_element_update_attributes($file)
{
  global $conf;
  $data = array();

  $filename = basename($file);
  $extension = get_extension($filename);

  $representative_ext = null;
  if (! isset($conf['flip_picture_ext'][$extension]) )
  {
    $dirname = dirname($file);
    $filename_wo_ext = get_filename_wo_extension($filename);
    $representative_ext = $this->get_representative_ext($dirname, $filename_wo_ext);
  }

  $data['representative_ext'] = $representative_ext;
  return $data;
}

// returns the name of the attributes that are supported for
// metadata update/synchronization according to configuration
function get_metadata_attributes()
{
  return get_sync_metadata_attributes();
}

// returns a hash of attributes (metadata+filesize+width,...) for file
function get_element_metadata($infos)
{
  return get_sync_metadata($infos);
}


//-------------------------------------------------- private functions --------
function get_representative_ext($path, $filename_wo_ext)
{
  global $conf;
  $base_test = $path.'/pwg_representative/'.$filename_wo_ext.'.';
  foreach ($conf['picture_ext'] as $ext)
  {
    $test = $base_test.$ext;
    if (is_file($test))
    {
      return $ext;
    }
  }
  return null;
}

function get_formats($path, $filename_wo_ext)
{
  global $conf;

  // The extension on disk may use another case than $conf['format_ext']
  // (cameras write .CR2, uploads are stored as .cr2), so scan the
  // pwg_format directory and match extensions case-insensitively.
  // The returned keys are the spellings found on disk, because the
  // database row must match the file name for downloads to work.
  // A configured extension may itself contain a dot (for example
  // "cmyk.jpg"), so match the whole configured suffix after the
  // photo name instead of splitting the file name at its last dot.
  //
  // The result also says how much the inventory can be trusted:
  // - "complete" is false when pwg_format exists but cannot be
  //   listed (for example an execute-only directory). The formats
  //   then come from directly probing the configured, lowercase and
  //   uppercase spellings under the photo's own name, which can
  //   prove a file exists but never that one does not, so callers
  //   must not delete or rename rows from such an inventory.
  // - "fallback_formats" holds files found only under another
  //   spelling of the photo name (IMG_5993.CR2 for img_5993.jpg).
  //   That proves a format exists, so its row must be kept, but a
  //   row pointing at img_5993.CR2 would not find the file, so
  //   callers must not insert or rename rows from it.
  // - "ambiguous" is true when several other spellings of the
  //   photo name have format files, so which of them belong to
  //   this photo cannot be told.
  // Several spellings of one extension under the same name (both
  // photo.CR2 and photo.cr2) are all returned; deciding between
  // distinct files is left to the caller.
  $authorized_ext = array();
  foreach ($conf['format_ext'] as $ext)
  {
    if (!isset($authorized_ext[strtolower($ext)]))
    {
      $authorized_ext[strtolower($ext)] = $ext;
    }
  }

  $format_dir = $path.'/pwg_format';
  if (!is_dir($format_dir))
  {
    return array(
      'complete' => true,
      'ambiguous' => false,
      'formats' => array(),
      'fallback_formats' => array(),
      );
  }

  // get_formats is called once per photo, so index the pwg_format
  // directory once instead of scanning it again for every photo.
  // The index maps a lowercase photo name to the format files
  // found for it, each with its actual name and extension spelling.
  // Photo names are prefixed so that names such as "01" and "1"
  // stay distinct keys. A directory that cannot be listed is not
  // cached: caching the empty result would make every format in it
  // look deleted for the rest of the synchronization.
  static $index_of = array();
  $cache_key = $format_dir.'|'.implode('|', array_keys($authorized_ext));
  if (!isset($index_of[$cache_key]))
  {
    $contents = @opendir($format_dir);
    if (false === $contents)
    {
      $formats = array();
      foreach ($authorized_ext as $lower_ext => $configured_ext)
      {
        $spellings = array_unique(array(
          $configured_ext,
          $lower_ext,
          strtoupper($lower_ext),
          ));
        foreach ($spellings as $ext)
        {
          $test = $format_dir.'/'.$filename_wo_ext.'.'.$ext;
          if (is_file($test))
          {
            $formats[$ext] = floor(filesize($test) / 1024);
          }
        }
      }
      return array(
        'complete' => false,
        'ambiguous' => false,
        'formats' => $formats,
        'fallback_formats' => array(),
        );
    }

    $index = array();
    while (($node = readdir($contents)) !== false)
    {
      if (!is_file($format_dir.'/'.$node))
      {
        continue;
      }
      foreach ($authorized_ext as $lower_ext => $configured_ext)
      {
        $suffix = '.'.$lower_ext;
        if (strlen($node) <= strlen($suffix))
        {
          continue;
        }
        if (strtolower(substr($node, -strlen($suffix))) !== $suffix)
        {
          continue;
        }
        $basename = substr($node, 0, -strlen($suffix));
        $index['photo:'.strtolower($basename)][] = array(
          'basename' => $basename,
          'ext' => substr($node, strlen($basename) + 1),
          );
      }
    }
    closedir($contents);
    $index_of[$cache_key] = $index;
  }

  $entries = array();
  if (isset($index_of[$cache_key]['photo:'.strtolower($filename_wo_ext)]))
  {
    $entries = $index_of[$cache_key]['photo:'.strtolower($filename_wo_ext)];
  }

  $formats = array();
  $fallback_formats = array();
  $fallback_basenames = array();
  foreach ($entries as $entry)
  {
    $file = $format_dir.'/'.$entry['basename'].'.'.$entry['ext'];
    if ($entry['basename'] === $filename_wo_ext)
    {
      $formats[$entry['ext']] = floor(filesize($file) / 1024);
    }
    else
    {
      $fallback_basenames[$entry['basename']] = true;
      $fallback_formats[$entry['ext']] = floor(filesize($file) / 1024);
    }
  }

  return array(
    'complete' => true,
    'ambiguous' => count($fallback_basenames) > 1,
    'formats' => $formats,
    'fallback_formats' => $fallback_formats,
    );
}
}
?>