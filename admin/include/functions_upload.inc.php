<?php
// +-----------------------------------------------------------------------+
// | This file is part of Piwigo.                                          |
// |                                                                       |
// | For copyright and license information, please view the COPYING.txt    |
// | file that was distributed with this source code.                      |
// +-----------------------------------------------------------------------+

include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');
include_once(PHPWG_ROOT_PATH.'admin/include/image.class.php');
include_once(PHPWG_ROOT_PATH.'include/svg-sanitizer.php');

// add default event handler for image and thumbnail resize
add_event_handler('upload_image_resize', 'pwg_image_resize');
add_event_handler('upload_thumbnail_resize', 'pwg_image_resize');

function get_upload_form_config()
{
  // default configuration for upload
  $upload_form_config = array(
    'original_resize' => array(
      'default' => false,
      'can_be_null' => false,
      ),

    'original_resize_maxwidth' => array(
      'default' => 2000,
      'min' => 500,
      'max' => 20000,
      'pattern' => '/^\d+$/',
      'can_be_null' => false,
      'error_message' => l10n('The original maximum width must be a number between %d and %d'),
      ),

    'original_resize_maxheight' => array(
      'default' => 2000,
      'min' => 300,
      'max' => 20000,
      'pattern' => '/^\d+$/',
      'can_be_null' => false,
      'error_message' => l10n('The original maximum height must be a number between %d and %d'),
      ),

    'original_resize_quality' => array(
      'default' => 95,
      'min' => 50,
      'max' => 98,
      'pattern' => '/^\d+$/',
      'can_be_null' => false,
      'error_message' => l10n('The original image quality must be a number between %d and %d'),
      ),
    );

  return $upload_form_config;
}

function save_upload_form_config($data, &$errors=array(), &$form_errors=array())
{
  if (!is_array($data) or empty($data))
  {
    return false;
  }

  $upload_form_config = get_upload_form_config();
  $updates = array();

  foreach ($data as $field => $value)
  {
    if (!isset($upload_form_config[$field]))
    {
      continue;
    }
    if (is_bool($upload_form_config[$field]['default']))
    {
      if (isset($value))
      {
        $value = true;
      }
      else
      {
        $value = false;
      }

      $updates[] = array(
        'param' => $field,
        'value' => boolean_to_string($value)
        );
    }
    elseif ($upload_form_config[$field]['can_be_null'] and empty($value))
    {
      $updates[] = array(
        'param' => $field,
        'value' => 'false'
        );
    }
    else
    {
      $min = $upload_form_config[$field]['min'];
      $max = $upload_form_config[$field]['max'];
      $pattern = $upload_form_config[$field]['pattern'];

      if (preg_match($pattern, $value) and $value >= $min and $value <= $max)
      {
         $updates[] = array(
          'param' => $field,
          'value' => $value
          );
      }
      else
      {
        $errors[] = sprintf(
          $upload_form_config[$field]['error_message'],
          $min, $max
          );

        $form_errors[$field] = '['.$min.' .. '.$max.']';
      }
    }
  }

  if (count($errors) == 0)
  {
    mass_updates(
      CONFIG_TABLE,
      array(
        'primary' => array('param'),
        'update' => array('value')
        ),
      $updates
      );
    return true;
  }

  return false;
}

