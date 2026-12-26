{combine_script id='jquery.cluetip' load='async' require='jquery' path='themes/default/js/plugins/jquery.cluetip.js'}

{footer_script require='jquery.cluetip'}
jQuery().ready(function(){ldelim}
	jQuery('.cluetip').cluetip({ldelim}
		width: 300,
		splitTitle: '|'
	});
});
{/footer_script}

{if $isWebmaster == 1}
  
{if !empty($languages)}
<table class="table2 languages">
<thead>
  <tr class="throw">
    <td>{'Language'|@translate}</td>
    <td>{'Version'|@translate}</td>
    <td>{'Date'|@translate}</td>
    <td>{'Author'|@translate}</td>
    <td>{'Actions'|@translate}</td>
  </tr>
</thead>
{* in the title, texts are escaped twice, because clueTip displays them as HTML *}
{foreach from=$languages item=language name=languages_loop}
  <tr class="{if $smarty.foreach.languages_loop.index is odd}row1{else}row2{/if}">
    <td><a href="{$language.EXT_URL}" class="externalLink cluetip" title="{$language.EXT_NAME|escape:'html'|escape:'html'}|{$language.EXT_DESC|escape:'html'|@nl2br|escape:'html'}">{$language.EXT_NAME|escape:'html'}</a></td>
    <td style="text-align:center;"><a href="{$language.EXT_URL}" class="externalLink cluetip" title="{$language.EXT_NAME|escape:'html'|escape:'html'}|{$language.VER_DESC|escape:'html'|@nl2br|escape:'html'}">{$language.VERSION|escape:'html'}</a></td>
    <td>{$language.DATE}</td>
    <td>{$language.AUTHOR|escape:'html'}</td>
    <td style="text-align:center;"><a href="{$language.URL_INSTALL}">{'Install'|@translate}</a>
      / <a href="{$language.URL_DOWNLOAD}">{'Download'|@translate}</a>
    </td>
  </tr>
{/foreach}
</table>
{else}
<p>{'There is no other language available.'|@translate}</p>
{/if}

{/if}
