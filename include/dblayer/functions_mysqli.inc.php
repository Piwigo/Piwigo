<?php
// +-----------------------------------------------------------------------+
// | This file is part of Piwigo.                                          |
// |                                                                       |
// | For copyright and license information, please view the COPYING.txt    |
// | file that was distributed with this source code.                      |
// +-----------------------------------------------------------------------+

/**
 * @package functions\mysql
 */

define('DB_ENGINE', 'MySQL');
// utf8mb4 with InnoDB needs ROW_FORMAT=DYNAMIC and large index prefixes
// (3072 bytes), enabled by default since MySQL 5.7.7 / MariaDB 10.2.2
define('REQUIRED_MYSQL_VERSION', '5.7.7');
define('REQUIRED_MARIADB_VERSION', '10.2.2');

define('DB_REGEX_OPERATOR', 'REGEXP');
define('DB_RANDOM_FUNCTION', 'RAND');


/**
 * Connect to database and store MySQLi resource in __$mysqli__ global variable.
 *
 * @param string $host
 *    - localhost
 *    - 1.2.3.4:3405
 *    - /path/to/socket
 * @param string $user
 * @param string $password
 * @param string $database
 *
 * @throws Exception
 */
function pwg_db_connect($host, $user, $password, $database)
{
  global $mysqli;

  $port = null;
  $socket = null;
  
  if (strpos($host, '/') === 0)
  {
    $socket = $host;
    $host = null;
  }
  elseif (strpos($host, ':') !== false)
  {
    list($host, $port) = explode(':', $host);
    $port = (int) $port;
  }

  $dbname = '';
  
  $mysqli = new mysqli($host, $user, $password, $dbname, $port, $socket);
  if (mysqli_connect_error())
  {
    throw new Exception("Can't connect to server");
  }
  if (!$mysqli->select_db($database))
  {
    throw new Exception('Connection to server succeed, but it was impossible to connect to database');
  }

  // MySQL 5.7 default settings forbid to select a colum that is not in the
  // group by. We've used that in Piwigo, for years. As an immediate solution
  // we can remove this constraint in the current MySQL session.
  list($sql_mode_current) = pwg_db_fetch_row(pwg_query('SELECT @@SESSION.sql_mode'));

  // remove ONLY_FULL_GROUP_BY from the list
  $sql_mode_altered = implode(',', array_diff(explode(',', $sql_mode_current), array('ONLY_FULL_GROUP_BY')));

  if ($sql_mode_altered != $sql_mode_current)
  {
    pwg_query("SET SESSION sql_mode='".$sql_mode_altered."'");
  }
}

/**
 * Returns the character set to use for the database connection and for
 * new tables.
 *
 * Existing local/config/database.inc.php files define DB_CHARSET as 'utf8'
 * (an alias of utf8mb3, no emoji). We read it as utf8mb4 instead of
 * rewriting the file during the upgrade.
 *
 * @since 17
 * @return string
 */
function pwg_db_get_charset()
{
  if (!defined('DB_CHARSET') or in_array(strtolower(DB_CHARSET), array('', 'utf8', 'utf8mb3')))
  {
    return 'utf8mb4';
  }

  return DB_CHARSET;
}

/**
 * Returns the best utf8mb4 collation available on the server.
 *
 * utf8mb4_general_ci and utf8mb4_unicode_ci give the same weight to every
 * supplementary character: all emojis would compare as equal.
 * utf8mb4_unicode_520_ci gives them distinct weights and exists on both
 * MySQL and MariaDB.
 *
 * @since 17
 * @return string|null
 */
function pwg_db_get_best_collation()
{
  foreach (array('utf8mb4_unicode_520_ci', 'utf8mb4_unicode_ci') as $candidate)
  {
    if (pwg_db_num_rows(pwg_query('SHOW COLLATION LIKE \''.$candidate.'\';')) > 0)
    {
      return $candidate;
    }
  }

  return null;
}

