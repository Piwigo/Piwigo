<?php
// +-----------------------------------------------------------------------+
// | This file is part of Piwigo.                                          |
// |                                                                       |
// | For copyright and license information, please view the COPYING.txt    |
// | file that was distributed with this source code.                      |
// +-----------------------------------------------------------------------+

class c13y_internal
{
  function __construct()
  {
    add_event_handler('list_check_integrity', array(&$this, 'c13y_version'));
    add_event_handler('list_check_integrity', array(&$this, 'c13y_exif'));
    add_event_handler('list_check_integrity', array(&$this, 'c13y_user'));
    add_event_handler('list_check_integrity', array(&$this, 'c13y_upload_path'));
    add_event_handler('list_check_integrity', array(&$this, 'c13y_binary_columns'));
    add_event_handler('list_check_integrity', array(&$this, 'c13y_auto_increment'));
    add_event_handler('list_check_integrity', array(&$this, 'c13y_tables_engine'));
    add_event_handler('list_check_integrity', array(&$this, 'c13y_tables_charset'));
  }

  /**
   * Check version
   *
   * @param c13y object
   * @return void
   */
  function c13y_version($c13y)
  {
    global $conf;

    $check_list = array();

    $check_list[] = array(
        'type' => 'PHP',
        'current' => phpversion(),
        'required' => REQUIRED_PHP_VERSION,
        'is_too_old' => version_compare(phpversion(), REQUIRED_PHP_VERSION, '<'),
        );

    // MariaDB has its own required version, and may announce itself as
    // "5.5.5-10.6.23-MariaDB": a plain version_compare with the MySQL
    // required version would be wrong
    $db_check = array(
      'type' => 'MySQL',
      'current' => pwg_get_db_version(),
      'required' => REQUIRED_MYSQL_VERSION,
      'is_too_old' => version_compare(pwg_get_db_version(), REQUIRED_MYSQL_VERSION, '<'),
      );

    if (function_exists('pwg_db_get_version_requirement_failure'))
    {
      $failure = pwg_db_get_version_requirement_failure();
      $db_check['is_too_old'] = !is_null($failure);

      if (!is_null($failure))
      {
        $db_check['type'] = $failure['engine'];
        $db_check['required'] = $failure['required'];
      }
    }

    $check_list[] = $db_check;

    foreach ($check_list as $elem)
    {
      if ($elem['is_too_old'])
      {
        $c13y->add_anomaly(
          sprintf(l10n('The version of %s [%s] installed is not compatible with the version required [%s]'), $elem['type'], $elem['current'], $elem['required']),
          null,
          null,
          l10n('You need to upgrade your system to take full advantage of the application else the application will not work correctly, or not at all')
          .'<br>'.
          $c13y->get_htlm_links_more_info());
      }
    }
  }

  /**
   * Check exif
   *
   * @param c13y object
   * @return void
   */
  function c13y_exif($c13y)
  {
    global $conf;

    foreach (array('show_exif', 'use_exif') as $value)
    {
      if (($conf[$value]) and (!function_exists('exif_read_data')))
      {
        $c13y->add_anomaly(
          sprintf(l10n('%s value is not correct file because exif are not supported'), '$conf[\''.$value.'\']'),
          null,
          null,
          sprintf(l10n('%s must be to set to false in your local/config/config.inc.php file'), '$conf[\''.$value.'\']')
          .'<br>'.
          $c13y->get_htlm_links_more_info());
      }
    }
  }

