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

$upgrade_description = 'Convert tables to InnoDB and utf8mb4 (emoji support)';

global $mysqli, $prefixeTable, $conf;

@set_time_limit(0);

// Since PHP 8.1, mysqli throws mysqli_sql_exception on error by default:
// catch it to handle failures here instead of stopping the upgrade.
// Returns array(success, errno, error message).
$upgrade184_query = function($query) use ($mysqli)
{
  try
  {
    if ($mysqli->query($query))
    {
      return array(true, 0, '');
    }
    return array(false, $mysqli->errno, $mysqli->error);
  }
  catch (mysqli_sql_exception $e)
  {
    return array(false, $e->getCode(), $e->getMessage());
  }
};

// +-----------------------------------------------------------------------+
// | 1. Server compatibility                                               |
// +-----------------------------------------------------------------------+
//
// utf8mb4 + InnoDB needs ROW_FORMAT=DYNAMIC and large index prefixes
// (3072 bytes), enabled by default since MySQL 5.7.7 / MariaDB 10.2.2.
// Below that, an indexed VARCHAR(255) in utf8mb4 (1020 bytes) would fail.

list($server_version) = pwg_db_fetch_row(pwg_query('SELECT VERSION();'));
$is_mariadb = (false !== stripos($server_version, 'mariadb'));
$numeric_version = preg_replace('/^(\d+\.\d+\.\d+).*$/', '$1', $server_version);
$min_version = $is_mariadb ? '10.2.2' : '5.7.7';

if (version_compare($numeric_version, $min_version, '<'))
{
  die(
    'Piwigo 17 requires '.($is_mariadb ? 'MariaDB' : 'MySQL').' '.$min_version
    .' or newer (current: '.$server_version.'). Upgrade your database server'
    .' and run the Piwigo upgrade again.'
  );
}

// +-----------------------------------------------------------------------+
// | 2. Collation choice                                                   |
// +-----------------------------------------------------------------------+
//
// utf8mb4_general_ci and utf8mb4_unicode_ci give the same weight to every
// supplementary character: all emojis would compare as equal ('😤' = '😀').
// utf8mb4_unicode_520_ci gives them distinct weights and exists on both
// MySQL and MariaDB.

$collation = null;
foreach (array('utf8mb4_unicode_520_ci', 'utf8mb4_unicode_ci') as $candidate)
{
  if (pwg_db_num_rows(pwg_query('SHOW COLLATION LIKE \''.$candidate.'\';')) > 0)
  {
    $collation = $candidate;
    break;
  }
}

if (is_null($collation))
{
  die('No utf8mb4 collation available on this database server.');
}

// Without table prefix, Piwigo cannot tell its plugin tables from the
// tables of another application sharing the database: database-wide
// changes are only made when the database is declared as dedicated.
$db_dedicated = !empty($conf['db_dedicated_to_piwigo']);

// default charset of the database, for tables created later (plugins).
// Not fatal: some hosts do not grant ALTER on the database itself.
if ($db_dedicated)
{
  $upgrade184_query('ALTER DATABASE CHARACTER SET utf8mb4 COLLATE '.$collation.';');
}

// +-----------------------------------------------------------------------+
// | 3. Inventory                                                          |
// +-----------------------------------------------------------------------+

$query = '
SELECT
    TABLE_NAME,
    ENGINE,
    TABLE_COLLATION
  FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_TYPE = \'BASE TABLE\'
;';
$tables = query2array($query);

// tables with at least one text column not yet in utf8mb4
$query = '
SELECT
    DISTINCT TABLE_NAME
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND CHARACTER_SET_NAME IS NOT NULL
    AND CHARACTER_SET_NAME != \'utf8mb4\'
;';
$tables_old_charset = query2array($query, null, 'TABLE_NAME');

// latin1 columns may contain double-encoded UTF-8 (very old installs or
// plugins), CONVERT TO would then double-encode it again: we only warn.
$query = '
SELECT
    DISTINCT TABLE_NAME
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND CHARACTER_SET_NAME = \'latin1\'
;';
$tables_latin1 = query2array($query, null, 'TABLE_NAME');

