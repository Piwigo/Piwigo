<?php
// +-----------------------------------------------------------------------+
// | This file is part of Piwigo.                                          |
// |                                                                       |
// | For copyright and license information, please view the COPYING.txt    |
// | file that was distributed with this source code.                      |
// +-----------------------------------------------------------------------+

/**
 * Event handler for method invocation security check. Should return a PwgError
 * if the preconditions are not satifsied for method invocation.
 */
function ws_isInvokeAllowed($res, $methodName, $params)
{
  global $conf;

  if ( strpos($methodName,'reflection.')===0 )
  { // OK for reflection
    return $res;
  }

  if ( !is_autorize_status(ACCESS_GUEST) and
      strpos($methodName,'pwg.session.')!==0 )
  {
    return new PwgError(401, 'Access denied');
  }

  return $res;
}

/**
 * returns a "standard" (for our web service) array of sql where clauses that
 * filters the images (images table only)
 */
function ws_std_image_sql_filter( $params, $tbl_name='' )
{
  foreach (array('f_min_date_available', 'f_max_date_available', 'f_min_date_created', 'f_max_date_created') as $datefield)
  {
    if (isset($params[$datefield]) and !is_valid_mysql_datetime($params[$datefield]))
    {
      global $service;
      $service->sendResponse(new PwgError(WS_ERR_INVALID_PARAM, 'Invalid '.$datefield));
      exit;
    }
  }

  $clauses = array();
  if ( is_numeric($params['f_min_rate']) )
  {
    $clauses[] = $tbl_name.'rating_score>='.$params['f_min_rate'];
  }
  if ( is_numeric($params['f_max_rate']) )
  {
    $clauses[] = $tbl_name.'rating_score<='.$params['f_max_rate'];
  }
  if ( is_numeric($params['f_min_hit']) )
  {
    $clauses[] = $tbl_name.'hit>='.$params['f_min_hit'];
  }
  if ( is_numeric($params['f_max_hit']) )
  {
    $clauses[] = $tbl_name.'hit<='.$params['f_max_hit'];
  }
  if ( isset($params['f_min_date_available']) )
  {
    $clauses[] = $tbl_name."date_available>='".$params['f_min_date_available']."'";
  }
  if ( isset($params['f_max_date_available']) )
  {
    $clauses[] = $tbl_name."date_available<'".$params['f_max_date_available']."'";
  }
  if ( isset($params['f_min_date_created']) )
  {
    $clauses[] = $tbl_name."date_creation>='".$params['f_min_date_created']."'";
  }
  if ( isset($params['f_max_date_created']) )
  {
    $clauses[] = $tbl_name."date_creation<'".$params['f_max_date_created']."'";
  }
  if ( is_numeric($params['f_min_ratio']) )
  {
    $clauses[] = $tbl_name.'width/'.$tbl_name.'height>='.$params['f_min_ratio'];
  }
  if ( is_numeric($params['f_max_ratio']) )
  {
    $clauses[] = $tbl_name.'width/'.$tbl_name.'height<='.$params['f_max_ratio'];
  }
  if (is_numeric($params['f_max_level']) )
  {
    $clauses[] = $tbl_name.'level <= '.$params['f_max_level'];
  }
  return $clauses;
}

/**
 * returns a "standard" (for our web service) ORDER BY sql clause for images
 */
function ws_std_image_sql_order( $params, $tbl_name='' )
{
  $ret = '';
  if ( empty($params['order']) )
  {
    return $ret;
  }
  $matches = array();
  preg_match_all('/([a-z_]+) *(?:(asc|desc)(?:ending)?)? *(?:, *|$)/i',
    $params['order'], $matches);
  for ($i=0; $i<count($matches[1]); $i++)
  {
    switch ($matches[1][$i])
    {
      case 'date_created':
        $matches[1][$i] = 'date_creation'; break;
      case 'date_posted':
        $matches[1][$i] = 'date_available'; break;
      case 'rand': case 'random':
        $matches[1][$i] = DB_RANDOM_FUNCTION.'()'; break;
    }
    $sortable_fields = array('id', 'file', 'name', 'hit', 'rating_score',
      'date_creation', 'date_available', DB_RANDOM_FUNCTION.'()' );
    if ( in_array($matches[1][$i], $sortable_fields) )
    {
      if (!empty($ret))
        $ret .= ', ';
      if ($matches[1][$i] != DB_RANDOM_FUNCTION.'()' )
      {
        $ret .= $tbl_name;
      }
      $ret .= $matches[1][$i];
      $ret .= ' '.$matches[2][$i];
    }
  }
  return $ret;
}