  /**
   * Check user
   *
   * @param c13y object
   * @return void
   */
  function c13y_user($c13y)
  {
    global $conf;

    $c13y_users = array();
    $c13y_users[$conf['guest_id']] = array(
      'status' => 'guest',
      'l10n_non_existent' => 'Main "guest" user does not exist',
      'l10n_bad_status' => 'Main "guest" user status is incorrect');

    if ($conf['guest_id'] != $conf['default_user_id'])
    {
      $c13y_users[$conf['default_user_id']] = array(
        'password' => null,
        'l10n_non_existent' => 'Default user does not exist');
    }

    $c13y_users[$conf['webmaster_id']] = array(
      'status' => 'webmaster',
      'l10n_non_existent' => 'Main "webmaster" user does not exist',
      'l10n_bad_status' => 'Main "webmaster" user status is incorrect');

      $query = '
  select u.'.$conf['user_fields']['id'].' as id, ui.status
  from '.USERS_TABLE.' as u
    left join '.USER_INFOS_TABLE.' as ui
        on u.'.$conf['user_fields']['id'].' = ui.user_id
  where
    u.'.$conf['user_fields']['id'].' in ('.implode(',', array_keys($c13y_users)).')
  ;';


    $status = array();

    $result = pwg_query($query);
    while ($row = pwg_db_fetch_assoc($result))
    {
      $status[$row['id']] = $row['status'];
    }

    foreach ($c13y_users as $id => $data)
    {
      if (!array_key_exists($id, $status))
      {
        $c13y->add_anomaly(l10n($data['l10n_non_existent']), 'c13y_internal::c13y_correction_user',
          array('id' => $id, 'action' => 'creation'));
      }
      else
      if (!empty($data['status']) and $status[$id] != $data['status'])
      {
        $c13y->add_anomaly(l10n($data['l10n_bad_status']), 'c13y_internal::c13y_correction_user',
          array('id' => $id, 'action' => 'status'));
      }
    }
  }

  /**
   * Check that uploaded photos have a path with the format generated by function
   * add_uploaded_file, whatever $conf['upload_dir']. For example:
   * "./upload/2026/04/21/20260421155059-03e6d9cf.jpg"
   *
   * Photos added by synchronization have a free path, they are not checked.
   *
   * @param c13y object
   * @return void
   */
  function c13y_upload_path($c13y)
  {
    global $persistent_cache;

    $max_links = 10;

    // This check reads the path of all photos, so we avoid doing it each time the
    // dashboard is displayed. The persistent cache is purged by
    // invalidate_user_cache, which is called when photos are added.
    $cache_key = $persistent_cache->make_key('c13y_upload_path');
    if ($persistent_cache->get($cache_key, $is_ok))
    {
      return;
    }

    $query = '
SELECT
    id
  FROM '.IMAGES_TABLE.'
  WHERE storage_category_id IS NULL
    AND path NOT REGEXP \''.PATTERN_UPLOAD_PATH.'\'
  ORDER BY id ASC
;';
    $image_ids = query2array($query, null, 'id');
    $nb_images = count($image_ids);

    if (0 == $nb_images)
    {
      // only cache the "no anomaly" result, so that an anomaly disappears as soon
      // as it is fixed, even directly in the database
      $persistent_cache->set($cache_key, true);
      return;
    }

    $links = array();
    foreach (array_slice($image_ids, 0, $max_links) as $image_id)
    {
      $links[] = '<a href="'.get_root_url().'admin.php?page=photo-'.$image_id.'">#'.$image_id.'</a>';
    }

    $c13y->add_anomaly(
      l10n_dec('%d uploaded photo has an unexpected path', '%d uploaded photos have an unexpected path', $nb_images),
      null,
      null,
      l10n('Expected format: %s', UPLOAD_PATH_FORMAT)
      .'<br>'.
      implode(', ', $links).($nb_images > $max_links ? '...' : '')
      );
  }

  /**
   * Check that columns declared as "binary" in install/piwigo_structure-mysql.sql
   * are still case and accent sensitive. A "CONVERT TO CHARACTER SET" silently
   * applies the collation of the table to all columns.
   *
   * @param c13y object
   * @return void
   */
  function c13y_binary_columns($c13y)
  {
    $columns = self::get_wrong_binary_columns();

    if (count($columns) > 0)
    {
      $names = array();
      foreach ($columns as $column)
      {
        $names[] = $column['TABLE_NAME'].'.'.$column['COLUMN_NAME'];
      }

      $c13y->add_anomaly(
        l10n('Some database columns should be case and accent sensitive'),
        'c13y_internal::c13y_correction_binary_columns',
        null,
        implode(', ', $names)
        );
    }
  }

  /**
   * Returns the columns which should have a binary collation but do not
   *
   * @return array of TABLE_NAME, COLUMN_NAME
   */
  static function get_wrong_binary_columns()
  {
    global $prefixeTable;

    // columns declared as "binary" in install/piwigo_structure-mysql.sql
    $binary_columns = array(
      'categories' => 'permalink',
      'images' => 'file',
      'old_permalinks' => 'permalink',
      'plugins' => 'id',
      'sessions' => 'id',
      'tags' => 'url_name',
      'user_feed' => 'id',
      'user_mail_notification' => 'check_key',
      'users' => 'username',
      );

    $clauses = array();
    foreach ($binary_columns as $table => $column)
    {
      $clauses[] = '(TABLE_NAME = \''.pwg_db_real_escape_string($prefixeTable.$table).'\' AND COLUMN_NAME = \''.$column.'\')';
    }

    $query = '
SELECT
    TABLE_NAME AS TABLE_NAME,
    COLUMN_NAME AS COLUMN_NAME
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND COLLATION_NAME NOT LIKE \'%\\_bin\'
    AND ('.implode('
      OR ', $clauses).')
  ORDER BY TABLE_NAME
;';
    return query2array($query);
  }