/**
 * Returns the collation to use for new tables (plugins).
 *
 * DB_COLLATE when it is set, otherwise the collation of the core config
 * table, so that tables created by plugins match the core tables (joins on
 * text columns with different collations fail with "Illegal mix of
 * collations").
 *
 * @since 17
 * @return string|null
 */
function pwg_db_get_collation()
{
  global $prefixeTable;
  static $collation = false;

  if (false !== $collation)
  {
    return $collation;
  }

  $collation = null;

  if (defined('DB_COLLATE') and 0 === strpos(DB_COLLATE, 'utf8mb4_'))
  {
    $collation = DB_COLLATE;
    return $collation;
  }

  $query = '
SELECT TABLE_COLLATION
  FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = \''.pwg_db_real_escape_string($prefixeTable.'config').'\'
;';
  $result = pwg_query($query);
  if ($row = pwg_db_fetch_row($result) and 0 === strpos((string)$row[0], 'utf8mb4_'))
  {
    $collation = $row[0];
  }

  return $collation;
}

/**
 * Set charset for database connection.
 */
function pwg_db_check_charset()
{
  global $mysqli;

  $mysqli->set_charset(pwg_db_get_charset());
}

/**
 * Returns the required version of the database server, or null when the
 * server is recent enough.
 *
 * @since 17
 * @return array|null array('engine' => 'MySQL'|'MariaDB', 'required' => '5.7.7')
 */
function pwg_db_get_version_requirement_failure()
{
  $current_version = pwg_get_db_version();

  // MariaDB 10.x may announce itself as "5.5.5-10.x.y-MariaDB" in the
  // connection handshake
  $is_mariadb = (false !== stripos($current_version, 'mariadb'));
  $numeric_version = preg_replace('/^5\.5\.5-/', '', $current_version);
  $numeric_version = preg_replace('/^(\d+\.\d+\.\d+).*$/', '$1', $numeric_version);

  $required_version = $is_mariadb ? REQUIRED_MARIADB_VERSION : REQUIRED_MYSQL_VERSION;

  if (version_compare($numeric_version, $required_version, '<'))
  {
    return array(
      'engine' => $is_mariadb ? 'MariaDB' : 'MySQL',
      'required' => $required_version,
      );
  }

  return null;
}

/**
 * Check MySQL/MariaDB version. Can call fatal_error().
 */
function pwg_db_check_version()
{
  $failure = pwg_db_get_version_requirement_failure();

  if (!is_null($failure))
  {
    fatal_error(
      sprintf(
        'your %s version is too old, you have "%s" and you need at least "%s"',
        $failure['engine'],
        pwg_get_db_version(),
        $failure['required']
        )
      );
  }
}

/**
 * Get Mysql Version.
 *
 * @return string
 */
function pwg_get_db_version() 
{
  global $mysqli;
  
  return $mysqli->server_info;
}

/**
 * Returns the collation that tables created by Piwigo (core or plugins)
 * must use: the collation of core tables or, before core tables are
 * converted (upgrade scripts before 184, install), the best available one.
 *
 * @since 17
 * @return string|null
 */
function pwg_db_get_target_collation()
{
  $collation = pwg_db_get_collation();
  if (empty($collation))
  {
    $collation = pwg_db_get_best_collation();
  }

  return $collation;
}

/**
 * Rewrites the utf8 charset and collation clauses of a SQL fragment:
 *
 * - "CHARACTER SET utf8" / "CHARSET=utf8" (or utf8mb3) becomes utf8mb4
 * - a utf8 charset without COLLATE gets the target collation: without it,
 *   MySQL would use the charset default collation (utf8mb4_general_ci or
 *   uca1400), not the table one, and joins with core columns would fail
 *   with "Illegal mix of collations"
 * - utf8_bin becomes utf8mb4_bin, other utf8/utf8mb3 collations become the
 *   target collation
 *
 * Explicit utf8mb4 collations and other charsets (latin1...) are kept.
 *
 * @since 17
 * @param string $sql
 * @param string $collation
 * @return string
 */
