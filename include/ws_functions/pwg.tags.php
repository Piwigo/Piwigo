<?php
// +-----------------------------------------------------------------------+
// | This file is part of Piwigo.                                          |
// |                                                                       |
// | For copyright and license information, please view the COPYING.txt    |
// | file that was distributed with this source code.                      |
// +-----------------------------------------------------------------------+

/**
 * API method
 * Returns a list of tags
 * @param mixed[] $params
 *    @option bool sort_by_counter
 */
function ws_tags_getList($params, &$service)
{
  $tags = get_available_tags();
  if ($params['sort_by_counter'])
  {
    usort($tags, function($a, $b) {  return -$a["counter"]+$b["counter"]; });
  }
  else
  {
    usort($tags, 'tag_alpha_compare');
  }

  for ($i=0; $i<count($tags); $i++)
  {
    $tags[$i]['id'] = (int)$tags[$i]['id'];
    $tags[$i]['counter'] = (int)$tags[$i]['counter'];
    $tags[$i]['url'] = make_index_url(
      array(
        'section'=>'tags',
        'tags'=>array($tags[$i])
        )
      );
  }

  return array(
    'tags' => new PwgNamedArray(
      $tags,
      'tag',
      ws_std_get_tag_xml_attributes()
      )
    );
}

/**
 * API method
 * Returns the list of tags as you can see them in administration
 * @param mixed[] $params
 *
 * Only admin can run this method and permissions are not taken into
 * account.
 */
function ws_tags_getAdminList($params, &$service)
{
  return array(
    'tags' => new PwgNamedArray(
      get_all_tags(),
      'tag',
      ws_std_get_tag_xml_attributes()
      )
    );
}

/**
 * Is there at least one unknown tag in the tags requested to
 * pwg.tags.getImages?
 *
 * @since 17
 * @param mixed[] $params
 *    @option int[] tag_id (optional)
 *    @option string[] tag_url_name (optional)
 *    @option string[] tag_name (optional)
 * @param int[] $found_tag_ids
 * @return bool
 */
function ws_tags_has_unknown_tag($params, $found_tag_ids)
{
  if (count(array_diff($params['tag_id'], $found_tag_ids)) > 0)
  {
    return true;
  }

  // one query per name: the comparison depends on the collation (case,
  // accents), only the database can do it
  foreach ($params['tag_url_name'] as $url_name)
  {
    if (0 == count(find_tags(array(), array($url_name))))
    {
      return true;
    }
  }

  foreach ($params['tag_name'] as $name)
  {
    if (0 == count(find_tags(array(), array(), array($name))))
    {
      return true;
    }
  }

  return false;
}

/**
 * API method
 * Returns a list of images for tags
 * @param mixed[] $params
 *    @option int[] tag_id (optional)
 *    @option string[] tag_url_name (optional)
 *    @option string[] tag_name (optional)
 *    @option bool tag_mode_and
 *    @option int per_page
 *    @option int page
 *    @option string order
 *    @option string display
 */
function ws_tags_getImages($params, &$service)
{
  // first build all the tag_ids we are interested in
  $tags = find_tags($params['tag_id'], $params['tag_url_name'], $params['tag_name']);
  $tags_by_id = array();
  foreach ($tags as $tag)
  {
    $tags_by_id[ (int)$tag['id'] ] = $tag;
  }
  unset($tags);
  $tag_ids = array_keys($tags_by_id);

  // no image can have all the requested tags if one of them does not exist
  if ($params['tag_mode_and'] and ws_tags_has_unknown_tag($params, $tag_ids))
  {
    $tag_ids = array();
  }

  $where_clauses = ws_std_image_sql_filter($params);
  if (!empty($where_clauses))
  {
    $where_clauses = implode(' AND ', $where_clauses);
  }

  $order_by = ws_std_image_sql_order($params, 'i.');
  if (!empty($order_by))
  {
    $order_by = 'ORDER BY '.$order_by;
  }
  $image_ids = get_image_ids_for_tags(
    $tag_ids,
    $params['tag_mode_and'] ? 'AND' : 'OR',
    $where_clauses,
    $order_by
    );

  $count_set = count($image_ids);
  $image_ids = array_slice($image_ids, $params['per_page']*$params['page'], $params['per_page'] );

  $images = array();
  if (!empty($image_ids))
  {
    // "requested_tags" stands for the historical "tags" of this method: only
    // the tags given in the parameters, not all the tags of the image
    $display = ws_std_parse_image_display(
      $params['display'],
      array_merge(ws_std_get_image_basics_fields(), array('requested_tags'))
      );

    $query = '
SELECT *
  FROM '. IMAGES_TABLE .'
  WHERE id IN ('. implode(',',$image_ids) .')
;';
    $row_of = query2array($query, 'id');

    // keep the order of $image_ids
    $rows = array();
    foreach ($image_ids as $image_id)
    {
      if (isset($row_of[$image_id]))
      {
        $rows[] = $row_of[$image_id];
      }
    }

    foreach (ws_std_build_images($rows, $display, __FUNCTION__) as $rank => $image)
    {
      $images[] = array_merge(array('rank' => $rank), $image);
    }

    // display=tags returns all the tags of each image, including the requested ones
    if (isset($display['fields']['requested_tags']) and !isset($display['fields']['tags']))
    {
      $image_tag_map = array();
      // build list of image ids with associated tags per image
      if (!$params['tag_mode_and'])
      {
        $query = '
SELECT image_id, GROUP_CONCAT(tag_id) AS tag_ids
  FROM '. IMAGE_TAG_TABLE .'
  WHERE tag_id IN ('. implode(',', $tag_ids) .')
    AND image_id IN ('. implode(',', $image_ids) .')
  GROUP BY image_id
;';
        $image_tag_map = query2array($query, 'image_id', 'tag_ids');
      }

      foreach ($images as $idx => $image)
      {
        $image_tag_ids = $params['tag_mode_and'] ? $tag_ids : explode(',', $image_tag_map[ $image['id'] ]);
        $image_tags = array();
        foreach ($image_tag_ids as $tag_id)
        {
          $url = make_index_url(
            array(
              'section'=>'tags',
              'tags'=> array($tags_by_id[$tag_id])
              )
            );
          $page_url = make_picture_url(
            array(
              'section'=>'tags',
              'tags'=> array($tags_by_id[$tag_id]),
              'image_id' => $image['id'],
              'image_file' => $row_of[ $image['id'] ]['file'],
              )
            );
          $image_tags[] = array(
            'id' => (int)$tag_id,
            'url' => $url,
            'page_url' => $page_url,
            );
        }

        $images[$idx]['tags'] = new PwgNamedArray($image_tags, 'tag', ws_std_get_tag_xml_attributes() );
      }
    }
  }

  return array(
    'paging' => new PwgNamedStruct(
      array(
        'page' => $params['page'],
        'per_page' => $params['per_page'],
        'count' => count($images),
        'total_count' => $count_set,
        )
      ),
    'images' => new PwgNamedArray(
      $images,
      'image',
      ws_std_get_image_xml_attributes()
      )
    );
}