function add_uploaded_file($source_filepath, $original_filename=null, $categories=null, $level=null, $image_id=null, $original_md5sum=null)
{
  // 1) move uploaded file to upload/2010/01/22/20100122003814-449ada00.jpg
  //
  // 2) keep/resize original
  //
  // 3) register in database

  global $conf, $user, $logger;

  if (!is_null($original_filename))
  {
    $original_filename = htmlspecialchars($original_filename);
  }

  if (isset($original_md5sum))
  {
    $md5sum = $original_md5sum;
  }
  else
  {
    $md5sum = md5_file($source_filepath);
  }

  // we only try to detect duplicate on a new image, not when updating an existing image
  if (!isset($image_id) and $conf['upload_detect_duplicate'])
  {
    $query = '
SELECT
    id
  FROM '. IMAGES_TABLE .'
  WHERE md5sum = \''.$md5sum.'\'
;';
    $images_found = query2array($query);

    if (count($images_found) > 0)
    {
      $image_id = $images_found[0]['id'];
      $logger->info('['.__FUNCTION__.'] image already exist #'.$image_id.', we delete the newly uploaded file : '.$source_filepath);
      unlink($source_filepath);

      // if the destination category is already linked to this photo, no worry,
      // associate_images_to_categories perfectly handles this case
      add_uploaded_file_add_to_categories($image_id, $categories);

      // TODO should we update level? If yes, then we should invalidate_user_cache

      return $image_id;
    }
  }

  $file_path = null;

  if (isset($image_id))
  {
    // this photo already exists, we update it
    $query = '
SELECT
    path
  FROM '.IMAGES_TABLE.'
  WHERE id = '.$image_id.'
;';
    $result = pwg_query($query);
    while ($row = pwg_db_fetch_assoc($result))
    {
      $file_path = $row['path'];
    }

    if (!isset($file_path))
    {
      die('['.__FUNCTION__.'] this photo does not exist in the database');
    }

    // the new file is saved with the path of the current one: what matters is
    // the extension of the path, not the extension of the uploaded file. This
    // check must come before the deletion of the current file.
    if ('svg' == strtolower(get_extension($file_path)))
    {
      check_uploaded_svg($source_filepath, $original_filename);
    }

    // delete all physical files related to the photo (thumbnail, web site, HD)
    delete_element_files(array($image_id));
  }
  else
  {
    // this photo is new

    // current date
    list($dbnow) = pwg_db_fetch_row(pwg_query('SELECT NOW();'));
    list($year, $month, $day) = preg_split('/[^\d]/', $dbnow, 4);

    // upload directory hierarchy
    $upload_dir = sprintf(
      PHPWG_ROOT_PATH.$conf['upload_dir'].'/%s/%s/%s',
      $year,
      $month,
      $day
      );

    // compute file path
    $date_string = preg_replace('/[^\d]/', '', $dbnow);
    $random_string = substr($md5sum, 0, 4).'%s';
    $filename_wo_ext = $date_string.'-'.$random_string;
    $file_path = $upload_dir.'/'.$filename_wo_ext.'.';

    $authorized_file_extensions = $conf['upload_form_all_types'] ? $conf['file_ext'] : $conf['picture_ext'];

    $original_extension = strtolower(get_extension($original_filename));

    if (!in_array($original_extension, $authorized_file_extensions))
    {
      unlink($source_filepath);

      $error_msg = 'forbidden file type';

      if (defined('IN_WS'))
      {
        global $service;
        $service->sendResponse(new PwgError(415, $error_msg));
        exit;
      }

      die($error_msg);
    }

    pwg_check_real_extension($source_filepath, $original_filename, true);

    if ('svg' == $original_extension)
    {
      check_uploaded_svg($source_filepath, $original_filename);
    }

    $file_extension_replace_by = array(
      'jpeg' => 'jpg',
    );

    $file_path .= $file_extension_replace_by[$original_extension] ?? $original_extension;

    prepare_directory($upload_dir);

    $file_path_pattern = $file_path;
    do
    {
      // we generate a random string for each upload. If the user uploads
      // the same photo twice at the same time (same timestamp, same md5sum)
      // we still want the path to be unique.
      $file_path = sprintf($file_path_pattern, substr(bin2hex(random_bytes(4)), 0, 4));
    }
    while (file_exists($file_path));
  }

  if (is_uploaded_file($source_filepath))
  {
    move_uploaded_file($source_filepath, $file_path);
  }
  else
  {
    rename($source_filepath, $file_path);
  }
  @chmod($file_path, 0644);

  // handle the uploaded file type by potentially making a
  // pwg_representative file.
  $representative_ext = trigger_change('upload_file', null, $file_path);

  $logger->info("Handling " . (string)$file_path . " got " . (string)$representative_ext);
  
  // If it is set to either true (the file didn't need a
  // representative generated) or false (the generation of the
  // representative failed), set it to null because we have no
  // representative file.
  if (is_bool($representative_ext)) {
    $representative_ext = null;
  }
  
  if (pwg_image::get_library() != 'gd')
  {
    if ($conf['original_resize'])
    {
      $need_resize = need_resize($file_path, $conf['original_resize_maxwidth'], $conf['original_resize_maxheight']);

      if ($need_resize)
      {
        $img = new pwg_image($file_path);

        $img->pwg_resize(
          $file_path,
          $conf['original_resize_maxwidth'],
          $conf['original_resize_maxheight'],
          $conf['original_resize_quality'],
          $conf['upload_form_automatic_rotation'],
          false
          );

        $img->destroy();
      }
    }
  }

  // we need to save the rotation angle in the database to compute
  // width/height of "multisizes"
  $rotation_angle = pwg_image::get_rotation_angle($file_path);
  $rotation = pwg_image::get_rotation_code_from_angle($rotation_angle);

  $file_infos = pwg_image_infos($file_path);

  if (isset($image_id))
  {
    $update = array(
      'file' => pwg_db_real_escape_string(isset($original_filename) ? $original_filename : basename($file_path)),
      'filesize' => $file_infos['filesize'],
      'width' => $file_infos['width'],
      'height' => $file_infos['height'],
      'md5sum' => $md5sum,
      'added_by' => $user['id'],
      'rotation' => $rotation,
      );

    if (isset($level))
    {
      $update['level'] = $level;
    }

    single_update(
      IMAGES_TABLE,
      $update,
      array('id' => $image_id)
      );
  }
  else
  {
    // database registration
    $file = pwg_db_real_escape_string(isset($original_filename) ? $original_filename : basename($file_path));
    $insert = array(
      'file' => $file,
      'name' => get_name_from_file($file),
      'date_available' => $dbnow,
      'path' => preg_replace('#^'.preg_quote(PHPWG_ROOT_PATH).'#', '', $file_path),
      'filesize' => $file_infos['filesize'],
      'width' => $file_infos['width'],
      'height' => $file_infos['height'],
      'md5sum' => $md5sum,
      'added_by' => $user['id'],
      'rotation' => $rotation,
      );

    if (isset($level))
    {
      $insert['level'] = $level;
    }

    if (isset($representative_ext))
    {
      $insert['representative_ext'] = $representative_ext;
    }

    single_insert(IMAGES_TABLE, $insert);

    $image_id = pwg_db_insert_id(IMAGES_TABLE);
    pwg_activity('photo', $image_id, 'add');
  }

  add_uploaded_file_add_to_categories($image_id, $categories);

  // update metadata from the uploaded file (exif/iptc)
  if ($conf['use_exif'] and !function_exists('exif_read_data'))
  {
    $conf['use_exif'] = false;
  }
  sync_metadata(array($image_id));

  // cache a derivative
  $query = '
SELECT
    id,
    path,
    representative_ext
  FROM '.IMAGES_TABLE.'
  WHERE id = '.$image_id.'
;';
  $image_infos = pwg_db_fetch_assoc(pwg_query($query));
  $src_image = new SrcImage($image_infos);

  set_make_full_url();
  // in case we are on uploadify.php, we have to replace the false path
  $derivative_url = preg_replace('#admin/include/i#', 'i', DerivativeImage::url(IMG_MEDIUM, $src_image));
  unset_make_full_url();

  $logger->info(__FUNCTION__.' : force cache generation, derivative_url = '.$derivative_url);

  fetchRemote($derivative_url, $dest);

  trigger_notify('loc_end_add_uploaded_file', $image_infos);

  return $image_id;
}