/**
 * returns an array map of urls (thumb/element) for image_row - to be returned
 * in a standard way by different web service methods
 *
 * @param array $image_row
 * @param string[]|null $derivative_types (since 17) sizes to build, null for
 *    all sizes. Each size costs a filemtime(), so only build the ones the
 *    client needs.
 */
function ws_std_get_urls($image_row, $derivative_types=null)
{
  $ret = array();

  $ret['page_url'] = make_picture_url( array(
            'image_id' => $image_row['id'],
            'image_file' => $image_row['file'],
          )
        );

  $src_image = new SrcImage($image_row);

  $provide_download_url = false;

  if ( $src_image->is_original() )
  {// we have a photo
    global $user;
    if ($user['enabled_high'])
    {
      $ret['element_url'] = $src_image->get_url();
      $provide_download_url = true;
    }
  }
  else
  {
    $ret['element_url'] = get_element_url($image_row);
    $provide_download_url = true;
  }

  $ret['download_url'] = null;
  if ($provide_download_url)
  {
    $ret['download_url'] = get_action_url($image_row['id'], 'e', true);
  }

  if (null === $derivative_types)
  {
    $derivatives = DerivativeImage::get_all($src_image);
  }
  else
  {
    $derivatives = array();
    $defined_types = ImageStdParams::get_defined_type_map();
    $undefined_types = ImageStdParams::get_undefined_type_map();
    foreach ($derivative_types as $type)
    {
      // disabled types fall back to an enabled one, as in DerivativeImage::get_all()
      $real_type = isset($undefined_types[$type]) ? $undefined_types[$type] : $type;
      if (isset($defined_types[$real_type]))
      {
        $derivatives[$type] = new DerivativeImage($defined_types[$real_type], $src_image);
      }
    }
  }

  $derivatives_arr = array();
  foreach($derivatives as $type=>$derivative)
  {
    $size = $derivative->get_size();
    $size != null or $size=array(null,null);
    $derivatives_arr[$type] = array('url' => $derivative->get_url(), 'width'=>(int)$size[0], 'height'=>(int)$size[1] );
  }
  $ret['derivatives'] = $derivatives_arr;;
  return $ret;
}

/**
 * Returns the fields accepted by the "display" parameter of image list
 * methods, in the order they appear in each image of the response.
 *
 * @since 17
 * @return string[]
 */
function ws_std_get_image_display_fields()
{
  return array(
    'is_favorite',
    'id', 'width', 'height', 'hit',
    'file', 'name', 'name_raw', 'comment', 'comment_raw', 'date_creation', 'date_available',
    'author', 'filesize', 'rating_score', 'user_rate', 'date_metadata_update',
    'latitude', 'longitude', 'lastmodified',
    'added_by', 'level', 'md5sum', 'rotation', 'coi', 'representative_ext',
    'page_url', 'element_url', 'download_url', 'derivatives',
    'categories', 'tags', 'nb_comments',
    );
}

/**
 * Returns the fields of the "basics" value of the "display" parameter. It is
 * the historical response of image list methods: it must not change, for
 * backward compatibility.
 *
 * @since 17
 * @param bool $with_categories pwg.categories.getImages also returns albums
 * @return string[]
 */
