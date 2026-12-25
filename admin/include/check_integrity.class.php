<?php
// +-----------------------------------------------------------------------+
// | This file is part of Piwigo.                                          |
// |                                                                       |
// | For copyright and license information, please view the COPYING.txt    |
// | file that was distributed with this source code.                      |
// +-----------------------------------------------------------------------+

class check_integrity
{
  var $ignore_list;
  var $retrieve_list;
  var $build_ignore_list;

  function __construct()
  {
    $this->ignore_list = array();
    $this->retrieve_list = array();
    $this->build_ignore_list = array();
  }

  /**
   * Build the list of anomalies, without the ignored ones
   *
   * @param void
   * @return void
   */
  function check()
  {
    global $conf;

    $this->ignore_list = array();
    $this->retrieve_list = array();
    $this->build_ignore_list = array();

    // anomalies are ignored until next Piwigo version
    $conf_c13y_ignore = safe_unserialize($conf['c13y_ignore']);
    if (
          is_array($conf_c13y_ignore) and
          isset($conf_c13y_ignore['version']) and
          (PHPWG_VERSION == $conf_c13y_ignore['version']) and
          is_array($conf_c13y_ignore['list'])
        )
    {
      $this->ignore_list = $conf_c13y_ignore['list'];
    }

    trigger_notify('list_check_integrity', $this);
  }

  /**
   * Returns the anomalies found by function check
   *
   * @return array
   */
  function get_anomalies()
  {
    return $this->retrieve_list;
  }

  /**
   * Returns the number of anomalies found by function check but ignored
   *
   * @return int
   */
  function count_ignored()
  {
    return count($this->build_ignore_list);
  }

  /**
   * Ignore an anomaly, until next Piwigo version
   *
   * @param string $id
   * @return bool false if there is no such anomaly
   */
  function ignore_anomaly($id)
  {
    foreach ($this->retrieve_list as $anomaly)
    {
      if ($id === $anomaly['id'])
      {
        // The id depends on the language of the administrator, so we only add to the
        // list: an id not found for the current user may be used by another one.
        $this->ignore_list[] = $id;
        $this->update_conf($this->ignore_list);
        return true;
      }
    }

    return false;
  }

  /**
   * Run the automatic correction of an anomaly
   *
   * @param string $id
   * @return bool
   */
  function correct_anomaly($id)
  {
    foreach ($this->retrieve_list as $anomaly)
    {
      if ($id === $anomaly['id'] and !empty($anomaly['correction_fct']) and $anomaly['is_callable'])
      {
        $args = $anomaly['correction_fct_args'];
        if (!is_array($args))
        {
          $args = is_null($args) ? array() : array($args);
        }

        return (bool)call_user_func_array($anomaly['correction_fct'], $args);
      }
    }

    return false;
  }

  /**
   * Add anomaly data
   *
   * @param anomaly arguments
   * @return void
   */
  function add_anomaly($anomaly, $correction_fct = null, $correction_fct_args = null, $correction_msg = null)
  {
    $id = md5($anomaly.$correction_fct.serialize($correction_fct_args).$correction_msg);

    if (in_array($id, $this->ignore_list))
    {
      $this->build_ignore_list[] = $id;
    }
    else
    {
      $this->retrieve_list[] =
        array(
          'id' => $id,
          'anomaly' => $anomaly,
          'correction_fct' => $correction_fct,
          'correction_fct_args' => $correction_fct_args,
          'correction_msg' => $correction_msg,
          'is_callable' => is_callable($correction_fct));
    }
  }

  /**
   * Update table config
   *
   * @param ignore list array
   * @return void
   */
  function update_conf($conf_ignore_list = array())
  {
    global $conf;

    $conf_c13y_ignore =  array();
    $conf_c13y_ignore['version'] = PHPWG_VERSION;
    $conf_c13y_ignore['list'] = $conf_ignore_list;

    // $conf must be up to date too, for the next call to function check
    $conf['c13y_ignore'] = serialize($conf_c13y_ignore);
    conf_update_param('c13y_ignore', $conf['c13y_ignore']);
  }

  /**
   * Apply maintenance
   *
   * @param void
   * @return void
   */
  function maintenance()
  {
    $this->update_conf();
  }

  /**
   * Returns links more informations
   *
   * @param void
   * @return html links
   */
  function get_htlm_links_more_info()
  {
    $pwg_links = pwg_URL();
    $link_fmt = '<a href="%s" onclick="window.open(this.href, \'\'); return false;">%s</a>';
    return
      sprintf
      (
        l10n('Go to %s or %s for more informations'),
        sprintf($link_fmt, $pwg_links['FORUM'], l10n('the forum')),
        sprintf($link_fmt, $pwg_links['WIKI'], l10n('the wiki'))
      );
  }

}

?>