/**
 * Checks for malicious code inside an uploaded SVG. If an issue is found, the
 * uploaded file is deleted and the script stops with an error message.
 *
 * @since 17
 * @param string $source_filepath
 * @param string $original_filename
 */
function check_uploaded_svg($source_filepath, $original_filename)
{
  $issues = validate_svg(file_get_contents($source_filepath));

  if ('' == $issues)
  {
    return;
  }

  $error_msg = 'Invalid SVG "'.htmlspecialchars((string)$original_filename).'" '.$issues;
  unlink($source_filepath);

  if (defined('IN_WS'))
  {
    global $service;
    $service->sendResponse(new PwgError(415, $error_msg));
    exit;
  }

  die($error_msg);
}

function add_uploaded_file_add_to_categories($image_id, $categories)
{
  global $conf;

  if (!isset($conf['lounge_active']))
  {
    conf_update_param('lounge_active', false, true);
  }

  if (!$conf['lounge_active'])
  {
    // check if we need to use the lounge from now
    list($nb_photos) = pwg_db_fetch_row(pwg_query('SELECT COUNT(*) FROM '.IMAGES_TABLE.';'));
    if ($nb_photos >= $conf['lounge_activate_threshold'])
    {
      conf_update_param('lounge_active', true, true);
    }
  }

  if (isset($categories) and count($categories) > 0)
  {
    if ($conf['lounge_active'])
    {
      fill_lounge(array($image_id), $categories);
    }
    else
    {
      associate_images_to_categories(array($image_id), $categories);
    }
  }

  if (!$conf['lounge_active'])
  {
    invalidate_user_cache();
  }
}