function ws_std_get_image_basics_fields($with_categories=false)
{
  $fields = array(
    'is_favorite',
    'id', 'width', 'height', 'hit',
    'file', 'name', 'comment', 'date_creation', 'date_available',
    'page_url', 'element_url', 'download_url', 'derivatives',
    );

  if ($with_categories)
  {
    $fields[] = 'categories';
  }

  return $fields;
}

/**
 * Parses the "display" parameter of image list methods: a comma separated
 * list of fields, with the special values "basics" (historical response,
 * added to the other fields) and "all". "derivatives.<type>" asks for a single
 * size, "derivatives" for all sizes. Unknown values are ignored. "id" is
 * always returned.
 *
 * @since 17
 * @param string $display
 * @param string[] $basics fields of "basics" for the calling method
 * @return array with keys "fields" (field => true) and "derivative_types"
 *    (null for all sizes)
 */
function ws_std_parse_image_display($display, $basics)
{
  $requested = array_map('trim', explode(',', $display));

  if (in_array('all', $requested))
  {
    $requested = ws_std_get_image_display_fields();
  }
  elseif (in_array('basics', $requested))
  {
    $requested = array_merge($requested, $basics);
  }

  $fields = array('id' => true);
  $derivative_types = array();
  foreach ($requested as $field)
  {
    if (0 === strpos($field, 'derivatives.'))
    {
      $derivative_types[] = substr($field, strlen('derivatives.'));
    }
    else
    {
      $fields[$field] = true;
    }
  }

  if (isset($fields['derivatives']))
  {
    // all sizes, as in the historical response
    $derivative_types = null;
  }
  elseif (0 < count($derivative_types))
  {
    $fields['derivatives'] = true;
    $derivative_types = array_values(array_unique($derivative_types));
  }

  return array(
    'fields' => $fields,
    'derivative_types' => $derivative_types,
    );
}

/**
 * Builds the images of an image list method response, with only the fields
 * requested by the "display" parameter. Data stored in other tables (albums,
 * tags, comments) is fetched with one query for the whole list.
 *
 * @since 17
 * @param array[] $rows rows of the images table, in the order of the response
 * @param array $display output of ws_std_parse_image_display()
 * @param string $caller name of the API function, given to the
 *    render_element_name and render_element_description triggers
 * @return array[]
 */
