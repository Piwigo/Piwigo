<?php
// +-----------------------------------------------------------------------+
// | This file is part of Piwigo.                                          |
// |                                                                       |
// | For copyright and license information, please view the COPYING.txt    |
// | file that was distributed with this source code.                      |
// +-----------------------------------------------------------------------+

if (!defined('PHPWG_ROOT_PATH'))
{
  die('Hacking attempt!');
}

include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');

// +-----------------------------------------------------------------------+
// | Check Access and exit when user status is not ok                      |
// +-----------------------------------------------------------------------+

if (!$conf['enable_synchronization'])
{
  die('synchronization is disabled');
}

check_status(ACCESS_ADMINISTRATOR);

if (!is_numeric($_GET['site']))
{
  die ('site param missing or invalid');
}
$site_id = $_GET['site'];

$query='
SELECT galleries_url
  FROM '.SITES_TABLE.'
  WHERE id = '.$site_id;
list($site_url) = pwg_db_fetch_row(pwg_query($query));
if (!isset($site_url))
{
  die('site '.$site_id.' does not exist');
}
$site_is_remote = url_is_remote($site_url);

list($dbnow) = pwg_db_fetch_row(pwg_query('SELECT NOW();'));
define('CURRENT_DATE', $dbnow);

$error_labels = array(
  'PWG-UPDATE-1' => array(
    l10n('wrong filename'),
    l10n('The name of directories and files must be composed of letters, numbers, "-", "_" or "."')
    ),
  'PWG-ERROR-NO-FS' => array(
    l10n('File/directory read error'),
    l10n('The file or directory cannot be accessed (either it does not exist or the access is denied)')
    ),
  );
$errors = array();
$infos = array();

if ($site_is_remote)
{
  fatal_error('remote sites not supported');
}
else
{
  include_once( PHPWG_ROOT_PATH.'admin/site_reader_local.php');
  $site_reader = new LocalSiteReader($site_url);
}

if (isset($page['no_md5sum_number']))
{
  $template->assign(
    array(
      'save_error' => '<a href="admin.php?page=batch_manager&amp;filter=prefilter-no_sync_md5sum">'.l10n('Some checksums are missing.').'<i class="icon-right"></i></a>',
    )
  );

}

// +-----------------------------------------------------------------------+
// | tabs                                                                  |
// +-----------------------------------------------------------------------+

include_once(PHPWG_ROOT_PATH.'admin/include/tabsheet.class.php');
$my_base_url = get_root_url().'admin.php?page=';

$tabsheet = new tabsheet();
$tabsheet->set_id('site_update');
$tabsheet->select('synchronization');
$tabsheet->assign();

// +-----------------------------------------------------------------------+
// | Quick sync                                                            |
// +-----------------------------------------------------------------------+

if (isset($_GET['quick_sync']))
{
  check_pwg_token();

  $_POST['sync'] = 'files';
  $_POST['display_info'] = '1';
  $_POST['add_to_caddie'] = '1';
  $_POST['privacy_level'] = '0';
  $_POST['sync_meta'] = '1';
  $_POST['simulate'] = '0';
  $_POST['subcats-included'] = '1';
  $_POST['submit'] = 'Quick Local Synchronization';
}

$general_failure = true;
if (isset($_POST['submit']))
{

  if ($site_reader->open())
  {
    $general_failure = false;
  }

  // shall we simulate only
  if (isset($_POST['simulate']) and $_POST['simulate'] == 1)
  {
    $simulate = true;
  }
  else
  {
    $simulate = false;
  }
}

// +-----------------------------------------------------------------------+
// |                      directories / categories                         |
// +-----------------------------------------------------------------------+
if (isset($_POST['submit'])
    and ($_POST['sync'] == 'dirs' or $_POST['sync'] == 'files'))
{
  $counts['new_categories'] = 0;
  $counts['del_categories'] = 0;
  $counts['del_elements'] = 0;
  $counts['new_elements'] = 0;
  $counts['upd_elements'] = 0;
}


