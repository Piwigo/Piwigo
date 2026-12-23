<?php
// +-----------------------------------------------------------------------+
// | This file is part of Piwigo.                                          |
// |                                                                       |
// | For copyright and license information, please view the COPYING.txt    |
// | file that was distributed with this source code.                      |
// +-----------------------------------------------------------------------+

/**
 * @package functions\tag
 */


/**
 * Returns the number of available tags for the connected user.
 *
 * @return int
 */
function get_nb_available_tags()
{
  global $user;
  if (!isset($user['nb_available_tags']))
  {
    $user['nb_available_tags'] = count(get_available_tags());
    single_update(USER_CACHE_TABLE, 
      array('nb_available_tags'=>$user['nb_available_tags']),
      array('user_id'=>$user['id'])
      );
  }
  return $user['nb_available_tags'];
}

/**
 * Returns all available tags for the connected user (not sorted).
 * The returned list can be a subset of all existing tags due to permissions,
 * also tags with no images are not returned.
 *
 * @return array [id, name, counter, url_name]
 */
function get_available_tags($tag_ids=array())
{
  global $persistent_cache, $user;

  // within a request, the full list is computed once (the menubar and the
  // search filters may both need it)
  static $tags_of_cache_key = array();

  $use_persistent_cache = true;

  // we can find top fatter tags among reachable images
  $query = '
SELECT tag_id, COUNT(DISTINCT(it.image_id)) AS counter
  FROM '.IMAGE_CATEGORY_TABLE.' ic
    INNER JOIN '.IMAGE_TAG_TABLE.' it
    ON ic.image_id=it.image_id
  WHERE 1=1
  '.get_sql_condition_FandF(
    array(
      'forbidden_categories' => 'category_id',
      'visible_categories' => 'category_id',
      'visible_images' => 'ic.image_id'
      ),
    ' AND '
    );

  if (is_array($tag_ids) and count($tag_ids) > 0)
  {
    $use_persistent_cache = false;

    $query .= '
    AND tag_id IN ('.implode(',', $tag_ids).')
';
  }

  $query .= '
  GROUP BY tag_id
;';

  if ($use_persistent_cache)
  {
    $cache_key = $persistent_cache->make_key(__FUNCTION__.$user['id'].$user['cache_update_time']);

    if (isset($tags_of_cache_key[$cache_key]))
    {
      return $tags_of_cache_key[$cache_key];
    }

    if (!$persistent_cache->get($cache_key, $tag_counters))
    {
      $tag_counters = compute_available_tag_counters($query, $cache_key);
    }
  }
  else
  {
    $tag_counters = query2array($query, 'tag_id', 'counter');
  }

  if ( empty($tag_counters) )
  {
    if ($use_persistent_cache)
    {
      $tags_of_cache_key[$cache_key] = array();
    }
    return array();
  }

  $query = '
SELECT *
  FROM '.TAGS_TABLE;

  if (count($tag_counters) < 1000)
  {
    $query .= '
  WHERE id IN ('.implode(',', array_keys($tag_counters)).')
';
  }
  $result = pwg_query($query);

  $tags = array();
  while ($row = pwg_db_fetch_assoc($result))
  {
    if (isset($tag_counters[ $row['id'] ]))
    {
      $row['counter'] = intval($tag_counters[ $row['id'] ]);
      $row['name_raw'] = $row['name'];
      $row['name'] = trigger_change('render_tag_name', $row['name'], $row);
      $tags[] = $row;
    }
  }

  if ($use_persistent_cache)
  {
    $tags_of_cache_key[$cache_key] = $tags;
  }

  return $tags;
}

/**
 * Computes and stores in the persistent cache the tag counters of
 * get_available_tags(), one request at a time for a given user.
 *
 * When the user cache has just been rebuilt, cache_update_time changes and
 * many requests miss the persistent cache at the same time. Only one of them
 * runs the query, the others wait for its result. They never use counters
 * computed for a previous cache_update_time, since permissions may have
 * changed.
 *
 * @since 17
 * @param string $query
 * @param string $cache_key
 * @return array tag_id => counter
 */