function add_format($source_filepath, $format_ext, $format_of)
{
  // 1) find infos about the extended image
  //
  // 2) move uploaded file to upload/2022/05/16/pwg_format/20100122003814-449ada00.cr2
  //
  // 3) register in database

  if (!conf_get_param('enable_formats', false))
  {
    die('['.__FUNCTION__.'] formats are disabled');
  }

  // normalise the extension to lowercase, so that .CR2 and .cr2 are the
  // same format and match $conf['format_ext'] whatever case it uses
  $format_ext = strtolower($format_ext);
  $authorized_format_ext = array_map('strtolower', conf_get_param('format_ext', array('cr2')));

  if (!in_array($format_ext, $authorized_format_ext))
  {
    die('['.__FUNCTION__.'] unexpected format extension "'.$format_ext.'" (authorized extensions: '.implode(', ', conf_get_param('format_ext', array('cr2'))).')');
  }

  $query = '
SELECT
    path
  FROM '.IMAGES_TABLE.'
  WHERE id = '.$format_of.'
;';
  $images = query2array($query);

  if (!isset($images[0]))
  {
    die('['.__FUNCTION__.'] this photo does not exist in the database');
  }

  // A format for this photo may already be registered with another
  // spelling of the extension, for example "CR2" from a synchronization
  // with $conf['format_ext'] holding uppercase extensions, while the
  // uploaded file is "IMG_5993.cr2". The database collation cannot be
  // trusted to match those two spellings, and action.php builds the
  // download path from the stored extension, so the row and the file
  // on disk must keep the same spelling. Look the existing format up
  // case-insensitively in PHP and reuse its spelling for both.
  $query = '
SELECT
    format_id,
    ext
  FROM '.IMAGE_FORMAT_TABLE.'
  WHERE image_id = '.$format_of.'
  ORDER BY format_id
;';
  $existing_formats = array();
  foreach (query2array($query) as $row)
  {
    if (strtolower($row['ext']) == $format_ext)
    {
      $existing_formats[] = $row;
    }
  }

  $existing_format = null;
  $duplicate_formats = array();
  foreach ($existing_formats as $row)
  {
    // prefer the lowercase spelling used for new formats, so that
    // duplicate rows differing only by case are merged into it
    if (null === $existing_format or $row['ext'] == $format_ext)
    {
      if (null !== $existing_format)
      {
        $duplicate_formats[] = $existing_format;
      }
      $existing_format = $row;
    }
    else
    {
      $duplicate_formats[] = $row;
    }
  }
  if (null !== $existing_format)
  {
    $format_ext = $existing_format['ext'];
  }

  $format_path_wo_ext = dirname($images[0]['path']).'/pwg_format/';
  $format_path_wo_ext.= get_filename_wo_extension(basename($images[0]['path']));
  $format_path = $format_path_wo_ext.'.'.$format_ext;

  prepare_directory(dirname($format_path));

  if (is_uploaded_file($source_filepath))
  {
    move_uploaded_file($source_filepath, $format_path);
  }
  else
  {
    rename($source_filepath, $format_path);
  }
  @chmod($format_path, 0644);

  $file_infos = pwg_image_infos($format_path);

  $insert = array(
    'image_id' => $format_of,
    'ext' => $format_ext,
    'filesize' => $file_infos['filesize'],
  );


  if (null !== $existing_format)
  {
    $set_fields = array(
      'filesize' => $file_infos['filesize'],
    );
    $where_fields = array(
      'format_id' => $existing_format['format_id'],
      'image_id' => $format_of,
    );
    single_update(IMAGE_FORMAT_TABLE, $set_fields, $where_fields);
    $format_id = $existing_format['format_id'];
    $add_status = "update";
  }
  else
  {
    single_insert(IMAGE_FORMAT_TABLE, $insert);
    $format_id = pwg_db_insert_id(IMAGE_FORMAT_TABLE);
    $add_status = "add";
  }

  if (!empty($duplicate_formats))
  {
    // rows differing only by the case of the extension are the same
    // format: remove them and their files, now that the uploaded file
    // is registered under the kept spelling
    $query = '
DELETE FROM '.IMAGE_FORMAT_TABLE.'
  WHERE format_id IN ('.implode(',', array_column($duplicate_formats, 'format_id')).')
;';
    pwg_query($query);

    foreach ($duplicate_formats as $row)
    {
      $duplicate_path = $format_path_wo_ext.'.'.$row['ext'];
      if ($duplicate_path != $format_path and is_file($duplicate_path))
      {
        unlink($duplicate_path);
      }
    }
  }

  pwg_activity('photo', $format_of, 'edit', array('action'=>'add format', 'format_ext'=>$format_ext, 'format_id'=>$format_id));

  $format_infos = $insert;
  $format_infos['format_id'] = $format_id;

  trigger_notify('loc_end_add_format', $format_infos);

  return $add_status;
}