function pwg_db_rewrite_charset_clauses($sql, $collation)
{
  $sql = preg_replace_callback(
    '/\b(CHARACTER\s+SET|CHARSET)(\s*=?\s*)utf8(?:mb3|mb4)?\b(\s+(?:DEFAULT\s+)?COLLATE\s*=?\s*\w+)?/i',
    function($matches) use ($collation)
    {
      $clause = $matches[1].$matches[2].'utf8mb4';

      if (isset($matches[3]) and '' !== $matches[3])
      {
        // explicit collation, converted below if it is a utf8/utf8mb3 one
        return $clause.$matches[3];
      }

      return $clause.(empty($collation) ? '' : ' COLLATE '.$collation);
    },
    $sql
    );

  // only after COLLATE, never in string values (defaults, comments)
  $sql = preg_replace('/\b(COLLATE\s*=?\s*)utf8(?:mb3)?_bin\b/i', '${1}utf8mb4_bin', $sql);

  if (!empty($collation))
  {
    $sql = preg_replace('/\b(COLLATE\s*=?\s*)utf8(?:mb3)?_\w+/i', '${1}'.$collation, $sql);
  }

  return $sql;
}

/**
 * Rewrites CREATE TABLE and ALTER TABLE queries so that every Piwigo table
 * (core, plugins, themes) is InnoDB + utf8mb4, whatever the query asks for:
 *
 * - ENGINE=MyISAM (or the old TYPE=MyISAM) becomes ENGINE=InnoDB, except
 *   for temporary tables (not replicated, no need to change)
 * - utf8 charsets and collations, see pwg_db_rewrite_charset_clauses()
 * - a new table without charset gets DEFAULT CHARSET=utf8mb4 + collation
 *
 * Tables explicitly created in another charset (latin1...) keep it, and
 * CREATE TABLE ... LIKE / SELECT only get the engine change.
 *
 * @since 17
 * @param string $query
 * @return string
 */
function pwg_db_rewrite_table_query($query)
{
  $engine_pattern = '/\b(ENGINE|TYPE)\s*=?\s*MyISAM\b/i';

  // ALTER TABLE: old plugin upgrade scripts converting columns back to utf8
  if (preg_match('/^\s*ALTER\s+TABLE\b/i', $query))
  {
    $query = preg_replace($engine_pattern, 'ENGINE=InnoDB', $query);
    return pwg_db_rewrite_charset_clauses($query, pwg_db_get_target_collation());
  }

  if (!preg_match('/^\s*CREATE\s+(TEMPORARY\s+)?TABLE\s+(IF\s+NOT\s+EXISTS\s+)?[`\w.]+\s*(\S+)/i', $query, $matches))
  {
    return $query;
  }

  $is_temporary = ('' !== $matches[1]);

  // table options are after the closing parenthesis of the column list
  $is_structure = ('(' == $matches[3][0]);
  $end_of_columns = strrpos($query, ')');

  if (!$is_structure or false === $end_of_columns)
  {
    // CREATE TABLE ... LIKE / AS SELECT: only the engine
    return $is_temporary ? $query : preg_replace($engine_pattern, 'ENGINE=InnoDB', $query);
  }

  $columns = substr($query, 0, $end_of_columns + 1);
  $options = substr($query, $end_of_columns + 1);

  $collation = pwg_db_get_target_collation();

  // column level: "name varchar(255) CHARACTER SET utf8 COLLATE utf8_bin"
  $columns = pwg_db_rewrite_charset_clauses($columns, $collation);

  // table level
  if (!$is_temporary)
  {
    $options = preg_replace($engine_pattern, 'ENGINE=InnoDB', $options);
  }

  if (preg_match('/\b(?:CHARACTER\s+SET|CHARSET)\s*=?\s*(\w+)/i', $options, $charset_matches))
  {
    if (!preg_match('/^utf8(mb3|mb4)?$/i', $charset_matches[1]))
    {
      // explicitly another charset (latin1...): respected
      return $columns.$options;
    }

    $options = pwg_db_rewrite_charset_clauses($options, $collation);
  }
  else
  {
    $options = rtrim($options, " \t\n\r;").' DEFAULT CHARSET=utf8mb4';
    if (!empty($collation))
    {
      $options.= ' COLLATE='.$collation;
    }
  }

  return $columns.$options;
}