// Columns with a binary collation (users.username, categories.permalink,
// tags.url_name...) are case and accent sensitive and must remain so.
// CONVERT TO applies the same collation to all columns, even if the same
// ALTER TABLE also has a MODIFY on the column, and then fails on UNIQUE
// indexes ('Paul' vs 'paul'). For tables having such columns, we redefine
// each text column instead.
$query = '
SELECT
    TABLE_NAME,
    COLUMN_NAME,
    COLLATION_NAME
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND COLLATION_NAME IS NOT NULL
;';
$text_columns = array();
$tables_with_binary = array();
foreach (query2array($query) as $row)
{
  $is_binary = ('_bin' == substr($row['COLLATION_NAME'], -4));
  $text_columns[ $row['TABLE_NAME'] ][ $row['COLUMN_NAME'] ] = $is_binary;
  if ($is_binary)
  {
    $tables_with_binary[ $row['TABLE_NAME'] ] = true;
  }
}

// core tables, from the installation structure
preg_match_all(
  '/CREATE TABLE `piwigo_(\w+)`/',
  file_get_contents(PHPWG_ROOT_PATH.'install/piwigo_structure-mysql.sql'),
  $matches
  );
$core_tables = array();
foreach ($matches[1] as $core_table)
{
  $core_tables[] = $prefixeTable.$core_table;
}

// +-----------------------------------------------------------------------+
// | 4. Conversion                                                         |
// +-----------------------------------------------------------------------+
//
// Idempotent: tables already converted are skipped. If the upgrade is
// interrupted (timeout on a big history table), running it again resumes
// where it stopped.

// ALTER TABLE copies every row and checks it against the SQL mode of the
// session. Old galleries may have '0000-00-00 00:00:00' dates (in column
// lastmodified for example), refused with NO_ZERO_DATE, which is part of the
// default SQL mode since MySQL 5.7. These dates were already there before the
// upgrade: we keep them as they are, and accept them during the conversion.
// TRADITIONAL is a shortcut which would bring NO_ZERO_DATE back.
list($sql_mode_before) = pwg_db_fetch_row(pwg_query('SELECT @@SESSION.sql_mode;'));
$sql_mode_conversion = implode(
  ',',
  array_diff(
    explode(',', $sql_mode_before),
    array('NO_ZERO_DATE', 'NO_ZERO_IN_DATE', 'TRADITIONAL')
  )
);
pwg_query('SET SESSION sql_mode = \''.$sql_mode_conversion.'\';');

$converted = 0;
$warnings = array();
$errors = array();
$not_converted = array();