add_event_handler('upload_file', 'upload_file_pdf');
function upload_file_pdf($representative_ext, $file_path)
{
  global $logger, $conf;

  $logger->info(__FUNCTION__.', $file_path = '.$file_path.', $representative_ext = '.$representative_ext);

  if (isset($representative_ext))
  {
    return $representative_ext;
  }

  if (pwg_image::get_library() != 'ext_imagick')
  {
    return $representative_ext;
  }

  if (!in_array(strtolower(get_extension($file_path)), array('pdf')))
  {
    return $representative_ext;
  }

  $ext = conf_get_param('pdf_representative_ext', 'jpg');
  $jpg_quality = conf_get_param('pdf_jpg_quality', 90);

  // move the uploaded file to pwg_representative sub-directory
  $representative_file_path = original_to_representative($file_path, $ext);
  prepare_directory(dirname($representative_file_path));

  $exec = $conf['ext_imagick_dir'].pwg_image::get_ext_imagick_command();
  $exec.= ' "'.realpath($file_path).'"[0]';
  if ('jpg' == $ext)
  {
    $exec.= ' -quality '.$jpg_quality;
  }
  $exec.= ' "'.$representative_file_path.'"';
  $exec.= ' 2>&1';
  @exec($exec, $returnarray);

  // Return the extension (if successful) or false (if failed)
  if (file_exists($representative_file_path))
  {
    $representative_ext = $ext;
  }

  return $representative_ext;
}

add_event_handler('upload_file', 'upload_file_heic');
function upload_file_heic($representative_ext, $file_path)
{
  global $logger, $conf;

  $logger->info(__FUNCTION__.', $file_path = '.$file_path.', $representative_ext = '.$representative_ext);

  if (isset($representative_ext))
  {
    return $representative_ext;
  }

  if (pwg_image::get_library() != 'ext_imagick')
  {
    return $representative_ext;
  }

  if (!in_array(strtolower(get_extension($file_path)), array('heic')))
  {
    return $representative_ext;
  }

  $ext = 'jpg';

  // move the uploaded file to pwg_representative sub-directory
  $representative_file_path = original_to_representative($file_path, $ext);
  prepare_directory(dirname($representative_file_path));

  list($w,$h) = get_optimal_dimensions_for_representative();

  $exec = $conf['ext_imagick_dir'].pwg_image::get_ext_imagick_command();
  $exec.= ' "'.realpath($file_path).'"';
  $exec.= ' -sampling-factor 4:2:0 -quality 85 -interlace JPEG -colorspace sRGB -auto-orient +repage -resize "'.$w.'x'.$h.'>"';
  $exec.= ' "'.$representative_file_path.'"';
  $exec.= ' 2>&1';

  $logger->info(__FUNCTION__.', exec = '.$exec);

  @exec($exec, $returnarray);

  // Return the extension (if successful) or false (if failed)
  if (file_exists($representative_file_path))
  {
    $representative_ext = $ext;
  }

  return $representative_ext;
}

add_event_handler('upload_file', 'upload_file_tiff');
function upload_file_tiff($representative_ext, $file_path)
{
  global $logger, $conf;

  $logger->info(__FUNCTION__.', $file_path = '.$file_path.', $representative_ext = '.$representative_ext);

  if (isset($representative_ext))
  {
    return $representative_ext;
  }

  if (pwg_image::get_library() != 'ext_imagick')
  {
    return $representative_ext;
  }

  if (!in_array(strtolower(get_extension($file_path)), array('tif', 'tiff')))
  {
    return $representative_ext;
  }

  // move the uploaded file to pwg_representative sub-directory
  $representative_file_path = dirname($file_path).'/pwg_representative/';
  $representative_file_path.= get_filename_wo_extension(basename($file_path)).'.';

  $representative_ext = $conf['tiff_representative_ext'];
  $representative_file_path.= $representative_ext;

  prepare_directory(dirname($representative_file_path));

  $exec = $conf['ext_imagick_dir'].pwg_image::get_ext_imagick_command();
  $exec .= ' "'.realpath($file_path).'"';

  if ('jpg' == $conf['tiff_representative_ext'])
  {
    $exec .= ' -quality 98';
  }

  $dest = pathinfo($representative_file_path);
  $exec .= ' "'.realpath($dest['dirname']).'/'.$dest['basename'].'"';

  $exec .= ' 2>&1';
  @exec($exec, $returnarray);

  // sometimes ImageMagick creates file-0.jpg (full size) + file-1.jpg
  // (thumbnail). I don't know how to avoid it.
  $representative_file_abspath = realpath($dest['dirname']).'/'.$dest['basename'];
  if (!file_exists($representative_file_abspath))
  {
    $first_file_abspath = preg_replace(
      '/\.'.$representative_ext.'$/',
      '-0.'.$representative_ext,
      $representative_file_abspath
      );

    if (file_exists($first_file_abspath))
    {
      rename($first_file_abspath, $representative_file_abspath);
    }
  }

  return get_extension($representative_file_abspath);
}