/**
 * Execute a query
 *
 * @param string $query
 * @return mysqli_result|bool
 */
function pwg_query($query)
{
  global $mysqli, $conf, $page, $debug, $t2;

  // plugins and old upgrade scripts still create MyISAM/utf8 tables
  if ((false !== stripos($query, 'create') or false !== stripos($query, 'alter'))
    and preg_match('/^\s*(CREATE\s+(TEMPORARY\s+)?|ALTER\s+)TABLE\b/i', $query))
  {
    $query = pwg_db_rewrite_table_query($query);
  }

  $start = microtime(true);
  ($result = $mysqli->query($query)) or my_error($query, $conf['die_on_sql_error']);

  $time = microtime(true) - $start;

  if (!isset($page['count_queries']))
  {
    $page['count_queries'] = 0;
    $page['queries_time'] = 0;
  }

  $page['count_queries']++;
  $page['queries_time']+= $time;

  if ($conf['show_queries'])
  {
    $output = '';
    $output.= '<pre>['.$page['count_queries'].'] ';
    $output.= "\n".$query;
    $output.= "\n".'(this query time : ';
    $output.= '<b>'.number_format($time, 3, '.', ' ').' s)</b>';
    $output.= "\n".'(total SQL time  : ';
    $output.= number_format($page['queries_time'], 3, '.', ' ').' s)';
    $output.= "\n".'(total time      : ';
    $output.= number_format( ($time+$start-$t2), 3, '.', ' ').' s)';
    if ( $result!=null and preg_match('/\s*SELECT\s+/i',$query) )
    {
      $output.= "\n".'(num rows        : ';
      $output.= pwg_db_num_rows($result).' )';
    }
    elseif ( $result!=null
      and preg_match('/\s*INSERT|UPDATE|REPLACE|DELETE\s+/i',$query) )
    {
      $output.= "\n".'(affected rows   : ';
      $output.= pwg_db_changes().' )';
    }
    $output.= "</pre>\n";

    $debug .= $output;
  }

  return $result;
}

/**
 * Get max value plus one of a particular column.
 *
 * @param string $column
 * @param string $table
 * @param int
 */
function pwg_db_nextval($column, $table)
{
  $query = '
SELECT IF(MAX('.$column.')+1 IS NULL, 1, MAX('.$column.')+1)
  FROM '.$table;
  list($next) = pwg_db_fetch_row(pwg_query($query));

  return $next;
}

function pwg_db_changes() 
{
  global $mysqli;
  
  return $mysqli->affected_rows;
}

function pwg_db_num_rows($result) 
{
  return $result->num_rows ?? 0;
}

function pwg_db_fetch_array($result)
{
  return $result->fetch_array();
}

function pwg_db_fetch_assoc($result)
{
  return $result->fetch_assoc();
}

function pwg_db_fetch_row($result)
{
  return $result->fetch_row();
}

function pwg_db_fetch_object($result)
{
  return $result->fetch_object();
}

function pwg_db_free_result($result) 
{
  return $result->free_result();
}

function pwg_db_real_escape_string($s)
{
  global $mysqli;
  
  return isset($s) ? $mysqli->real_escape_string($s) : null;
}

function pwg_db_insert_id()
{
  global $mysqli;
  
  return $mysqli->insert_id;
}

function pwg_db_errno()
{
  global $mysqli;
  
  return $mysqli->errno;
}

function pwg_db_error()
{
  global $mysqli;
  
  return $mysqli->error;
}

function pwg_db_close()
{
  global $mysqli;
  
  return $mysqli->close();
}


define('MASS_UPDATES_SKIP_EMPTY', 1);

/**
 * Updates multiple lines in a table.
 *
 * @param string $tablename
 * @param array $dbfields - contains 'primary' and 'update' arrays
 * @param array $datas - indexed by column names
 * @param int $flags - if MASS_UPDATES_SKIP_EMPTY, empty values do not overwrite existing ones
 */
