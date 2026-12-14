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

$upgrade_description = 'add primary key history_summary.history_summary_id (needed by Galera)';

// history_summary was the only core table without primary key: its
// natural key (year, month, day, hour) has nullable columns. Galera needs
// a primary key to replicate deletions, and servers with
// innodb_force_primary_key/sql_require_primary_key refuse such tables.

$query = '
SHOW COLUMNS
  FROM `'.PREFIX_TABLE.'history_summary`
  LIKE \'history_summary_id\'
;';

if (0 == pwg_db_num_rows(pwg_query($query)))
{
  $query = '
ALTER TABLE `'.PREFIX_TABLE.'history_summary`
  ADD COLUMN `history_summary_id` int(11) unsigned NOT NULL AUTO_INCREMENT FIRST,
  ADD PRIMARY KEY (`history_summary_id`)
;';
  pwg_query($query);
}

echo "\n".$upgrade_description."\n";

?>