add_event_handler('upload_file', 'upload_file_video');
function upload_file_video($representative_ext, $file_path)
{
  global $logger, $conf;

  $logger->info(__FUNCTION__.', $file_path = '.$file_path.', $representative_ext = '.$representative_ext);

  if (isset($representative_ext))
  {
    return $representative_ext;
  }

  $ffmpeg_video_exts = array( // extensions tested with FFmpeg
    'wmv','mov','mkv','mp4','mpg','flv','asf','xvid','divx','mpeg',
    'avi','rm', 'm4v', 'ogg', 'ogv', 'webm', 'webmv',
    );

  if (!in_array(strtolower(get_extension($file_path)), $ffmpeg_video_exts))
  {
    return $representative_ext;
  }

  $representative_file_path = dirname($file_path).'/pwg_representative/';
  $representative_file_path.= get_filename_wo_extension(basename($file_path)).'.';

  $representative_ext = 'jpg';
  $representative_file_path.= $representative_ext;

  prepare_directory(dirname($representative_file_path));

  // Get duration of video and determine time of poster
  exec('ffprobe -v error -show_entries format=duration -of default=noprint_wrappers=1:nokey=1'." '$file_path'", $O, $S);

  if (!empty($O[0]))
  {
    $second = min(floor($O[0]*10)/10, 2);
  }
  else
  {
    $second = 0; // Safest position of the poster
  }

  $logger->info(__FUNCTION__.', Poster at '.$second.'s');

  // Generate poster, see https://trac.ffmpeg.org/wiki/Seeking
  $ffmpeg = $conf['ffmpeg_dir'].'ffmpeg';
  $ffmpeg.= ' -ss '.$second;  // Fast seeking
  $ffmpeg.= ' -i "'.$file_path.'"'; // Video file
  $ffmpeg.= ' -frames:v 1';  // Extract one frame
  $ffmpeg.= ' "'.$representative_file_path.'"'; // Output file

  @exec($ffmpeg.' 2>&1', $FO, $FS);
  if (!empty($FO[0]))
  {
    $logger->debug(__FUNCTION__.', Tried '.$ffmpeg);
    $logger->debug($FO[0]);
  }

  // Did we generate the file ?
  if (!file_exists($representative_file_path))
  {
    // Let's try with avconv if ffmpeg unavailable
    $avconv = str_replace('ffmpeg', 'avconv', $ffmpeg);
    @exec($avconv.' 2>&1', $AO, $AS);

    if (!empty($AO[0]))
    {
      $logger->debug(__FUNCTION__.', Tried '.$avconv);
      $logger->debug($AO[0]);
    }
  }

  // Did we finally generate the file ?
  if (!file_exists($representative_file_path))
  {
    return null;
  }

  return $representative_ext;
}

add_event_handler('upload_file', 'upload_file_psd');
function upload_file_psd($representative_ext, $file_path)
{
  global $logger, $conf;

  $logger->info(__FUNCTION__.', $file_path = '.$file_path.', $representative_ext = '.$representative_ext);

  if (isset($representative_ext))
  {
    return $representative_ext;
  }

  if (pwg_image::get_library() != 'ext_imagick')
  {
    return $representative_ext;
  }

  if (!in_array(strtolower(get_extension($file_path)), array('psd')))
  {
    return $representative_ext;
  }

  // move the uploaded file to pwg_representative sub-directory
  $representative_file_path = dirname($file_path).'/pwg_representative/';
  $representative_file_path.= get_filename_wo_extension(basename($file_path)).'.';

  $representative_ext = 'png';
  $representative_file_path.= $representative_ext;

  prepare_directory(dirname($representative_file_path));

  $exec = $conf['ext_imagick_dir'].pwg_image::get_ext_imagick_command();

  $exec .= ' "'.realpath($file_path).'"';

  $dest = pathinfo($representative_file_path);
  $exec .= ' "'.realpath($dest['dirname']).'/'.$dest['basename'].'"';

  $exec .= ' 2>&1';
  $logger->info(__FUNCTION__.', exec = '.$exec);
  @exec($exec, $returnarray);

  // sometimes ImageMagick creates file-0.png + file-1.png + file-2.png...
  // It seems we can't avoid it.
  $representative_file_abspath = realpath($dest['dirname']).'/'.$dest['basename'];
  if (!file_exists($representative_file_abspath))
  {
    $first_file_abspath = preg_replace(
      '/\.'.$representative_ext.'$/',
      '-0.'.$representative_ext,
      $representative_file_abspath
      );

    if (file_exists($first_file_abspath))
    {
      rename($first_file_abspath, $representative_file_abspath);
    }
  }

  return get_extension($representative_file_abspath);
}