foreach ($tables as $table)
{
  $name = $table['TABLE_NAME'];

  // only Piwigo tables (core + plugins), never other applications sharing
  // the same database
  if ('' !== $prefixeTable and 0 !== strpos($name, $prefixeTable))
  {
    continue;
  }

  // MEMORY is a choice of the plugin, for temporary data which should not be
  // written on disk
  if ('memory' == strtolower((string)$table['ENGINE']))
  {
    continue;
  }

  $needs_engine = ('innodb' != strtolower((string)$table['ENGINE']));
  $needs_charset = (
    in_array($name, $tables_old_charset)
    || 0 !== strpos((string)$table['TABLE_COLLATION'], 'utf8mb4_')
  );

  if (!$needs_engine and !$needs_charset)
  {
    continue;
  }

  // without prefix, a table which is not a core table may belong to a
  // plugin or to another application
  if ('' === $prefixeTable and !$db_dedicated and !in_array($name, $core_tables))
  {
    $not_converted[] = $name;
    continue;
  }

  if (in_array($name, $tables_latin1))
  {
    $warnings[] = $name.': latin1 columns converted, check for double-encoded characters';
  }

  // Changing collation can create duplicates on UNIQUE indexes (e.g. 'ß'
  // vs 'ss' between utf8_general_ci and utf8mb4_unicode_520_ci). On
  // duplicate entry, fall back to the utf8mb4 equivalent of the current
  // collation, which keeps the same comparison rules for existing data.
  $collations_to_try = array($collation);

  $fallback = preg_replace('/^utf8(mb3)?_/', 'utf8mb4_', (string)$table['TABLE_COLLATION']);
  if (0 !== strpos($fallback, 'utf8mb4_'))
  {
    $fallback = 'utf8mb4_general_ci';
  }
  if ($fallback != $collation)
  {
    $collations_to_try[] = $fallback;
  }

  // current definition of text columns: before and after the charset
  $column_definitions = array();
  if ($needs_charset and isset($tables_with_binary[$name]))
  {
    list(, $create_table) = pwg_db_fetch_row(pwg_query('SHOW CREATE TABLE `'.$name.'`;'));

    foreach ($text_columns[$name] as $column => $is_binary)
    {
      // `username` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_bin NOT NULL DEFAULT '',
      $pattern = '/^\s*(`'.preg_quote($column, '/').'` \w+(?:\([^)]*\))?)(?: CHARACTER SET \w+)?(?: COLLATE \w+)?(.*?),?$/m';
      if (!preg_match($pattern, $create_table, $matches))
      {
        $errors[] = $name.': cannot read the definition of column '.$column;
        continue 2;
      }
      $column_definitions[] = array($matches[1], $matches[2], $is_binary);
    }
  }

  $done = false;
  $last_error = '';

  foreach ($collations_to_try as $try_collation)
  {
    $clauses = array('ENGINE=InnoDB', 'ROW_FORMAT=DYNAMIC');
    if (count($column_definitions) > 0)
    {
      $clauses[] = 'DEFAULT CHARACTER SET utf8mb4 COLLATE '.$try_collation;
      foreach ($column_definitions as list($before_charset, $after_charset, $is_binary))
      {
        $clauses[] = 'MODIFY '.$before_charset
          .' CHARACTER SET utf8mb4 COLLATE '.($is_binary ? 'utf8mb4_bin' : $try_collation)
          .$after_charset;
      }
    }
    elseif ($needs_charset)
    {
      $clauses[] = 'CONVERT TO CHARACTER SET utf8mb4 COLLATE '.$try_collation;
    }

    list($success, $errno, $error) = $upgrade184_query('ALTER TABLE `'.$name.'` '.implode(', ', $clauses).';');

    if ($success)
    {
      $done = true;
      $converted++;

      // without fresh index statistics, the optimizer may choose very slow
      // plans until the next restart of the database server
      $upgrade184_query('ANALYZE TABLE `'.$name.'`;');

      if ($try_collation != $collation)
      {
        $warnings[] = $name.': duplicate entries with '.$collation.', converted with '.$try_collation.' instead';
      }
      break;
    }

    $last_error = '['.$errno.'] '.$error;

    // only a duplicate entry (1062) is worth a retry with another collation
    if (!$needs_charset or 1062 != $errno)
    {
      break;
    }
  }

  if (!$done)
  {
    $errors[] = $name.': '.$last_error;
  }
}

pwg_query('SET SESSION sql_mode = \''.$sql_mode_before.'\';');

// +-----------------------------------------------------------------------+
// | 5. Report                                                             |
// +-----------------------------------------------------------------------+

if (count($errors) > 0)
{
  // the upgrade is not marked as applied, it will run again (and resume)
  // once the problem is fixed
  die(
    "InnoDB/utf8mb4 conversion failed on some tables:\n"
    .implode("\n", $errors)
    ."\n\nFix them and run the upgrade again, converted tables will be skipped."
  );
}

// upgrade.description is a VARCHAR(255), with a prefix added by the
// upgrade script ("[migration from 16.0.0 to 17.0.0, 12.345 s] "): only
// counts are stored, details are displayed
$counts = array($converted.' tables converted', 'collation '.$collation);
if (count($warnings) > 0)
{
  $counts[] = count($warnings).' warnings';
}
if (count($not_converted) > 0)
{
  $counts[] = count($not_converted).' tables not converted';
}
$upgrade_description .= ' ('.implode(', ', $counts).')';

echo "\n".$upgrade_description."\n";

if (count($warnings) > 0)
{
  echo "\nWarnings:\n".implode("\n", $warnings)."\n";
}

if (count($not_converted) > 0)
{
  echo "\nTables not converted: there is no table prefix and"
    ." \$conf['db_dedicated_to_piwigo'] is false, they may belong to another"
    ." application. If they belong to Piwigo plugins, convert them with:\n";

  foreach ($not_converted as $name)
  {
    echo 'ALTER TABLE `'.$name.'` ENGINE=InnoDB, ROW_FORMAT=DYNAMIC, CONVERT TO CHARACTER SET utf8mb4 COLLATE '.$collation.";\n";
  }
}
?>
