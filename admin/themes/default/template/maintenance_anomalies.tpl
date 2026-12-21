<form method="post" action="{$F_ACTION}" id="anomalies">
  <input type="hidden" name="pwg_token" value="{$PWG_TOKEN}">

{if empty($anomalies)}
  <p class="no-anomaly"><span class="icon-ok-circled icon-green"></span> {'No anomaly detected'|translate}</p>
{else}
  <div class="anomalies-header">
    <div class="anomaly-label">{'Anomaly'|translate}</div>
    <div class="anomaly-details">{'Correction'|translate}</div>
  </div>

  {foreach from=$anomalies item=anomaly}
  <div class="line">
    <div class="anomaly-label"><span class="icon-attention icon-yellow"></span><span>{$anomaly.LABEL}</span></div>
    <div class="anomaly-details">{if !empty($anomaly.DETAILS)}{$anomaly.DETAILS|nl2br}{/if}</div>
    <div class="anomaly-actions">
    {if $anomaly.CAN_CORRECT}
      <button type="submit" class="buttonLike" name="c13y_correct" value="{$anomaly.ID}"><i class="icon-wrench"></i> {'Automatic correction'|translate}</button>
    {/if}
      <button type="submit" class="anomaly-ignore" name="c13y_ignore" value="{$anomaly.ID}" title="{'The anomaly will be ignored until next application version'|translate}"><i class="icon-eye-off"></i> {'Ignore'|translate}</button>
    </div>
  </div>
  {/foreach}
{/if}

{if $NB_IGNORED > 0}
  <p class="ignored-anomalies">
    {$NB_IGNORED|translate_dec:'%d ignored anomaly':'%d ignored anomalies'}
    <button type="submit" class="anomaly-ignore" name="c13y_reset" value="1"><i class="icon-eye"></i> {'Stop ignoring'|translate}</button>
  </p>
{/if}
</form>

<style>
#anomalies {
  padding: 0 30px;
  text-align: left;
}

#anomalies button {
  font-family: inherit;
}

.anomalies-header {
  display: flex;
  align-items: center;
  padding: 0 20px 10px 20px;
  color: #9e9e9e;
  font-size: 1.1em;
  font-weight: bold;
}

#anomalies .line {
  height: auto;
  min-height: 40px;
  padding: 10px 20px;
}

.anomaly-label {
  display: flex;
  align-items: center;
  flex: 0 0 35%;
  box-sizing: border-box;
  padding-right: 20px;
}

.line .anomaly-label {
  font-weight: bold;
}

.anomaly-label .icon-attention,
.no-anomaly .icon-ok-circled {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  width: 28px;
  height: 28px;
  margin-right: 10px;
  border-radius: 50%;
}

.anomaly-details {
  flex: 1;
  line-height: 1.6;
}

.anomaly-actions {
  display: flex;
  align-items: center;
  margin-left: 20px;
  white-space: nowrap;
}

.anomaly-ignore {
  margin-left: 10px;
  padding: 8px 10px;
  border: none;
  background: transparent;
  color: inherit;
  font-weight: bold;
  cursor: pointer;
}

.anomaly-ignore:hover {
  color: #ffa646;
}

.no-anomaly,
.ignored-anomalies {
  margin: 20px 0;
}

.no-anomaly {
  font-size: 1.1em;
  font-weight: bold;
}
</style>