function ws_std_build_images($rows, $display, $caller)
{
  $fields = $display['fields'];

  $favorite_ids = array();
  if (isset($fields['is_favorite']))
  {
    $favorite_ids = get_user_favorites();
  }

  $user_rates = array();
  if (isset($fields['user_rate']))
  {
    include_once(PHPWG_ROOT_PATH.'include/functions_rate.inc.php');
    $user_rates = get_user_rates(array_column($rows, 'id'));
  }

  $need_urls = false;
  foreach (array('page_url', 'element_url', 'download_url', 'derivatives') as $k)
  {
    if (isset($fields[$k]))
    {
      $need_urls = true;
    }
  }

  $images = array();
  $rows_by_id = array();
  foreach ($rows as $row)
  {
    $rows_by_id[ $row['id'] ] = $row;

    $urls = array();
    if ($need_urls)
    {
      $urls = ws_std_get_urls(
        $row,
        isset($fields['derivatives']) ? $display['derivative_types'] : array()
        );
    }

    $image = array();
    foreach (ws_std_get_image_display_fields() as $k)
    {
      if (!isset($fields[$k]))
      {
        continue;
      }

      switch ($k)
      {
        case 'is_favorite':
          $image[$k] = isset($favorite_ids[ $row['id'] ]);
          break;

        // null if the user has not rated the photo
        case 'user_rate':
          $image[$k] = $user_rates[ $row['id'] ] ?? null;
          break;

        case 'id':
        case 'width':
        case 'height':
        case 'hit':
        case 'filesize':
        case 'added_by':
        case 'level':
        case 'rotation':
          if (isset($row[$k]))
          {
            $image[$k] = (int)$row[$k];
          }
          break;

        case 'name':
          $image[$k] = strip_tags(trigger_change('render_element_name', $row[$k], $caller) ?? '');
          break;

        case 'comment':
          $image[$k] = trigger_change('render_element_description', $row[$k], $caller);
          break;

        // as in pwg.images.getInfo: the value stored in the database, before rendering
        case 'name_raw':
          $image[$k] = $row['name'];
          break;

        case 'comment_raw':
          $image[$k] = $row['comment'];
          break;

        case 'file':
        case 'date_creation':
        case 'date_available':
        case 'author':
        case 'rating_score':
        case 'date_metadata_update':
        case 'latitude':
        case 'longitude':
        case 'lastmodified':
        case 'md5sum':
        case 'coi':
        case 'representative_ext':
          $image[$k] = $row[$k];
          break;

        case 'page_url':
        case 'element_url':
        case 'download_url':
        case 'derivatives':
          // element_url is missing when the user can't see the original
          if (array_key_exists($k, $urls))
          {
            $image[$k] = $urls[$k];
          }
          break;

        // categories, tags and nb_comments are added below, for all images at once
      }
    }

    $images[] = $image;
  }

  if (isset($fields['categories']))
  {
    $categories_of = ws_std_get_categories_of_images($rows_by_id);
    foreach ($images as $idx => $image)
    {
      // it should not happen, but a photo can be in no album
      if (isset($categories_of[ $image['id'] ]))
      {
        $images[$idx]['categories'] = $categories_of[ $image['id'] ];
      }
    }
  }

  if (isset($fields['tags']))
  {
    $tags_of = ws_std_get_tags_of_images($rows_by_id);
    foreach ($images as $idx => $image)
    {
      $images[$idx]['tags'] = new PwgNamedArray(
        isset($tags_of[ $image['id'] ]) ? $tags_of[ $image['id'] ] : array(),
        'tag',
        ws_std_get_tag_xml_attributes()
        );
    }
  }

  if (isset($fields['nb_comments']))
  {
    $nb_comments_of = ws_std_get_nb_comments_of_images(array_keys($rows_by_id));
    foreach ($images as $idx => $image)
    {
      $images[$idx]['nb_comments'] = isset($nb_comments_of[ $image['id'] ]) ? $nb_comments_of[ $image['id'] ] : 0;
    }
  }

  return $images;
}

/**
 * Returns the albums of a set of images (only the ones the user can see),
 * with one query for the whole set.
 *
 * @since 17
 * @param array[] $image_rows image_id => row of the images table
 * @return PwgNamedArray[] image_id => albums (id, url, page_url)
 */
function ws_std_get_categories_of_images($image_rows)
{
  $categories_of = array();
  if (0 == count($image_rows))
  {
    return $categories_of;
  }

  $query = '
SELECT
    image_id,
    category_id
  FROM '.IMAGE_CATEGORY_TABLE.'
  WHERE image_id IN ('.implode(',', array_keys($image_rows)).')
    AND '.get_sql_condition_FandF(array('forbidden_categories' => 'category_id'), null, true).'
;';
  $result = pwg_query($query);

  $category_ids = array();
  $category_ids_of = array();
  while ($row = pwg_db_fetch_assoc($result))
  {
    $category_ids[] = $row['category_id'];
    $category_ids_of[ $row['image_id'] ][] = $row['category_id'];
  }

  if (0 == count($category_ids))
  {
    return $categories_of;
  }

  // find details (for URL generation) about each album
  $query = '
SELECT
    id,
    name,
    permalink
  FROM '.CATEGORIES_TABLE.'
  WHERE id IN ('.implode(',', array_unique($category_ids)).')
;';
  $details_for_category = query2array($query, 'id');

  foreach ($category_ids_of as $image_id => $cat_ids)
  {
    $image_cats = array();
    foreach ($cat_ids as $cat_id)
    {
      $image_cats[] = array(
        'id' => (int)$cat_id,
        'url' => make_index_url(array('category' => $details_for_category[$cat_id])),
        'page_url' => make_picture_url(
          array(
            'category' => $details_for_category[$cat_id],
            'image_id' => $image_id,
            'image_file' => $image_rows[$image_id]['file'],
            )
          ),
        );
    }

    $categories_of[$image_id] = new PwgNamedArray(
      $image_cats,
      'category',
      array('id', 'url', 'page_url')
      );
  }

  return $categories_of;
}