add_event_handler('upload_file', 'upload_file_eps');
function upload_file_eps($representative_ext, $file_path)
{
  global $logger, $conf;

  $logger->info(__FUNCTION__.', $file_path = '.$file_path.', $representative_ext = '.$representative_ext);

  if (isset($representative_ext))
  {
    return $representative_ext;
  }

  if (pwg_image::get_library() != 'ext_imagick')
  {
    return $representative_ext;
  }

  if (!in_array(strtolower(get_extension($file_path)), array('eps')))
  {
    return $representative_ext;
  }

  // if the representative is "jpg", the derivatives are ugly. With "png" it's fine.
  $ext = 'png';

  // move the uploaded file to pwg_representative sub-directory
  $representative_file_path = original_to_representative($file_path, $ext);
  prepare_directory(dirname($representative_file_path));

  // convert -density 300 image.eps -resize 2048x2048 image.png

  $exec = $conf['ext_imagick_dir'].pwg_image::get_ext_imagick_command();
  $exec.= ' "'.realpath($file_path).'"';
  $exec.= ' -density 300';
  $exec.= ' -resize 2048x2048';
  $exec.= ' "'.$representative_file_path.'"';
  $exec.= ' 2>&1';
  $logger->info(__FUNCTION__.', $exec = '.$exec);
  @exec($exec, $returnarray);

  // Return the extension (if successful) or false (if failed)
  if (file_exists($representative_file_path))
  {
    $representative_ext = $ext;
  }

  return $representative_ext;
}

function prepare_directory($directory)
{
  global $conf;

  if (!is_dir($directory)) {
    if (substr(PHP_OS, 0, 3) == 'WIN')
    {
      $directory = str_replace('/', DIRECTORY_SEPARATOR, $directory);
    }
    // same approach as mkgetdir(): use $conf['chmod_value'] and restore the umask
    $umask = umask(0);
    $recursive = true;
    $mkd = @mkdir($directory, $conf['chmod_value'], $recursive);
    umask($umask);
    if (!$mkd)
    {
      die('[prepare_directory] cannot create directory "'.$directory.'"');
    }
  }

  if (!is_writable($directory))
  {
    // last chance to make the directory writable
    @chmod($directory, $conf['chmod_value']);

    if (!is_writable($directory))
    {
      die('[prepare_directory] directory "'.$directory.'" has no write access');
    }
  }

  secure_directory($directory);
}

function need_resize($image_filepath, $max_width, $max_height)
{
  global $conf, $logger;

  if (!in_array(strtolower(get_extension($image_filepath)), $conf['picture_ext']))
  {
    return false;
  }

  // TODO : the resize check should take the orientation into account. If a
  // rotation must be applied to the resized photo, then we should test
  // invert width and height.
  list($width, $height) = getimagesize($image_filepath);

  if ($width > $max_width or $height > $max_height)
  {
    $logger->info(__FUNCTION__.' '.(string)$image_filepath.' is too big (current='.$width.'x'.$height.'px Vs max='.$max_width.'x'.$max_height.'px)');
    return true;
  }

  return false;
}

function pwg_image_infos($path)
{
  $width = null;
  $height = null;

  $image_size = getimagesize($path);
  if (false !== $image_size)
  {
    list($width, $height) = $image_size;
  }
  $filesize = floor(filesize($path)/1024);

  return array(
    'width'  => $width,
    'height' => $height,
    'filesize' => $filesize,
    );
}

function pwg_check_real_extension($source_filepath, $original_filename, $die_on_error=true)
{
  global $conf, $logger;

  $finfo = finfo_open(FILEINFO_MIME_TYPE);
  $finfo_type = finfo_file($finfo, $source_filepath);
  unset($finfo);

  $original_extension = strtolower(get_extension($original_filename));

  if (!isset($conf['mime_types_for_ext'][$original_extension]))
  {
    // not a situation we like: the extension is authorized for upload but
    // not listed for MIME type check. See function check_authorized_file_extension_mime_types
    return true;
  }

  if (!in_array($finfo_type, $conf['mime_types_for_ext'][$original_extension]))
  {
    $error_msg = 'File extension "'.$original_extension.'" for file "'.$original_filename.'" does not match file MIME type "'.$finfo_type.'"';

    $logger->info(__FUNCTION__.' '.$error_msg);

    if ($die_on_error)
    {
      unlink($source_filepath);

      if (defined('IN_WS'))
      {
        global $service;
        $service->sendResponse(new PwgError(415, $error_msg));
        exit;
      }

      die($error_msg);
    }

    return false;
  }

  $logger->info(__FUNCTION__.' file_ext='.$original_extension.' Vs finfo_type='.$finfo_type);

  return true;
}

