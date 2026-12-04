<?php
// +-----------------------------------------------------------------------+
// | This file is part of Piwigo.                                          |
// |                                                                       |
// | For copyright and license information, please view the COPYING.txt    |
// | file that was distributed with this source code.                      |
// +-----------------------------------------------------------------------+
global $page;

$selected_related_people_info = array();

foreach ($page['people'] as $key=>$person)
{
  $other_people = $page['people'];
  unset($other_people[$key]);

  $selected_related_people_info[$key] =
  array(
    'person_name' => $person['name'],
    'index_url' => make_index_url(
      array(
        'people' => array( $person )
      )
    ),
    'remove_url' => make_index_url(
      array(
        'people' => $other_people
      )
    )
  );
}

$template->assign(
  array(
  'SELECT_RELATED_PEOPLE' => $selected_related_people_info,
  )
);

$template->set_filename('selected_people', 'include/selected_people.inc.tpl');
$template->assign_var_from_handle('SELECTED_PEOPLE_TEMPLATE', 'selected_people');