function mass_updates($tablename, $dbfields, $datas, $flags=0)
{
  if (count($datas) == 0)
  {
    return;
  }

  // we use the multi table update or N update queries
  if (count($datas) < 10)
  {
    foreach ($datas as $data)
    {
      $is_first = true;

      $query = '
UPDATE '.protect_column_name($tablename).'
  SET ';

      foreach ($dbfields['update'] as $key)
      {
        $separator = $is_first ? '' : ",\n    ";

        if (isset($data[$key]) and $data[$key] != '')
        {
          $query.= $separator.protect_column_name($key).' = \''.$data[$key].'\'';
        }
        else
        {
          if ($flags & MASS_UPDATES_SKIP_EMPTY)
          {
            continue; // next field
          }
          $query.= $separator.protect_column_name($key).' = NULL';
        }
        $is_first = false;
      }

      if (!$is_first)
      {// only if one field at least updated
        $is_first = true;

        $query.= '
  WHERE ';
        foreach ($dbfields['primary'] as $key)
        {
          if (!$is_first)
          {
            $query.= ' AND ';
          }
          if (isset($data[$key]))
          {
            $query.= protect_column_name($key).' = \''.$data[$key].'\'';
          }
          else
          {
            $query.= protect_column_name($key).' IS NULL';
          }
          $is_first = false;
        }

        pwg_query($query);
      }
    } // foreach update
  } // if count<X
  else
  {
    // creation of the temporary table
    $result = pwg_query('SHOW FULL COLUMNS FROM '.protect_column_name($tablename));
    $columns = array();
    $all_fields = array_merge($dbfields['primary'], $dbfields['update']);

    while ($row = pwg_db_fetch_assoc($result))
    {
      if (in_array($row['Field'], $all_fields))
      {
        $column = '`'.$row['Field'].'`';
        $column.= ' '.$row['Type'];

        $nullable = true;
        if (!isset($row['Null']) or $row['Null'] == '' or $row['Null']=='NO')
        {
          $column.= ' NOT NULL';
          $nullable = false;
        }
        if (isset($row['Default']))
        {
          $column.= " default '".$row['Default']."'";
        }
        elseif ($nullable)
        {
          $column.= " default NULL";
        }
        if (isset($row['Collation']) and $row['Collation'] != 'NULL')
        {
          $column.= " collate '".$row['Collation']."'";
        }
        $columns[] = $column;
      }
    }

    $temporary_tablename = $tablename.'_'.micro_seconds();

    $query = '
CREATE TABLE '.$temporary_tablename.'
(
  '.implode(",\n  ", $columns).',
  UNIQUE KEY the_key ('.implode(',', $dbfields['primary']).')
)';

    pwg_query($query);
    mass_inserts($temporary_tablename, $all_fields, $datas);

    if ($flags & MASS_UPDATES_SKIP_EMPTY)
      $func_set = function($s) { return "t1.$s = IFNULL(t2.$s, t1.$s)"; };
    else
      $func_set = function($s) { return "t1.$s = t2.$s"; };

    // update of table by joining with temporary table
    $query = '
UPDATE '.protect_column_name($tablename).' AS t1, '.$temporary_tablename.' AS t2
  SET '.
      implode(
        "\n    , ",
        array_map($func_set,$dbfields['update'])
        ).'
  WHERE '.
      implode(
        "\n    AND ",
        array_map(
          function($s) { return "t1.$s = t2.$s"; },
          $dbfields['primary']
          )
        );
    pwg_query($query);

    pwg_query('DROP TABLE '.$temporary_tablename);
  }
}

/**
 * Updates one line in a table.
 *
 * @param string $tablename
 * @param array $datas
 * @param array $where
 * @param int $flags - if MASS_UPDATES_SKIP_EMPTY, empty values do not overwrite existing ones
 */