function is_valid_image_extension($extension)
{
  global $conf;
  
  if (isset($conf['upload_form_all_types']) and $conf['upload_form_all_types'])
  {
    $extensions = $conf['file_ext'];
  }
  else
  {
    $extensions = $conf['picture_ext'];
  }

  return array_unique(array_map('strtolower', $extensions));
}

function file_upload_error_message($error_code)
{
  switch ($error_code) {
    case UPLOAD_ERR_INI_SIZE:
      return sprintf(
        l10n('The uploaded file exceeds the upload_max_filesize directive in php.ini: %sB'),
        get_ini_size('upload_max_filesize', false)
        );
    case UPLOAD_ERR_FORM_SIZE:
      return l10n('The uploaded file exceeds the MAX_FILE_SIZE directive that was specified in the HTML form');
    case UPLOAD_ERR_PARTIAL:
      return l10n('The uploaded file was only partially uploaded');
    case UPLOAD_ERR_NO_FILE:
      return l10n('No file was uploaded');
    case UPLOAD_ERR_NO_TMP_DIR:
      return l10n('Missing a temporary folder');
    case UPLOAD_ERR_CANT_WRITE:
      return l10n('Failed to write file to disk');
    case UPLOAD_ERR_EXTENSION:
      return l10n('File upload stopped by extension');
    default:
      return l10n('Unknown upload error');
  }
}

function get_ini_size($ini_key, $in_bytes=true)
{
  $size = ini_get($ini_key);

  if ($in_bytes)
  {
    $size = convert_shorthand_notation_to_bytes($size);
  }

  return $size;
}

function convert_shorthand_notation_to_bytes($value)
{
  $suffix = substr($value, -1);
  $multiply_by = null;

  if ('K' == $suffix)
  {
    $multiply_by = 1024;
  }
  else if ('M' == $suffix)
  {
    $multiply_by = 1024*1024;
  }
  else if ('G' == $suffix)
  {
    $multiply_by = 1024*1024*1024;
  }

  if (isset($multiply_by))
  {
    $value = substr($value, 0, -1);
    $value*= $multiply_by;
  }

  return $value;
}

function add_upload_error($upload_id, $error_message)
{
  $_SESSION['uploads_error'][$upload_id][] = $error_message;
}

function ready_for_upload_message()
{
  global $conf;

  $relative_dir = preg_replace('#^'.PHPWG_ROOT_PATH.'#', '', $conf['upload_dir']);

  if (!is_dir($conf['upload_dir']))
  {
    if (!is_writable(dirname($conf['upload_dir'])))
    {
      return sprintf(
        l10n('Create the "%s" directory at the root of your Piwigo installation'),
        $relative_dir
        );
    }
  }
  else
  {
    if (!is_writable($conf['upload_dir']))
    {
      @chmod($conf['upload_dir'], $conf['chmod_value']);

      if (!is_writable($conf['upload_dir']))
      {
        return sprintf(
          l10n('Give write access (chmod 777) to "%s" directory at the root of your Piwigo installation'),
          $relative_dir
          );
      }
    }
  }

  return null;
}

/**
 * Return the optimized resize dimensions for a representative, based on maximum display size.
 * There is no need to generate a 4000x3000 JPEG from a 4000x3000 HEIC if XXL size is only 1600x1200.
 * 
 * @since 14
 *
 * @return array(width, height)
 */
function get_optimal_dimensions_for_representative()
{
  global $conf;

  $enabled = ImageStdParams::get_defined_type_map();
  $disabled = safe_unserialize(ImageStdParams::get_disabled_type_map());
  if ($disabled === false)
  {
    $disabled = array();
  }

  $w = $h = 2000; // safe default values

  foreach(ImageStdParams::get_all_types() as $type)
  {
    $params = $enabled[$type] ?? @$disabled[$type];

    if ($params)
    {
      list($w, $h) = $params->sizing->ideal_size;
    }
  }

  $margin_coef = 1.5;

  return array($w*$margin_coef, $h*$margin_coef);
}
?>