  /**
   * Set a binary collation on columns which should have one. No risk of duplicate
   * entry on UNIQUE indexes: a binary collation is stricter than the current one.
   *
   * @return boolean true if ok else false
   */
  static function c13y_correction_binary_columns()
  {
    foreach (self::get_wrong_binary_columns() as $column)
    {
      list(, $create_table) = pwg_db_fetch_row(pwg_query('SHOW CREATE TABLE `'.$column['TABLE_NAME'].'`;'));

      // `username` varchar(100) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
      $pattern = '/^\s*(`'.$column['COLUMN_NAME'].'` \w+(?:\([^)]*\))?)(?: CHARACTER SET \w+)?(?: COLLATE \w+)?(.*?),?$/m';
      if (!preg_match($pattern, $create_table, $matches))
      {
        return false;
      }

      pwg_query('ALTER TABLE `'.$column['TABLE_NAME'].'` MODIFY '.$matches[1].' CHARACTER SET utf8mb4 COLLATE utf8mb4_bin'.$matches[2].';');
    }

    return 0 == count(self::get_wrong_binary_columns());
  }

  /**
   * Check that columns declared as "auto_increment" in
   * install/piwigo_structure-mysql.sql still are. An incomplete database import
   * may lose this property. Without it, new lines are created with id=0.
   *
   * @param c13y object
   * @return void
   */
  function c13y_auto_increment($c13y)
  {
    $names = array(
      'correctable' => array(),
      'duplicates' => array(),
      );

    foreach (self::get_lost_auto_increment_columns() as $column)
    {
      $type = $column['has_duplicates'] ? 'duplicates' : 'correctable';
      $names[$type][] = $column['TABLE_NAME'].'.'.$column['COLUMN_NAME'];
    }

    if (count($names['correctable']) > 0)
    {
      $c13y->add_anomaly(
        l10n('Some database columns have lost their AUTO_INCREMENT property'),
        'c13y_internal::c13y_correction_auto_increment',
        null,
        implode(', ', $names['correctable'])
        );
    }

    if (count($names['duplicates']) > 0)
    {
      $c13y->add_anomaly(
        l10n('Some database columns have lost their AUTO_INCREMENT property'),
        null,
        null,
        implode(', ', $names['duplicates'])
        .'<br>'.
        l10n('Impossible automatic correction: several lines have the same identifier')
        );
    }
  }

  /**
   * Returns the columns which should be AUTO_INCREMENT but are not
   *
   * @return array of TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, COLUMN_KEY, has_duplicates
   */
  static function get_lost_auto_increment_columns()
  {
    global $prefixeTable;

    // columns declared as "auto_increment" in install/piwigo_structure-mysql.sql
    $auto_increment_columns = array(
      'activity' => 'activity_id',
      'categories' => 'id',
      'comments' => 'id',
      'groups' => 'id',
      'history' => 'id',
      'history_summary' => 'history_summary_id',
      'image_format' => 'format_id',
      'image_person' => 'id',
      'images' => 'id',
      'persons' => 'id',
      'search' => 'id',
      'sites' => 'id',
      'tags' => 'id',
      'user_auth_keys' => 'auth_key_id',
      'users' => 'id',
      );

    $clauses = array();
    foreach ($auto_increment_columns as $table => $column)
    {
      $clauses[] = '(TABLE_NAME = \''.pwg_db_real_escape_string($prefixeTable.$table).'\' AND COLUMN_NAME = \''.$column.'\')';
    }

    $query = '
SELECT
    TABLE_NAME AS TABLE_NAME,
    COLUMN_NAME AS COLUMN_NAME,
    COLUMN_TYPE AS COLUMN_TYPE,
    COLUMN_KEY AS COLUMN_KEY
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND EXTRA NOT LIKE \'%auto_increment%\'
    AND ('.implode('
      OR ', $clauses).')
  ORDER BY TABLE_NAME
;';
    $columns = query2array($query);

    foreach ($columns as $idx => $column)
    {
      // lines with id=0 are not a problem, the correction gives them a new id
      $query = '
SELECT
    `'.$column['COLUMN_NAME'].'`
  FROM `'.$column['TABLE_NAME'].'`
  WHERE `'.$column['COLUMN_NAME'].'` != 0
  GROUP BY `'.$column['COLUMN_NAME'].'`
  HAVING COUNT(*) > 1
  LIMIT 1
;';
      $columns[$idx]['has_duplicates'] = ('PRI' != $column['COLUMN_KEY'] and count(query2array($query)) > 0);
    }

    return $columns;
  }