/**
 * API method
 * Adds a tag
 * @param mixed[] $params
 *    @option string name
 */
function ws_tags_add($params, &$service)
{
  include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');

  $creation_output = create_tag($params['name']);

  if (isset($creation_output['error']))
  {
    return new PwgError(WS_ERR_INVALID_PARAM, $creation_output['error']);
  }

  pwg_activity('tag', $creation_output['id'], 'add');

  $query = '
SELECT name, url_name 
FROM `'.TAGS_TABLE.'`
WHERE id = '.$creation_output['id'].';';

$new_tag = query2array($query);

  return array(
    'info' => $creation_output['info'],
    'id' => $creation_output['id'],
    'name' => $new_tag[0]['name'],
    'url_name' => $new_tag[0]['url_name']
  );
}

function ws_tags_delete($params, &$service) 
{
  include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');

  if (get_pwg_token() != $params['pwg_token'])
  {
    return new PwgError(403, 'Invalid security token');
  }

$query = '
SELECT COUNT(*)
  FROM `'. TAGS_TABLE .'`
  WHERE id in ('.implode(',', $params['tag_id']) .')
;';
  list($count) = pwg_db_fetch_row(pwg_query($query));
  if ($count != count($params['tag_id']))
  {
    return new PwgError(WS_ERR_INVALID_PARAM, 'All tags does not exist.');
  }


  $tag_ids = $params['tag_id'];

  if (count($tag_ids) > 0) 
  {
    delete_tags($params['tag_id']);
    return array('id' => $tag_ids);
  } else {
    return array('id' => array());
  }
}

function ws_tags_rename($params, &$service) 
{
  include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');

  if (get_pwg_token() != $params['pwg_token'])
  {
    return new PwgError(403, 'Invalid security token');
  }

  $tag_id = $params['tag_id'];
  $tag_name = strip_tags(stripslashes($params['new_name']));

  // does the tag exist ?
  $query = '
SELECT COUNT(*)
  FROM `'. TAGS_TABLE .'`
  WHERE id = '. $tag_id .'
;';
  list($count) = pwg_db_fetch_row(pwg_query($query));
  if ($count == 0)
  {
    return new PwgError(WS_ERR_INVALID_PARAM, 'This tag does not exist.');
  }

  $query = '
SELECT name
  FROM '.TAGS_TABLE.'
  WHERE id != '.$tag_id.'
;';
  $existing_names = array_from_query($query, 'name');

  $update = array();

  if (in_array($tag_name, $existing_names))
  {
    return new PwgError(WS_ERR_INVALID_PARAM, 'This name is already token');
  }
  else if (!empty($tag_name))
  {
    $update = array(
      'name' => pwg_db_real_escape_string($tag_name),
      'url_name' => trigger_change('render_tag_url', $tag_name),
    );

  }

  pwg_activity('tag', $tag_id, 'edit');

  single_update(
    TAGS_TABLE,
    $update,
    array('id' => $tag_id)
    );

  $query = '
SELECT
    id,
    name,
    url_name
  FROM '.TAGS_TABLE.'
  WHERE id = '.$tag_id.'
;';

  $tag = query2array($query)[0];
  $tag['raw_name'] = $tag['name'];
  $tag['name'] = trigger_change('render_tag_name', $tag['raw_name'], $tag);
  $tag['alt_names'] = trigger_change('get_tag_alt_names', array(), $tag['raw_name']);
  return $tag;
}