function compute_available_tag_counters($query, $cache_key)
{
  global $persistent_cache, $user, $logger;

  $token_name = 'available_tags-u'.$user['id'];
  $logger_msg_prefix = '['.__FUNCTION__.'][user_id='.$user['id'].'] ';

  $exec_id = pwg_unique_exec_begins($token_name);

  if (false === $exec_id)
  {
    // another request is computing the same counters, wait for its result
    // (at most 20 seconds, as for the user cache)
    $waiting_start_time = get_moment();
    for ($k = 0; $k < 80; $k++)
    {
      usleep(250000);

      if ($persistent_cache->get($cache_key, $tag_counters))
      {
        $logger->info($logger_msg_prefix.'counters computed by another request, after waiting '.get_elapsed_time($waiting_start_time, get_moment()));
        return $tag_counters;
      }

      if (!pwg_unique_exec_is_running($token_name))
      {
        break;
      }
    }

    // the other request has failed or takes too long, compute them ourselves
    $logger->info($logger_msg_prefix.'counters not available, computed by this request after waiting '.get_elapsed_time($waiting_start_time, get_moment()));
    $tag_counters = query2array($query, 'tag_id', 'counter');
    $persistent_cache->set($cache_key, $tag_counters);

    return $tag_counters;
  }

  // another request may have stored the counters between our cache miss and
  // getting the token
  if (!$persistent_cache->get($cache_key, $tag_counters))
  {
    $tag_counters = query2array($query, 'tag_id', 'counter');
    $persistent_cache->set($cache_key, $tag_counters);
  }

  pwg_unique_exec_ends($token_name, $exec_id);

  return $tag_counters;
}

/**
 * Returns all tags even associated to no image.
 *
 * @return array [id, name, url_name]
 */
function get_all_tags()
{
  $query = '
SELECT *
  FROM '.TAGS_TABLE.'
;';
  $result = pwg_query($query);
  $tags = array();
  while ($row = pwg_db_fetch_assoc($result))
  {
    $row['name_raw'] = $row['name'];
    $row['name'] = trigger_change('render_tag_name', $row['name'], $row);
    $tags[] = $row;
  }

  usort($tags, 'tag_alpha_compare');

  return $tags;
}

/**
 * Giving a set of tags with a counter for each one, calculate the display
 * level of each tag.
 *
 * The level of each tag depends on the average count of tags. This
 * calculation method avoid having very different levels for tags having
 * nearly the same count when set are small.
 *
 * @param array $tags at least [id, counter]
 * @return array [..., level]
 */
function add_level_to_tags($tags)
{
  global $conf;

  if (count($tags) == 0)
  {
    return $tags;
  }

  $total_count = 0;

  foreach ($tags as $tag)
  {
    $total_count+= $tag['counter'];
  }

  // average count of available tags will determine the level of each tag
  $tag_average_count = $total_count / count($tags);

  // tag levels threshold calculation: a tag with an average rate must have
  // the middle level.
  for ($i = 1; $i < $conf['tags_levels']; $i++)
  {
    $threshold_of_level[$i] =
      2 * $i * $tag_average_count / $conf['tags_levels'];
  }

  // display sorted tags
  foreach ($tags as &$tag)
  {
    $tag['level'] = 1;

    // based on threshold, determine current tag level
    for ($i = $conf['tags_levels'] - 1; $i >= 1; $i--)
    {
      if ($tag['counter'] > $threshold_of_level[$i])
      {
        $tag['level'] = $i + 1;
        break;
      }
    }
  }
  unset($tag);

  return $tags;
}

/**
 * Return the list of image ids corresponding to given tags.
 * AND & OR mode supported.
 *
 * @param int[] $tag_ids
 * @param string mode
 * @param string $extra_images_where_sql - optionally apply a sql where filter to retrieved images
 * @param string $order_by - optionally overwrite default photo order
 * @param bool $user_permissions
 * @return array
 */
