<?php
// +-----------------------------------------------------------------------+
// | This file is part of Piwigo.                                          |
// |                                                                       |
// | For copyright and license information, please view the COPYING.txt    |
// | file that was distributed with this source code.                      |
// +-----------------------------------------------------------------------+

if (!defined('PHPWG_ROOT_PATH'))
{
  die ("Hacking attempt!");
}

include_once(PHPWG_ROOT_PATH.'admin/include/functions.php');
include_once(PHPWG_ROOT_PATH.'admin/include/check_integrity.class.php');
include_once(PHPWG_ROOT_PATH.'admin/include/c13y_internal.class.php');

// +-----------------------------------------------------------------------+
// | Check Access and exit when user status is not ok                      |
// +-----------------------------------------------------------------------+

check_status(ACCESS_ADMINISTRATOR);

$c13y = new check_integrity();
new c13y_internal(); // add internal checks
$c13y->check();

// +-----------------------------------------------------------------------+
// | Actions                                                               |
// +-----------------------------------------------------------------------+

if (isset($_POST['c13y_correct']) or isset($_POST['c13y_ignore']) or isset($_POST['c13y_reset']))
{
  check_pwg_token();
  check_input_parameter('c13y_correct', $_POST, false, '/^[0-9a-f]{32}$/');
  check_input_parameter('c13y_ignore', $_POST, false, '/^[0-9a-f]{32}$/');

  if (isset($_POST['c13y_correct']))
  {
    if ($c13y->correct_anomaly($_POST['c13y_correct']))
    {
      $page['infos'][] = l10n('Correction applied with success');
    }
    else
    {
      $page['errors'][] = l10n('Correction applied with error');
    }
  }
  elseif (isset($_POST['c13y_ignore']))
  {
    if ($c13y->ignore_anomaly($_POST['c13y_ignore']))
    {
      $page['infos'][] = l10n('The anomaly will be ignored until next application version');
    }
  }
  else
  {
    $c13y->maintenance();
  }

  // the list has changed
  $c13y->check();
}

// +-----------------------------------------------------------------------+
// | Template                                                              |
// +-----------------------------------------------------------------------+

$template->set_filenames(array('maintenance' => 'maintenance_anomalies.tpl'));

foreach ($c13y->get_anomalies() as $anomaly)
{
  $details = $anomaly['correction_msg'];
  if (empty($details) and !$anomaly['is_callable'])
  {
    $details = l10n('Impossible automatic correction');
  }

  $template->append(
    'anomalies',
    array(
      'ID' => $anomaly['id'],
      'LABEL' => $anomaly['anomaly'],
      'DETAILS' => $details,
      'CAN_CORRECT' => (!empty($anomaly['correction_fct']) and $anomaly['is_callable']),
      )
    );
}

$template->assign(
  array(
    'F_ACTION' => get_root_url().'admin.php?page=maintenance&amp;tab=anomalies',
    'PWG_TOKEN' => get_pwg_token(),
    'NB_IGNORED' => $c13y->count_ignored(),
    )
  );

$template->assign_var_from_handle('ADMIN_CONTENT', 'maintenance');