function single_update($tablename, $datas, $where, $flags=0)
{
  if (count($datas) == 0)
  {
    return;
  }

  $is_first = true;

  $query = '
UPDATE '.protect_column_name($tablename).'
  SET ';

  foreach ($datas as $key => $value)
  {
    $separator = $is_first ? '' : ",\n    ";

    if (isset($value) and $value !== '')
    {
      $query.= $separator.protect_column_name($key).' = \''.$value.'\'';
    }
    else
    {
      if ($flags & MASS_UPDATES_SKIP_EMPTY)
      {
        continue; // next field
      }
      $query.= $separator.protect_column_name($key).' = NULL';
    }
    $is_first = false;
  }

  if (!$is_first)
  {// only if one field at least updated
    $is_first = true;

    $query.= '
  WHERE ';

    foreach ($where as $key => $value)
    {
      if (!$is_first)
      {
        $query.= ' AND ';
      }
      if (isset($value))
      {
        $query.= protect_column_name($key).' = \''.$value.'\'';
      }
      else
      {
        $query.= protect_column_name($key).' IS NULL';
      }
      $is_first = false;
    }

    pwg_query($query);
  }
}

/**
 * Inserts multiple lines in a table.
 *
 * @param string $table_name
 * @param array $dbfields - fields from $datas which will be used
 * @param array $datas
 * @param array $options
 *    - boolean ignore - use "INSERT IGNORE"
 */
function mass_inserts($table_name, $dbfields, $datas, $options=array())
{
  $ignore = '';
  if (isset($options['ignore']) and $options['ignore'])
  {
    $ignore = 'IGNORE';
  }
  
  if (count($datas) != 0)
  {
    $first = true;

    $query = 'SHOW VARIABLES LIKE \'max_allowed_packet\'';
    list(, $packet_size) = pwg_db_fetch_row(pwg_query($query));
    $packet_size = $packet_size - 2000; // The last list of values MUST not exceed 2000 character*/
    $query = '';

    foreach ($datas as $insert)
    {
      if (strlen($query) >= $packet_size)
      {
        pwg_query($query);
        $first = true;
      }

      if ($first)
      {
        $query = '
INSERT '.$ignore.' INTO '.protect_column_name($table_name).'
  ('.implode(',', array_map('protect_column_name', $dbfields)).')
  VALUES';
        $first = false;
      }
      else
      {
        $query .= '
  , ';
      }

      $query .= '(';
      foreach ($dbfields as $field_id => $dbfield)
      {
        if ($field_id > 0)
        {
          $query .= ',';
        }

        if (!isset($insert[$dbfield]) or $insert[$dbfield] === '')
        {
          $query .= 'NULL';
        }
        else
        {
          $query .= "'".$insert[$dbfield]."'";
        }
      }
      $query .= ')';
    }

    pwg_query($query);
  }
}

/**
 * Inserts one line in a table.
 *
 * @param string $table_name
 * @param array $data
 * @param array $options
 *    - boolean ignore - use "INSERT IGNORE"
 */
function single_insert($table_name, $data, $options=array())
{
  $ignore = '';
  if (isset($options['ignore']) and $options['ignore'])
  {
    $ignore = 'IGNORE';
  }

  if (count($data) != 0)
  {
    $query = '
INSERT '.$ignore.' INTO '.protect_column_name($table_name).'
  ('.implode(',', array_map('protect_column_name', array_keys($data))).')
  VALUES';

    $query .= '(';
    $is_first = true;
    foreach ($data as $key => $value)
    {
      if (!$is_first)
      {
        $query .= ',';
      }
      else
      {
        $is_first = false;
      }
      
      if ($value === '' || is_null($value))
      {
        $query .= 'NULL';
      }
      else
      {
        $query .= "'".$value."'";
      }
    }
    $query .= ')';
    
    pwg_query($query);
  }
}

function protect_column_name($column_name)
{
  if ('`' != $column_name[0])
  {
    $column_name = '`'.$column_name.'`';
  }

  return $column_name;
}

/**
 * Do maintenance on all Piwigo tables
 */