function get_image_ids_for_tags($tag_ids, $mode='AND', $extra_images_where_sql='', $order_by='', $use_permissions=true)
{
  global $conf;
  if (empty($tag_ids))
  {
    return array();
  }

  // One join per tag: the database starts with the tag having the fewest images
  // instead of reading all the images of all the tags. The number of joins is
  // limited: above 61 tables, the query would fail.
  $tag_ids = array_unique($tag_ids);
  $use_joins = ('AND' == $mode and count($tag_ids) > 1 and count($tag_ids) <= 10);

  $query = '
SELECT id
  FROM '.IMAGES_TABLE.' i ';

  if ($use_permissions)
  {
    $query.= '
    INNER JOIN '.IMAGE_CATEGORY_TABLE.' ic ON id=ic.image_id';
  }

  if ($use_joins)
  {
    foreach (array_values($tag_ids) as $idx => $tag_id)
    {
      $query.= '
    INNER JOIN '.IMAGE_TAG_TABLE.' it'.$idx.' ON id=it'.$idx.'.image_id AND it'.$idx.'.tag_id='.$tag_id;
    }
    $query.= '
    WHERE 1=1';
  }
  else
  {
    $query.= '
    INNER JOIN '.IMAGE_TAG_TABLE.' it ON id=it.image_id
    WHERE tag_id IN ('.implode(',', $tag_ids).')';
  }

  if ($use_permissions)
  {
    $query.= get_sql_condition_FandF(
      array(
        'forbidden_categories' => 'category_id',
        'visible_categories' => 'category_id',
        'visible_images' => 'id'
        ),
      "\n  AND"
      );
  }

  $query.= (empty($extra_images_where_sql) ? '' : " \nAND (".$extra_images_where_sql.')').'
  GROUP BY id';
  
  if ('AND' == $mode and !$use_joins and count($tag_ids) > 1)
  {
    $query .= '
  HAVING COUNT(DISTINCT tag_id)='.count($tag_ids);
  }
  $query .= "\n".(empty($order_by) ? $conf['order_by'] : $order_by);

  return query2array($query, null, 'id');
}

/**
 * Return a list of tags corresponding to given items.
 *
 * @param int[] $items
 * @param int $max_tags
 * @param int[] $excluded_tag_ids
 * @return array [id, name, counter, url_name]
 */
function get_common_tags($items, $max_tags, $excluded_tag_ids=array())
{
  if (empty($items))
  {
    return array();
  }
  $query = '
SELECT t.*, count(*) AS counter
  FROM '.IMAGE_TAG_TABLE.'
    INNER JOIN '.TAGS_TABLE.' t ON tag_id = id
  WHERE image_id IN ('.implode(',', $items).')';
  if (!empty($excluded_tag_ids))
  {
    $query.='
    AND tag_id NOT IN ('.implode(',', $excluded_tag_ids).')';
  }
  $query .='
  GROUP BY t.id
  ORDER BY ';
  if ($max_tags>0)
  { // TODO : why ORDER field is in the if ?
    $query .= 'counter DESC
  LIMIT '.$max_tags;
  }
  else
  {
    $query .= 'NULL';
  }

  $result = pwg_query($query);
  $tags = array();
  while($row = pwg_db_fetch_assoc($result))
  {
    $row['name'] = trigger_change('render_tag_name', $row['name'], $row);
    $tags[] = $row;
  }
  usort($tags, 'tag_alpha_compare');
  return $tags;
}

/**
 * Return a list of tags corresponding to any of ids, url_names or names.
 *
 * @param int[] $ids
 * @param string[] $url_names
 * @param string[] $names
 * @return array [id, name, url_name]
 */
function find_tags($ids=array(), $url_names=array(), $names=array() )
{
  $where_clauses = array();
  if (!empty($ids))
  {
    $where_clauses[] = 'id IN ('.implode(',', $ids).')';
  }
  if (!empty($url_names))
  {
    $where_clauses[] =
      'url_name IN (\''. implode('\', \'', $url_names) .'\')';
  }
  if (!empty($names))
  {
    $where_clauses[] =
      'name IN (\''. implode('\', \'', $names) .'\')';
  }
  if (empty($where_clauses))
  {
    return array();
  }

  $query = '
SELECT *
  FROM '.TAGS_TABLE.'
  WHERE '. implode( '
    OR ', $where_clauses);

  return query2array($query);
}

function tags_id_compare($a, $b)
{
  return ($a['id'] < $b['id']) ? -1 : 1;
}

function tags_counter_compare($a, $b)
{
  if ($a['counter'] == $b['counter'])
  {
    return tags_id_compare($a, $b);
  }

  return ($a['counter'] < $b['counter']) ? +1 : -1;
}
?>