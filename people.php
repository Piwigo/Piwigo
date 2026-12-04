<?php
// +-----------------------------------------------------------------------+
// | This file is part of Piwigo.                                          |
// |                                                                       |
// | For copyright and license information, please view the COPYING.txt    |
// | file that was distributed with this source code.                      |
// +-----------------------------------------------------------------------+

// +-----------------------------------------------------------------------+
// |                           initialization                              |
// +-----------------------------------------------------------------------+

define('PHPWG_ROOT_PATH','./');
include_once(PHPWG_ROOT_PATH.'include/common.inc.php');

check_status(ACCESS_GUEST);

if (!can_see_people())
{
  access_denied();
}

trigger_notify('loc_begin_people');

$title = l10n('People');
$page['body_id'] = 'thePeoplePage';

$template->set_filenames(array('people' => 'people.tpl'));

// +-----------------------------------------------------------------------+
// |                                people                                 |
// +-----------------------------------------------------------------------+

check_input_parameter('start', $_GET, false, PATTERN_ID);
$start = $_GET['start'] ?? 0;

$sort = 'name';
if (isset($_GET['sort']) && 'photos' == $_GET['sort'])
{
  $sort = 'photos';
}

$people_orders = array(
  'name' => array(
    'DISPLAY' => l10n('Name, A &rarr; Z'),
    'URL' => get_root_url().'people.php',
    ),
  'photos' => array(
    'DISPLAY' => l10n('Number of photos, high &rarr; low'),
    'URL' => get_root_url().'people.php?sort=photos',
    ),
  );

foreach ($people_orders as $order_id => $order)
{
  $people_orders[$order_id]['SELECTED'] = $sort == $order_id;
}

$template->assign('people_orders', $people_orders);

$people = get_available_people(array(), '', 'photos' == $sort);
$nb_people = count($people);
$people = array_slice($people, $start, $conf['people_per_page']);

$covers = get_people_covers(array_column($people, 'cover_image_person_id'), true);

foreach ($people as $person)
{
  $cover = $person['cover_image_person_id']
    ? ($covers[ $person['cover_image_person_id'] ] ?? null)
    : null;

  $template->append(
    'people',
    array(
      'name' => $person['name'],
      'url' => make_index_url(array('people' => array($person))),
      'counter' => $person['counter'],
      'src' => $cover['src'] ?? null,
      'face' => $cover ? get_person_face_background($cover) : null,
      'initial' => mb_strtoupper(mb_substr($person['name'], 0, 1)),
      )
    );
}

$template->assign(
  'navbar',
  create_navigation_bar(
    $people_orders[$sort]['URL'],
    $nb_people,
    $start,
    $conf['people_per_page']
    )
  );

// include menubar
$themeconf = $template->get_template_vars('themeconf');
if (!isset($themeconf['hide_menu_on']) OR !in_array('thePeoplePage', $themeconf['hide_menu_on']))
{
  include( PHPWG_ROOT_PATH.'include/menubar.inc.php');
}

include(PHPWG_ROOT_PATH.'include/page_header.php');
trigger_notify('loc_end_people');
flush_page_messages();
$template->pparse('people');
include(PHPWG_ROOT_PATH.'include/page_tail.php');
?>