function do_maintenance_all_tables()
{
  global $prefixeTable, $page;

  $myisam_tables = array();
  $innodb_tables = array();

  // List all tables, with their storage engine
  $query = '
SELECT TABLE_NAME, ENGINE
  FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_TYPE = \'BASE TABLE\'
    AND TABLE_NAME LIKE \''.pwg_db_real_escape_string($prefixeTable).'%\'
;';
  $result = pwg_query($query);
  while ($row = pwg_db_fetch_row($result))
  {
    if ('innodb' == strtolower((string)$row[1]))
    {
      $innodb_tables[] = $row[0];
    }
    else
    {
      $myisam_tables[] = $row[0];
    }
  }

  $mysqli_rc = true;

  // InnoDB recovers by itself after a crash and keeps rows ordered by
  // primary key: no REPAIR, no ORDER BY. OPTIMIZE would rebuild each table
  // (minutes on a big history table), ANALYZE only refreshes index
  // statistics.
  if (count($innodb_tables) > 0)
  {
    $query = 'ANALYZE TABLE '.implode(', ', $innodb_tables);
    $mysqli_rc = pwg_query($query);
  }

  // Repair MyISAM tables (plugins still creating MyISAM tables)
  if (count($myisam_tables) > 0)
  {
    $query = 'REPAIR TABLE '.implode(', ', $myisam_tables);
    $mysqli_rc = $mysqli_rc && pwg_query($query);
  }

  // Re-Order MyISAM tables
  foreach ($myisam_tables as $table_name)
  {
    $all_primary_key = array();

    $query = 'DESC '.$table_name.';';
    $result = pwg_query($query);
    while ($row = pwg_db_fetch_assoc($result))
    {
      if ($row['Key'] == 'PRI')
      {
        $all_primary_key[] = $row['Field'];
      }
    }

    if (count($all_primary_key) != 0)
    {
      $query = 'ALTER TABLE '.$table_name.' ORDER BY '.implode(', ', $all_primary_key).';';
      $mysqli_rc = $mysqli_rc && pwg_query($query);
    }
  }

  // Optimize MyISAM tables
  if (count($myisam_tables) > 0)
  {
    $query = 'OPTIMIZE TABLE '.implode(', ', $myisam_tables);
    $mysqli_rc = $mysqli_rc && pwg_query($query);
  }

  if ($mysqli_rc)
  {
    $page['infos'][] = l10n('All optimizations have been successfully completed.');
  }
  else
  {
    $page['errors'][] = l10n('Optimizations have been completed with some errors.');
  }
}

function pwg_db_concat($array)
{
  $string = implode(',', $array);
  return 'CONCAT('. $string.')';
}

function pwg_db_concat_ws($array, $separator)
{
  $string = implode(',', $array);
  return 'CONCAT_WS(\''.$separator.'\','. $string.')';
}

function pwg_db_cast_to_text($string)
{
  return $string;
}

/**
 * Returns an array containing the possible values of an enum field.
 *
 * @param string $table
 * @param string $field
 * @return string[]
 */
function get_enums($table, $field)
{
  $result = pwg_query('DESC '.$table);
  while ($row = pwg_db_fetch_assoc($result))
  {
    if ($row['Field'] == $field)
    {
      // parse enum('blue','green','black')
      $options = explode(',', substr($row['Type'], 5, -1));
      foreach ($options as $i => $option)
      {
        $options[$i] = str_replace("'", '',$option);
      }
    }
  }

  pwg_db_free_result($result);
  return $options;
}

/**
 * Checks if a variable is equivalent to true or false.
 *
 * @param mixed $input
 * @return bool
 */
function get_boolean($input)
{
  if ('false' === strtolower($input))
  {
    return false;
  }

  return (bool)$input;
}

/**
 * Returns string 'true' or 'false' if the given var is boolean.
 * If the input is another type, it is not changed.
 *
 * @param mixed $var
 * @return mixed
 */
function boolean_to_string($var)
{
  if (is_bool($var))
  {
    return $var ? 'true' : 'false';
  }
  else
  {
    return $var;
  }
}