function ws_tags_duplicate($params, &$service)
{

  include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');

  if (get_pwg_token() != $params['pwg_token'])
  {
    return new PwgError(403, 'Invalid security token');
  }

  $tag_id = $params['tag_id'];
  $copy_name = $params['copy_name'];

  // does the tag exist ?
  $query = '
SELECT COUNT(*)
  FROM `'. TAGS_TABLE .'`
  WHERE id = '. $tag_id .'
;';
  list($count) = pwg_db_fetch_row(pwg_query($query));
  if ($count == 0)
  {
    return new PwgError(WS_ERR_INVALID_PARAM, 'This tag does not exist.');
  }

  $query = '
SELECT COUNT(*)
  FROM `'. TAGS_TABLE .'`
  WHERE name = "'. $copy_name .'"
;';
  list($count) = pwg_db_fetch_row(pwg_query($query));
  if ($count != 0)
  {
    return new PwgError(WS_ERR_INVALID_PARAM, 'This name is already taken.');
  }

  
  single_insert(
    TAGS_TABLE,
    array(
      'name' => $copy_name,
      'url_name' => trigger_change('render_tag_url', $copy_name),
    )
  );
  $destination_tag_id = pwg_db_insert_id(TAGS_TABLE);

  pwg_activity('tag', $destination_tag_id, 'add', array('action'=>'duplicate', 'source_tag'=>$tag_id));

  $query = '
SELECT image_id
  FROM '.IMAGE_TAG_TABLE.'
  WHERE tag_id = '.$tag_id.'
;';
  $destination_tag_image_ids = array_from_query($query, 'image_id');

  $inserts = array();
        
  foreach ($destination_tag_image_ids as $image_id)
  {
    $inserts[] = array(
      'tag_id' => $destination_tag_id,
      'image_id' => $image_id
    );
    pwg_activity('photo', $image_id, 'edit', array("add-tag" => $destination_tag_id));
  }

  if (count($inserts) > 0)
  {
    mass_inserts(
      IMAGE_TAG_TABLE,
      array_keys($inserts[0]),
      $inserts
    );
  }

  return array(
    'id' => $destination_tag_id,
    'name' => $copy_name,
    'url_name' => trigger_change('render_tag_url', $copy_name),
    'count' => count($inserts)
  );
} 

function ws_tags_merge($params, &$service)
{

  if (get_pwg_token() != $params['pwg_token'])
  {
    return new PwgError(403, 'Invalid security token');
  }

  $all_tags = $params['merge_tag_id'];
  array_push($all_tags, $params['destination_tag_id']);

  $all_tags = array_unique($all_tags);
  $merge_tag = array_diff($params['merge_tag_id'], array($params['destination_tag_id']));

  $query = '
SELECT COUNT(*)
  FROM `'. TAGS_TABLE .'`
  WHERE id in ('.implode(',', $all_tags) .')
;';
  list($count) = pwg_db_fetch_row(pwg_query($query));
  if ($count != count($all_tags))
  {
    return new PwgError(WS_ERR_INVALID_PARAM, 'All tags does not exist.');
  }

  $image_in_merge_tags = array();
  $image_in_dest = array();
  $image_to_add = array();

  $query = '
SELECT DISTINCT(image_id) 
  FROM `'. IMAGE_TAG_TABLE .'` 
  WHERE 
    tag_id IN ('.implode(',', $merge_tag) .')
;';
  $image_in_merge_tags = query2array($query, null, 'image_id');

  $query = '
SELECT image_id 
  FROM `'. IMAGE_TAG_TABLE .'` 
  WHERE tag_id = '.$params['destination_tag_id'].'
;';

  $image_in_dest = query2array($query, null, 'image_id');;

  
  $image_to_add = array_diff($image_in_merge_tags, $image_in_dest);

  $inserts = array();
  foreach ($image_to_add as $image)
  {
    $inserts[] = array(
      'tag_id' => $params['destination_tag_id'],
      'image_id' => $image,
      );
  }

  mass_inserts(
    IMAGE_TAG_TABLE,
    array('tag_id', 'image_id'),
    $inserts,
    array('ignore'=>true)
    );

  pwg_activity('tag', $params['destination_tag_id'], 'edit');
  foreach ($image_to_add as $image_id) 
  {
    pwg_activity('photo', $image_id, 'edit', array("tag-add" => $params['destination_tag_id']));
  }

  include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');

  trigger_notify('merge_tags', $params['destination_tag_id'], $merge_tag);
  delete_tags($merge_tag);

  $image_in_merged = array_merge($image_in_dest, $image_to_add);

  return array(
    "destination_tag" => $params['destination_tag_id'],
    "deleted_tag" => $params['merge_tag_id'],
    "images_in_merged_tag" => $image_in_merged
  );
}

?>