/**
 * Returns the tags of a set of images, in the same format as
 * pwg.images.getInfo, with one query for the whole set.
 *
 * @since 17
 * @param array[] $image_rows image_id => row of the images table
 * @return array[] image_id => list of tags
 */
function ws_std_get_tags_of_images($image_rows)
{
  $tags_of = array();
  if (0 == count($image_rows))
  {
    return $tags_of;
  }

  $query = '
SELECT
    it.image_id,
    t.*
  FROM '.IMAGE_TAG_TABLE.' AS it
    INNER JOIN '.TAGS_TABLE.' AS t ON t.id = it.tag_id
  WHERE it.image_id IN ('.implode(',', array_keys($image_rows)).')
;';
  $result = pwg_query($query);
  while ($row = pwg_db_fetch_assoc($result))
  {
    $image_id = $row['image_id'];
    unset($row['image_id']);

    $row['name'] = trigger_change('render_tag_name', $row['name'], $row);
    $row['url'] = make_index_url(array('tags' => array($row)));
    $row['page_url'] = make_picture_url(
      array(
        'image_id' => $image_id,
        'image_file' => $image_rows[$image_id]['file'],
        'tags' => array($row),
        )
      );
    $row['id'] = (int)$row['id'];

    $tags_of[$image_id][] = $row;
  }

  // same order as pwg.images.getInfo
  foreach (array_keys($tags_of) as $image_id)
  {
    usort($tags_of[$image_id], 'tag_alpha_compare');
  }

  return $tags_of;
}

/**
 * Returns the number of comments of a set of images (only validated comments,
 * unless the user is an admin), with one query for the whole set.
 *
 * @since 17
 * @param int[] $image_ids
 * @return int[] image_id => number of comments, images without comments are missing
 */
function ws_std_get_nb_comments_of_images($image_ids)
{
  if (0 == count($image_ids))
  {
    return array();
  }

  $query = '
SELECT
    image_id,
    COUNT(*) AS nb_comments
  FROM '.COMMENTS_TABLE.'
  WHERE image_id IN ('.implode(',', $image_ids).')';
  if (!is_admin())
  {
    $query.= '
    AND validated = \'true\'';
  }
  $query.= '
  GROUP BY image_id
;';

  return array_map('intval', query2array($query, 'image_id', 'nb_comments'));
}

/**
 * returns an array of image attributes that are to be encoded as xml attributes
 * instead of xml elements
 */
function ws_std_get_image_xml_attributes()
{
  return array(
    'id','element_url', 'page_url', 'file','width','height','hit','date_available','date_creation'
    );
}

function ws_std_get_category_xml_attributes()
{
  return array(
    'id', 'url', 'nb_images', 'total_nb_images', 'nb_categories', 'date_last', 'max_date_last', 'status',
    );
}

function ws_std_get_tag_xml_attributes()
{
  return array(
    'id', 'name', 'url_name', 'counter', 'url', 'page_url',
    );
}

/**
 * create a tree from a flat list of categories, no recursivity for high speed
 */
function categories_flatlist_to_tree($categories)
{
  $tree = array();
  $key_of_cat = array();

  foreach ($categories as $key => &$node)
  {
    $key_of_cat[$node['id']] = $key;

    if (!isset($node['id_uppercat']))
    {
      $tree[] = &$node;
    }
    else
    {
      if (!isset($categories[ $key_of_cat[ $node['id_uppercat'] ] ]['sub_categories']))
      {
        $categories[ $key_of_cat[ $node['id_uppercat'] ] ]['sub_categories'] =
          new PwgNamedArray(array(), 'category', ws_std_get_category_xml_attributes());
      }

      $categories[ $key_of_cat[ $node['id_uppercat'] ] ]['sub_categories']->_content[] = &$node;
    }
  }

  return $tree;
}

?>