function pwg_db_get_recent_period_expression($period, $date='CURRENT_DATE')
{
  if ($date!='CURRENT_DATE')
  {
    $date = '\''.$date.'\'';
  }

  return 'SUBDATE('.$date.',INTERVAL '.$period.' DAY)';
}

function pwg_db_get_recent_period($period, $date='CURRENT_DATE')
{
  $query = '
SELECT '.pwg_db_get_recent_period_expression($period);
  list($d) = pwg_db_fetch_row(pwg_query($query));

  return $d;
}

function pwg_db_get_flood_period_expression($seconds)
{
  return 'SUBDATE(NOW(), INTERVAL '.$seconds.' SECOND)';
}

function pwg_db_get_hour($date) 
{
  return 'HOUR('.$date.')';
}

function pwg_db_get_date_YYYYMM($date)
{
  return 'DATE_FORMAT('.$date.', \'%Y%m\')';
}

function pwg_db_get_date_MMDD($date)
{
  return 'DATE_FORMAT('.$date.', \'%m%d\')';
}

function pwg_db_get_year($date)
{
  return 'YEAR('.$date.')';
}

function pwg_db_get_month($date)
{
  return 'MONTH('.$date.')';
}

function pwg_db_get_week($date, $mode=null)
{
  if ($mode)
  {
    return 'WEEK('.$date.', '.$mode.')';
  }
  else
  {
    return 'WEEK('.$date.')';
  }
}

function pwg_db_get_dayofmonth($date)
{
  return 'DAYOFMONTH('.$date.')';
}

function pwg_db_get_dayofweek($date)
{
  return 'DAYOFWEEK('.$date.')';
}

function pwg_db_get_weekday($date)
{
  return 'WEEKDAY('.$date.')';
}

function pwg_db_date_to_ts($date) 
{
  return 'UNIX_TIMESTAMP('.$date.')';
}

/**
 * Returns (or send to standard output) the message concerning the 
 * error occured for the last mysql query.
 */
function my_error($header, $die)
{
  global $mysqli;
  
  $error = "[mysql error ".$mysqli->errno.'] '.$mysqli->error."\n";
  $error .= $header;

  if ($die)
  {
    fatal_error($error);
  }
  echo("<pre>");
  trigger_error($error, E_USER_WARNING);
  echo("</pre>");
}

/**
 * Builds an data array from a SQL query.
 * Depending on $key_name and $value_name it can return :
 *
 *    - an array of arrays of all fields (key=null, value=null)
 *        array(
 *          array('id'=>1, 'name'=>'DSC8956', ...),
 *          array('id'=>2, 'name'=>'DSC8957', ...),
 *          ...
 *          )
 *
 *    - an array of a single field (key=null, value='...')
 *        array('DSC8956', 'DSC8957', ...)
 *
 *    - an associative array of array of all fields (key='...', value=null)
 *        array(
 *          'DSC8956' => array('id'=>1, 'name'=>'DSC8956', ...),
 *          'DSC8957' => array('id'=>2, 'name'=>'DSC8957', ...),
 *          ...
 *          )
 *
 *    - an associative array of a single field (key='...', value='...')
 *        array(
 *          'DSC8956' => 1,
 *          'DSC8957' => 2,
 *          ...
 *          )
 *
 * @since 2.6
 *
 * @param string $query
 * @param string $key_name
 * @param string $value_name
 * @return array
 */
function query2array($query, $key_name=null, $value_name=null)
{
  $result = pwg_query($query);
  $data = array();

  if (isset($key_name))
  {
    if (isset($value_name))
    {
      while ($row = $result->fetch_assoc())
        $data[ $row[$key_name] ] = $row[$value_name];
    }
    else
    {
      while ($row = $result->fetch_assoc())
        $data[ $row[$key_name] ] = $row;
    }
  }
  else
  {
    if (isset($value_name))
    {
      while ($row = $result->fetch_assoc())
        $data[] = $row[$value_name];
    }
    else
    {
      while ($row = $result->fetch_assoc())
        $data[] = $row;
    }
  }

  return $data;
}

?>