  /**
   * Restore the AUTO_INCREMENT property, and the primary key if it was lost too.
   * The database server gives a new id to lines with id=0.
   *
   * @return boolean true if ok else false
   */
  static function c13y_correction_auto_increment()
  {
    foreach (self::get_lost_auto_increment_columns() as $column)
    {
      if ($column['has_duplicates'])
      {
        continue;
      }

      $query = '
ALTER TABLE `'.$column['TABLE_NAME'].'`
  MODIFY `'.$column['COLUMN_NAME'].'` '.$column['COLUMN_TYPE'].' NOT NULL AUTO_INCREMENT';

      if ('PRI' != $column['COLUMN_KEY'])
      {
        $query.= ',
  ADD PRIMARY KEY (`'.$column['COLUMN_NAME'].'`)';
      }

      pwg_query($query.'
;');

      if (CATEGORIES_TABLE == $column['TABLE_NAME'])
      {
        // uppercats and global_rank of albums which had id=0 are wrong
        update_uppercats();
        update_global_rank();
        invalidate_user_cache();
      }
    }

    foreach (self::get_lost_auto_increment_columns() as $column)
    {
      if (!$column['has_duplicates'])
      {
        return false;
      }
    }

    return true;
  }

  /**
   * Check that Piwigo tables use the InnoDB storage engine. Typically, importing
   * an old dump creates MyISAM tables.
   *
   * @since 17
   * @param c13y object
   * @return void
   */
  function c13y_tables_engine($c13y)
  {
    $tables = self::get_wrong_engine_tables();

    if (count($tables) > 0)
    {
      $c13y->add_anomaly(
        l10n('Some database tables should use the InnoDB storage engine'),
        'c13y_internal::c13y_correction_tables_engine',
        null,
        implode(', ', $tables)
        );
    }
  }

  /**
   * Check that Piwigo tables, and all their text columns, use the utf8mb4
   * character set. No automatic correction: the conversion may create duplicate
   * entries on UNIQUE indexes and must keep the binary columns, see
   * install/db/184-database.php
   *
   * @since 17
   * @param c13y object
   * @return void
   */
  function c13y_tables_charset($c13y)
  {
    $tables_clause = self::get_piwigo_tables_clause();

    // MEMORY tables are not converted by the upgrade to Piwigo 17
    $query = '
SELECT
    TABLE_NAME AS TABLE_NAME,
    TABLE_COLLATION AS TABLE_COLLATION
  FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_TYPE = \'BASE TABLE\'
    AND '.$tables_clause.'
    AND ENGINE != \'MEMORY\'
  ORDER BY TABLE_NAME
;';
    $collation_of = query2array($query, 'TABLE_NAME', 'TABLE_COLLATION');

    $query = '
SELECT
    DISTINCT TABLE_NAME AS TABLE_NAME
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND '.$tables_clause.'
    AND CHARACTER_SET_NAME != \'utf8mb4\'
;';
    $tables_with_wrong_columns = query2array($query, null, 'TABLE_NAME');

    $tables = array();
    foreach ($collation_of as $table => $collation)
    {
      if (0 !== strpos((string)$collation, 'utf8mb4_') or in_array($table, $tables_with_wrong_columns))
      {
        $tables[] = $table;
      }
    }

    if (count($tables) > 0)
    {
      $c13y->add_anomaly(
        l10n('Some database tables should use the utf8mb4 character set'),
        null,
        null,
        implode(', ', $tables)
        .'<br>'.
        $c13y->get_htlm_links_more_info()
        );
    }
  }

  /**
   * Returns the SQL clause, on information_schema, to select the tables of Piwigo
   * (core and plugins). Same rules as install/db/184-database.php: without table
   * prefix, tables of plugins can't be distinguished from the tables of another
   * application, unless the database is declared as dedicated to Piwigo.
   *
   * @since 17
   * @return string
   */
  static function get_piwigo_tables_clause()
  {
    global $conf, $prefixeTable;

    if ('' !== $prefixeTable)
    {
      // no LIKE, "_" is a wildcard
      return 'LEFT(TABLE_NAME, '.strlen($prefixeTable).') = \''.pwg_db_real_escape_string($prefixeTable).'\'';
    }

    if ($conf['db_dedicated_to_piwigo'])
    {
      return '1=1';
    }

    // core tables, from the installation structure
    preg_match_all(
      '/CREATE TABLE `piwigo_(\w+)`/',
      file_get_contents(PHPWG_ROOT_PATH.'install/piwigo_structure-mysql.sql'),
      $matches
      );

    return 'TABLE_NAME IN (\''.implode('\', \'', $matches[1]).'\')';
  }

  /**
   * Returns the tables of Piwigo which should use the InnoDB storage engine but
   * do not. Other engines (MEMORY...) are a choice of the plugin.
   *
   * @since 17
   * @return string[]
   */
  static function get_wrong_engine_tables()
  {
    $query = '
SELECT
    TABLE_NAME AS TABLE_NAME
  FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_TYPE = \'BASE TABLE\'
    AND '.self::get_piwigo_tables_clause().'
    AND ENGINE IN (\'MyISAM\', \'Aria\')
  ORDER BY TABLE_NAME
;';
    return query2array($query, null, 'TABLE_NAME');
  }

  /**
   * Convert tables to InnoDB
   *
   * @since 17
   * @return boolean true if ok else false
   */
  static function c13y_correction_tables_engine()
  {
    // the conversion of a big history table may be long
    @set_time_limit(0);

    foreach (self::get_wrong_engine_tables() as $table)
    {
      pwg_query('ALTER TABLE `'.$table.'` ENGINE=InnoDB, ROW_FORMAT=DYNAMIC;');

      // index statistics are not refreshed by the conversion
      pwg_query('ANALYZE TABLE `'.$table.'`;');
    }

    return 0 == count(self::get_wrong_engine_tables());
  }

  /**
   * Do correction user
   *
   * @param user_id, action
   * @return boolean true if ok else false
   */
  static function c13y_correction_user($id, $action)
  {
    global $conf, $page;

    $result = false;

    if (!empty($id))
    {
      switch ($action)
      {
        case 'creation':
          if ($id == $conf['guest_id'])
          {
            $name = 'guest';
            $password = null;
          }
          else if  ($id == $conf['default_user_id'])
          {
            $name = 'guest';
            $password = null;
          }
          else if  ($id == $conf['webmaster_id'])
          {
            $name = 'webmaster';
            $password = generate_key(6);
          }

          if (isset($name))
          {
            $name_ok = false;
            while (!$name_ok)
            {
              $name_ok = (get_userid($name) === false);
              if (!$name_ok)
              {
                $name .= generate_key(1);
              }
            }

            $inserts = array(
              array(
                'id'       => $id,
                'username' => addslashes($name),
                'password' => is_null($password) ? null : $conf['password_hash']($password)
                ),
              );
            mass_inserts(USERS_TABLE, array_keys($inserts[0]), $inserts);

            // user_infos may still have a line for this user
            $query = '
SELECT
    COUNT(*)
  FROM '.USER_INFOS_TABLE.'
  WHERE user_id = '.$id.'
;';
            list($nb_infos) = pwg_db_fetch_row(pwg_query($query));
            if (0 == $nb_infos)
            {
              create_user_infos($id);
            }

            $page['infos'][] = sprintf(l10n('User "%s" created with "%s" like password'), $name, $password);

            $result = true;
          }
          break;
        case 'status':
          if ($id == $conf['guest_id'])
          {
            $status = 'guest';
          }
          else if  ($id == $conf['default_user_id'])
          {
            $status = 'guest';
          }
          else if  ($id == $conf['webmaster_id'])
          {
            $status = 'webmaster';
          }

          if (isset($status))
          {
            $updates = array(
              array(
                'user_id' => $id,
                'status'  => $status
                ),
              );
            mass_updates(USER_INFOS_TABLE,
              array('primary' => array('user_id'),'update' => array('status')),
              $updates);

            $page['infos'][] = sprintf(l10n('Status of user "%s" updated'), get_username($id));

            $result = true;
          }
          break;
      }
    }

    return $result;
  }
}

?>