if (isset($_POST['submit'])
    and ($_POST['sync'] == 'dirs' or $_POST['sync'] == 'files')
    and !$general_failure)
{
  $start = get_moment();
  // which categories to update ?
  $query = '
SELECT id, uppercats, global_rank, status, visible
  FROM '.CATEGORIES_TABLE.'
  WHERE dir IS NOT NULL
    AND site_id = '.$site_id;
  if (isset($_POST['cat']) and is_numeric($_POST['cat']))
  {
    if (isset($_POST['subcats-included']) and $_POST['subcats-included'] == 1)
    {
      $query.= '
    AND uppercats '.DB_REGEX_OPERATOR.' \'(^|,)'.$_POST['cat'].'(,|$)\'
';
    }
    else
    {
      $query.= '
    AND id = '.$_POST['cat'].'
';
    }
  }
  $db_categories = hash_from_query($query, 'id');

  // get categort full directories in an array for comparison with file
  // system directory tree
  $db_fulldirs = get_fulldirs(array_keys($db_categories));

  // what is the base directory to search file system sub-directories ?
  if (isset($_POST['cat']) and is_numeric($_POST['cat']))
  {
    $basedir = $db_fulldirs[$_POST['cat']];
  }
  else
  {
    $basedir = preg_replace('#/*$#', '', $site_url);
  }

  // we need to have fulldirs as keys to make efficient comparison
  $db_fulldirs = array_flip($db_fulldirs);

  // finding next rank for each id_uppercat. By default, each category id
  // has 1 for next rank on its sub-categories to create
  $next_rank['NULL'] = 1;

  $query = '
SELECT id
  FROM '.CATEGORIES_TABLE;
  $result = pwg_query($query);
  while ($row = pwg_db_fetch_assoc($result))
  {
    $next_rank[$row['id']] = 1;
  }

  // let's see if some categories already have some sub-categories...
  $query = '
SELECT id_uppercat, MAX(`rank`)+1 AS next_rank
  FROM '.CATEGORIES_TABLE.'
  GROUP BY id_uppercat';
  $result = pwg_query($query);
  while ($row = pwg_db_fetch_assoc($result))
  {
    // for the id_uppercat NULL, we write 'NULL' and not the empty string
    if (!isset($row['id_uppercat']) or $row['id_uppercat'] == '')
    {
      $row['id_uppercat'] = 'NULL';
    }
    $next_rank[$row['id_uppercat']] = $row['next_rank'];
  }

  // next category id available
  $next_id = pwg_db_nextval('id', CATEGORIES_TABLE);

  // retrieve sub-directories fulldirs from the site reader
  $fs_fulldirs = $site_reader->get_full_directories($basedir);

  // get_full_directories doesn't include the base directory, so if it's a
  // category directory, we need to include it in our array
  if (isset($_POST['cat']))
  {
    $fs_fulldirs[] = $basedir;
  }
  // If $_POST['subcats-included'] != 1 ("Search in sub-albums" is unchecked)
  // $db_fulldirs doesn't include any subdirectories and $fs_fulldirs does
  // So $fs_fulldirs will be limited to the selected basedir
  // (if that one is in $fs_fulldirs)
  if (!isset($_POST['subcats-included']) or $_POST['subcats-included'] != 1)
  {
    $fs_fulldirs = array_intersect($fs_fulldirs, array_keys($db_fulldirs));
  }
  $inserts = array();
  // new categories are the directories not present yet in the database
  foreach (array_diff($fs_fulldirs, array_keys($db_fulldirs)) as $fulldir)
  {
    $dir = basename($fulldir);
    if (preg_match($conf['sync_chars_regex'], $dir))
    {
      $insert = array(
        'id'          => $next_id++,
        'dir'         => $dir,
        'name'        => str_replace('_', ' ', $dir),
        'site_id'     => $site_id,
        'commentable' =>
          boolean_to_string($conf['newcat_default_commentable']),
        'status'      => $conf['newcat_default_status'],
        'visible'     => boolean_to_string($conf['newcat_default_visible']),
        );

      if (isset($db_fulldirs[dirname($fulldir)]))
      {
        $parent = $db_fulldirs[dirname($fulldir)];

        $insert['id_uppercat'] = $parent;
        $insert['uppercats'] =
          $db_categories[$parent]['uppercats'].','.$insert['id'];
        $insert['rank'] = $next_rank[$parent]++;
        $insert['global_rank'] =
          $db_categories[$parent]['global_rank'].'.'.$insert['rank'];
        if ('private' == $db_categories[$parent]['status'])
        {
          $insert['status'] = 'private';
        }
        if ('false' == $db_categories[$parent]['visible'])
        {
          $insert['visible'] = 'false';
        }
      }
      else
      {
        $insert['uppercats'] = $insert['id'];
        $insert['rank'] = $next_rank['NULL']++;
        $insert['global_rank'] = $insert['rank'];
      }

      $inserts[] = $insert;
      $infos[] = array(
          'path' => $fulldir,
          'info' => l10n('added'),
          );

      // add the new category to $db_categories and $db_fulldirs array
      $db_categories[$insert['id']] =
        array(
          'id' => $insert['id'],
          'parent' => (isset($parent)) ? $parent : Null,
          'status' => $insert['status'],
          'visible' => $insert['visible'],
          'uppercats' => $insert['uppercats'],
          'global_rank' => $insert['global_rank']
          );
      $db_fulldirs[$fulldir] = $insert['id'];
      $next_rank[$insert['id']] = 1;
    }
    else
    {
      $errors[] = array(
        'path' => $fulldir,
        'type' => 'PWG-UPDATE-1'
        );
    }
  }

  if (count($inserts) > 0)
  {
    if (!$simulate)
    {
      $dbfields = array(
        'id','dir','name','site_id','id_uppercat','uppercats','commentable',
        'visible','status','rank','global_rank'
        );
      mass_inserts(CATEGORIES_TABLE, $dbfields, $inserts);

      // add default permissions to categories
      $category_ids = array();
      $category_up = array();
      foreach ($inserts as $category)
      {
        $category_ids[] = $category['id'];
        if (!empty($category['id_uppercat']))
        {
          $category_up[] = $category['id_uppercat'];
        }
      }

      pwg_activity('album', $category_ids, 'add', array('sync'=>true));

      $category_up=implode(',',array_unique($category_up));
      if ($conf['inheritance_by_default'] and !empty($category_up))
      {
        $query = '
          SELECT *
          FROM '.GROUP_ACCESS_TABLE.'
          WHERE cat_id IN ('.$category_up.')
        ;';
        $result = pwg_query($query);
        if (!empty($result))
        {
          $granted_grps = array();
          while ($row = pwg_db_fetch_assoc($result))
          {
            if (!isset($granted_grps[$row['cat_id']]))
            {
              $granted_grps[$row['cat_id']]=array();
            }
            // TODO: explanaition
            array_push(
              $granted_grps,
              array(
                $row['cat_id'] => array_push($granted_grps[$row['cat_id']],$row['group_id'])
              )
            );
          }
        }
        $query = '
          SELECT *
          FROM '.USER_ACCESS_TABLE.'
          WHERE cat_id IN ('.$category_up.')
        ;';
        $result = pwg_query($query);
        if (!empty($result))
        {
          $granted_users = array();
          while ($row = pwg_db_fetch_assoc($result))
          {
            if (!isset($granted_users[$row['cat_id']]))
            {
              $granted_users[$row['cat_id']]=array();
            }
            // TODO: explanaition
            array_push(
              $granted_users,
              array(
                $row['cat_id'] => array_push($granted_users[$row['cat_id']],$row['user_id'])
              )
            );
          }
        }
        $insert_granted_users=array();
        $insert_granted_grps=array();
        foreach ($category_ids as $ids)
        {
          $parent_id=$db_categories[$ids]['parent'];
          while (in_array($parent_id, $category_ids))
          {
            $parent_id= $db_categories[$parent_id]['parent'];
          }
          if ($db_categories[$ids]['status']=='private' and !is_null($parent_id))
          {
            if (isset($granted_grps[$parent_id]))
            {
              foreach ($granted_grps[$parent_id] as $granted_grp)
              {
                $insert_granted_grps[] = array(
                  'group_id' => $granted_grp,
                  'cat_id' => $ids
                  );
              }
            }
            if (isset($granted_users[$parent_id]))
            {
              foreach ($granted_users[$parent_id] as $granted_user)
              {
                $insert_granted_users[] = array(
                  'user_id' => $granted_user,
                  'cat_id' => $ids
                  );
              }
            }
          }
        }
        mass_inserts(GROUP_ACCESS_TABLE, array('group_id','cat_id'), $insert_granted_grps);
        $insert_granted_users=array_unique($insert_granted_users, SORT_REGULAR);
        mass_inserts(USER_ACCESS_TABLE, array('user_id','cat_id'), $insert_granted_users);
      }
      else
      {
        add_permission_on_category($category_ids, get_admins());
      }
    }

    $counts['new_categories'] = count($inserts);
  }

  // to delete categories
  $to_delete = array();
  $to_delete_derivative_dirs = array();
  
  foreach (array_diff(array_keys($db_fulldirs), $fs_fulldirs) as $fulldir)
  {
    $to_delete[] = $db_fulldirs[$fulldir];
    unset($db_fulldirs[$fulldir]);
    
    $infos[] = array(
      'path' => $fulldir,
      'info' => l10n('deleted')
      );
      
    if (substr_compare($fulldir, '../', 0, 3)==0)
    {
      $fulldir = substr($fulldir, 3);
    }
    $to_delete_derivative_dirs[] = PHPWG_ROOT_PATH.PWG_DERIVATIVE_DIR.$fulldir;
  }
  
  if (count($to_delete) > 0)
  {
    if (!$simulate)
    {
      delete_categories($to_delete);
      foreach($to_delete_derivative_dirs as $to_delete_dir)
      {
        if (is_dir($to_delete_dir))
        {
          clear_derivative_cache_rec($to_delete_dir, '#.+#');
        }
      }
    }
    $counts['del_categories'] = count($to_delete);
  }

  $template->append('footer_elements', '<!-- scanning dirs : '
    . get_elapsed_time($start, get_moment())
    . ' -->' );
}
// +-----------------------------------------------------------------------+
// |                           files / elements                            |
// +-----------------------------------------------------------------------+
if (isset($_POST['submit']) and $_POST['sync'] == 'files'
      and !$general_failure)
{
  $start_files = get_moment();
  $start= $start_files;

  $fs = $site_reader->get_elements($basedir);

  $template->append('footer_elements', '<!-- get_elements: '
    . get_elapsed_time($start, get_moment())
    . ' -->' );

  $cat_ids = array_diff(array_keys($db_categories), $to_delete);

  $db_elements = array();

  if (count($cat_ids) > 0)
  {
    $query = '
SELECT id, path
  FROM '.IMAGES_TABLE.'
  WHERE storage_category_id IN ('
      .wordwrap(
        implode(', ', $cat_ids),
        160,
        "\n"
        ).')';
    $db_elements = simple_hash_from_query($query, 'id', 'path');
  }

  // next element id available
  $next_element_id = pwg_db_nextval('id', IMAGES_TABLE);

  $start = get_moment();

  $inserts = array();
  $insert_links = array();
  $insert_formats = array();
  $formats_to_delete = array();
  $formats_to_update = array();

  foreach (array_diff(array_keys($fs), $db_elements) as $path)
  {
    $insert = array();
    // storage category must exist
    $dirname = dirname($path);
    if (!isset($db_fulldirs[$dirname]))
    {
      continue;
    }
    $filename = basename($path);
    if (!preg_match($conf['sync_chars_regex'], $filename))
    {
      $errors[] = array(
        'path' => $path,
        'type' => 'PWG-UPDATE-1'
        );

      continue;
    }

    $insert = array(
      'id'             => $next_element_id++,
      'file'           => pwg_db_real_escape_string($filename),
      'name'           => pwg_db_real_escape_string(get_name_from_file($filename)),
      'date_available' => CURRENT_DATE,
      'path'           => pwg_db_real_escape_string($path),
      'representative_ext'  => $fs[$path]['representative_ext'],
      'storage_category_id' => $db_fulldirs[$dirname],
      'added_by'       => $user['id'],
      );

    if ( $_POST['privacy_level']!=0 )
    {
      $insert['level'] = $_POST['privacy_level'];
    }

    $inserts[] = $insert;

    $insert_links[] = array(
      'image_id'    => $insert['id'],
      'category_id' => $insert['storage_category_id'],
      );

    $infos[] = array(
      'path' => $insert['path'],
      'info' => l10n('added')
      );

    if ($conf['enable_formats'])
    {
      // only insert from a complete inventory under the photo's own
      // name, and only when one spelling of the extension exists:
      // anything else is left for a later synchronization instead of
      // guessing between distinct files or spellings
      $inventory = $fs[$path]['formats'];
      if ($inventory['complete'] and !$inventory['ambiguous'])
      {
        $fs_by_lower_ext = array();
        foreach ($inventory['formats'] as $ext => $filesize)
        {
          $fs_by_lower_ext[strtolower($ext)][] = array(
            'ext' => $ext,
            'filesize' => $filesize,
            );
        }
        $fallback_lower_ext = array();
        foreach ($inventory['fallback_formats'] as $ext => $filesize)
        {
          $fallback_lower_ext[strtolower($ext)] = true;
        }
        foreach ($fs_by_lower_ext as $lower_ext => $spellings)
        {
          if (count($spellings) > 1 or isset($fallback_lower_ext[$lower_ext]))
          {
            continue;
          }
          $insert_formats[] = array(
            'image_id' => $insert['id'],
            'ext' => $spellings[0]['ext'],
            'filesize' => $spellings[0]['filesize'],
            );

          $infos[] = array(
            'path' => $insert['path'],
            'info' => l10n('format %s added', $spellings[0]['ext'])
            );
        }
      }
    }

    $caddiables[] = $insert['id'];
  }

  // search new/removed formats on photos already registered in database
  if ($conf['enable_formats'])
  {
    $db_elements_flip = array_flip($db_elements);

    $existing_ids = array();
  
    foreach (array_intersect_key($fs, $db_elements_flip) as $path => $existing)
    {
      $existing_ids[] = $db_elements_flip[$path];
    }

    $logger->debug('existing_ids', 'sync', $existing_ids);

    if (count($existing_ids) > 0)
    {
      $db_formats = array();

      // find formats for existing photos (already in database)
      $query = '
SELECT *
  FROM '.IMAGE_FORMAT_TABLE.'
  WHERE image_id IN ('.implode(',', $existing_ids).')
;';
      $result = pwg_query($query);
      while ($row = pwg_db_fetch_assoc($result))
      {
        $db_formats[$row['image_id']][] = $row;
      }

      // Extensions are compared case-insensitively: the spelling in
      // the database and the spelling on disk may differ ("CR2" in
      // the database, "cr2" on disk, or the other way round), but
      // they are the same format. A single row is updated to the
      // spelling found on disk, because downloads build the file
      // path from the stored extension.
      //
      // Nothing is guessed, though. A row whose exact file exists
      // is always kept as it is, even when another spelling of the
      // same extension also exists as a distinct file. Duplicate
      // rows differing only by case are all left untouched, as
      // before. And when the inventory is incomplete (pwg_format
      // could not be listed), ambiguous (several spellings of the
      // photo name or of the extension) or only found under another
      // spelling of the photo name, the format is skipped entirely:
      // absence from such an inventory does not prove the file is
      // gone, so it must not delete or rename the row.
      foreach ($existing_ids as $image_id)
      {
        $path = $db_elements[$image_id];
        $inventory = $fs[$path]['formats'];

        $fs_by_lower_ext = array();
        foreach ($inventory['formats'] as $ext => $filesize)
        {
          $fs_by_lower_ext[strtolower($ext)][] = array(
            'ext' => $ext,
            'filesize' => $filesize,
            );
        }

        $fallback_lower_ext = array();
        foreach ($inventory['fallback_formats'] as $ext => $filesize)
        {
          $fallback_lower_ext[strtolower($ext)] = true;
        }

        $db_by_lower_ext = array();
        if (isset($db_formats[$image_id]))
        {
          foreach ($db_formats[$image_id] as $row)
          {
            $db_by_lower_ext[strtolower($row['ext'])][] = $row;
          }
        }

        $format_dir = dirname($path).'/pwg_format';
        $filename_wo_ext = get_filename_wo_extension(basename($path));

        foreach ($db_by_lower_ext as $lower_ext => $rows)
        {
          if (count($rows) > 1)
          {
            continue;
          }
          $row = $rows[0];

          // keep the exact row when its file is there, whatever the
          // inventory says: this also covers an execute-only
          // pwg_format directory, where listing fails but probing
          // the known file name still works
          if (is_file($format_dir.'/'.$filename_wo_ext.'.'.$row['ext']))
          {
            continue;
          }

          // a file under another spelling of the photo name still
          // belongs to this format, so keep the row as it is
          if (isset($fallback_lower_ext[$lower_ext]))
          {
            continue;
          }

          if (!isset($fs_by_lower_ext[$lower_ext]))
          {
            if (!$inventory['complete'] or $inventory['ambiguous'])
            {
              continue;
            }
            $formats_to_delete[] = $row['format_id'];
            $infos[] = array(
              'path' => $path,
              'info' => l10n('format %s removed', $row['ext'])
              );
            continue;
          }

          if (!$inventory['complete'] or count($fs_by_lower_ext[$lower_ext]) > 1)
          {
            continue;
          }

          $fs_format = $fs_by_lower_ext[$lower_ext][0];
          if ($row['ext'] !== $fs_format['ext'])
          {
            $formats_to_update[] = array(
              'format_id' => $row['format_id'],
              'ext' => $fs_format['ext'],
              'filesize' => $fs_format['filesize'],
              );
            $infos[] = array(
              'path' => $path,
              'info' => l10n('format %s updated', $fs_format['ext'])
              );
          }
        }

        foreach ($fs_by_lower_ext as $lower_ext => $spellings)
        {
          if (!isset($db_by_lower_ext[$lower_ext]) and $inventory['complete']
              and !$inventory['ambiguous'] and !isset($fallback_lower_ext[$lower_ext])
              and count($spellings) == 1)
          {
            $insert_formats[] = array(
              'image_id' => $image_id,
              'ext' => $spellings[0]['ext'],
              'filesize' => $spellings[0]['filesize'],
              );
            $infos[] = array(
              'path' => $path,
              'info' => l10n('format %s added', $spellings[0]['ext'])
              );
          }
        }
      }
    }
  }

  
  if (!$simulate)
  {
    // inserts all new elements
    if (count($inserts) > 0)
    {
      mass_inserts(
        IMAGES_TABLE,
        array_keys($inserts[0]),
        $inserts
        );
      
      // inserts all links between new elements and their storage category
      mass_inserts(
        IMAGE_CATEGORY_TABLE,
        array_keys($insert_links[0]),
        $insert_links
        );

      pwg_activity('photo', $caddiables, 'add', array('sync'=>true));

      // add new photos to caddie
      if (isset($_POST['add_to_caddie']) and $_POST['add_to_caddie'] == 1)
      {
        fill_caddie($caddiables);
      }
    }
      
    // inserts all formats
    if (count($insert_formats) > 0)
    {
      mass_inserts(
        IMAGE_FORMAT_TABLE,
        array_keys($insert_formats[0]),
        $insert_formats
        );
    }

    if (count($formats_to_delete) > 0)
    {
      $query = '
DELETE
  FROM '.IMAGE_FORMAT_TABLE.'
  WHERE format_id IN ('.implode(',', $formats_to_delete).')
;';
      pwg_query($query);
    }

    if (count($formats_to_update) > 0)
    {
      mass_updates(
        IMAGE_FORMAT_TABLE,
        array(
          'primary' => array('format_id'),
          'update'  => array('ext', 'filesize'),
          ),
        $formats_to_update
        );
    }
  }

  $counts['new_elements'] = count($inserts);

  // delete elements that are in database but not in the filesystem
  $to_delete_elements = array();
  foreach (array_diff($db_elements, array_keys($fs)) as $path)
  {
    $to_delete_elements[] = array_search($path, $db_elements);
    $infos[] = array(
      'path' => $path,
      'info' => l10n('deleted')
      );
  }
  if (count($to_delete_elements) > 0)
  {
    if (!$simulate)
    {
      delete_elements($to_delete_elements);
    }
    $counts['del_elements'] = count($to_delete_elements);
  }

  $template->append('footer_elements', '<!-- scanning files : '
    . get_elapsed_time($start_files, get_moment())
    . ' -->' );
}

// +-----------------------------------------------------------------------+
// |                          synchronize files                            |
// +-----------------------------------------------------------------------+
if (isset($_POST['submit'])
    and ($_POST['sync'] == 'dirs' or $_POST['sync'] == 'files')
    and !$general_failure )
{
  if (!$simulate)
  {
    $start = get_moment();
    update_category('all');
    $template->append('footer_elements', '<!-- update_category(all) : '
      . get_elapsed_time($start,get_moment())
      . ' -->' );
    $start = get_moment();
    update_global_rank();
    $template->append('footer_elements', '<!-- ordering categories : '
      . get_elapsed_time($start, get_moment())
      . ' -->');
  }

  if ($_POST['sync'] == 'files')
  {
    $start = get_moment();
    $opts['category_id'] = '';
    $opts['recursive'] = true;
    if (isset($_POST['cat']))
    {
      $opts['category_id'] = $_POST['cat'];
      if (!isset($_POST['subcats-included']) or $_POST['subcats-included'] != 1)
      {
        $opts['recursive'] = false;
      }
    }
    $files = get_filelist($opts['category_id'], $site_id,
                          $opts['recursive'],
                          false);
    $template->append('footer_elements', '<!-- get_filelist : '
      . get_elapsed_time($start, get_moment())
      . ' -->');
    $start = get_moment();

    $datas = array();
    foreach ( $files as $id=>$file )
    {
      $file = $file['path'];
      $data = $site_reader->get_element_update_attributes($file);
      if ( !is_array($data) )
      {
        continue;
      }

      $data['id']=$id;
      $datas[] = $data;
    } // end foreach file

    $counts['upd_elements'] = count($datas);
    if (!$simulate and count($datas)>0 )
    {
      mass_updates(
        IMAGES_TABLE,
        // fields
        array(
          'primary' => array('id'),
          'update'  => $site_reader->get_update_attributes(),
          ),
        $datas
        );
    }
    $template->append('footer_elements', '<!-- update files : '
      . get_elapsed_time($start,get_moment())
      . ' -->');
  }// end if sync files
}

// +-----------------------------------------------------------------------+
// |                          synchronize files                            |
// +-----------------------------------------------------------------------+
if (isset($_POST['submit'])
    and ($_POST['sync'] == 'dirs' or $_POST['sync'] == 'files'))
{
  $template->assign(
    'update_result',
    array(
      'NB_NEW_CATEGORIES'=>$counts['new_categories'],
      'NB_DEL_CATEGORIES'=>$counts['del_categories'],
      'NB_NEW_ELEMENTS'=>$counts['new_elements'],
      'NB_DEL_ELEMENTS'=>$counts['del_elements'],
      'NB_UPD_ELEMENTS'=>$counts['upd_elements'],
      'NB_ERRORS'=>count($errors),
      ));
}

// +-----------------------------------------------------------------------+
// |                          synchronize metadata                         |
// +-----------------------------------------------------------------------+
if (isset($_POST['submit']) and isset($_POST['sync_meta'])
         and !$general_failure)
{
  // sync only never synchronized files ?
  $opts['only_new'] = isset($_POST['meta_all']) ? false : true;
  $opts['category_id'] = '';
  $opts['recursive'] = true;

  if (isset($_POST['cat']))
  {
    $opts['category_id'] = $_POST['cat'];
    // recursive ?
    if (!isset($_POST['subcats-included']) or $_POST['subcats-included'] != 1)
    {
      $opts['recursive'] = false;
    }
  }
  $start = get_moment();
  $files = get_filelist($opts['category_id'], $site_id,
                        $opts['recursive'],
                        $opts['only_new']);

  $template->append('footer_elements', '<!-- get_filelist : '
    . get_elapsed_time($start, get_moment())
    . ' -->');

  $start = get_moment();
  $datas = array();
  $tags_of = array();

  foreach ( $files as $id => $element_infos )
  {
    $data = $site_reader->get_element_metadata($element_infos);

    if ( is_array($data) )
    {
      $data['date_metadata_update'] = CURRENT_DATE;
      $data['id']=$id;
      $datas[] = $data;

      foreach (array('keywords', 'tags') as $key)
      {
        if (isset($data[$key]))
        {
          if (!isset($tags_of[$id]))
          {
            $tags_of[$id] = array();
          }

          foreach (explode(',', $data[$key]) as $tag_name)
          {
            $tags_of[$id][] = tag_id_from_tag_name($tag_name);
          }
        }
      }
    }
    else
    {
      $errors[] = array(
        'path' => $element_infos['path'],
        'type' => 'PWG-ERROR-NO-FS'
        );
    }
  }

  if (!$simulate)
  {
    if (count($datas) > 0)
    {
      mass_updates(
        IMAGES_TABLE,
        // fields
        array(
          'primary' => array('id'),
          'update'  => array_unique(
            array_merge(
              array_diff(
                $site_reader->get_metadata_attributes(),
                // keywords and tags fields are managed separately
                array('keywords', 'tags')
                ),
              array('date_metadata_update'))
            )
          ),
        $datas,
        isset($_POST['meta_empty_overrides']) ? 0 : MASS_UPDATES_SKIP_EMPTY
        );
    }
    set_tags_of($tags_of);
  }

  $template->append('footer_elements', '<!-- metadata update : '
    . get_elapsed_time($start, get_moment())
    . ' -->');

  $template->assign(
    'metadata_result',
    array(
      'NB_ELEMENTS_DONE' => count($datas),
      'NB_ELEMENTS_CANDIDATES' => count($files),
      'NB_ERRORS' => count($errors),
      ));
}

// +-----------------------------------------------------------------------+
// |                        template initialization                        |
// +-----------------------------------------------------------------------+
$template->set_filenames(array('update'=>'site_update.tpl'));
$result_title = '';
if (isset($simulate) and $simulate)
{
  $result_title.= '['.l10n('Simulation').'] ';
}

// used_metadata string is displayed to inform admin which metadata will be
// used from files for synchronization
$used_metadata = implode( ', ', $site_reader->get_metadata_attributes());
if ($site_is_remote and !isset($_POST['submit']) )
{
  $used_metadata.= ' + ...';
}

$template->assign(
  array(
    'SITE_URL'=>$site_url,
    'U_SITE_MANAGER'=> get_root_url().'admin.php?page=site_manager',
    'L_RESULT_UPDATE'=>$result_title.l10n('Search for new images in the directories'),
    'L_RESULT_METADATA'=>$result_title.l10n('Metadata synchronization results'),
    'METADATA_LIST' => $used_metadata,
    'U_HELP' => get_root_url().'admin/popuphelp.php?page=synchronize',
    'ADMIN_PAGE_TITLE' => l10n('Synchronize'),
    ));

// +-----------------------------------------------------------------------+
// |                        introduction : choices                         |
// +-----------------------------------------------------------------------+
if (isset($_POST['submit']))
{
  $tpl_introduction = array(
      'sync'  => $_POST['sync'],
      'sync_meta'  => isset($_POST['sync_meta']) ? true : false,
      'display_info' => isset($_POST['display_info']) and $_POST['display_info']==1,
      'add_to_caddie' => isset($_POST['add_to_caddie']) and $_POST['add_to_caddie']==1,
      'subcats_included' => isset($_POST['subcats-included']) and $_POST['subcats-included']==1,
      'privacy_level_selected' => (int)@$_POST['privacy_level'],
      'meta_all'  => isset($_POST['meta_all']) ? true : false,
      'meta_empty_overrides'  => isset($_POST['meta_empty_overrides']) ? true : false,
    );

  if (isset($_POST['cat']) and is_numeric($_POST['cat']))
  {
    $cat_selected = array($_POST['cat']);
  }
  else
  {
    $cat_selected = array();
  }
}
else
{
  $tpl_introduction = array(
      'sync'  => 'dirs',
      'sync_meta'  => true,
      'display_info' => false,
      'add_to_caddie' => false,
      'subcats_included' => true,
      'privacy_level_selected' => 0,
      'meta_all'  => false,
      'meta_empty_overrides'  => false,
    );

  $cat_selected = array();

  if (isset($_GET['cat_id']))
  {
    check_input_parameter('cat_id', $_GET, false, PATTERN_ID);

    $cat_selected = array($_GET['cat_id']);
    $tpl_introduction['sync'] = 'files';
  }
}

$tpl_introduction['privacy_level_options'] = get_privacy_level_options();

$template->assign('introduction', $tpl_introduction);

$query = '
SELECT id,name,uppercats,global_rank
  FROM '.CATEGORIES_TABLE.'
  WHERE site_id = '.$site_id;
display_select_cat_wrapper($query,
                           $cat_selected,
                           'category_options',
                           false);


if (count($errors) > 0)
{
  foreach ($errors as $error)
  {
    $template->append(
      'sync_errors',
      array(
        'ELEMENT' => $error['path'],
        'LABEL' => $error['type'].' ('.$error_labels[$error['type']][0].')'
        ));
  }

  foreach ($error_labels as $error_type=>$error_description)
  {
    $template->append(
      'sync_error_captions',
      array(
        'TYPE' => $error_type,
        'LABEL' => $error_description[1]
        ));
  }
}

if (count($infos) > 0
    and isset($_POST['display_info'])
    and $_POST['display_info'] == 1)
{
  foreach ($infos as $info)
  {
    $template->append(
      'sync_infos',
      array(
        'ELEMENT' => $info['path'],
        'LABEL' => $info['info']
        ));
  }
}

// +-----------------------------------------------------------------------+
// |                          sending html code                            |
// +-----------------------------------------------------------------------+
$template->assign_var_from_handle('ADMIN_CONTENT', 'update');
?>
