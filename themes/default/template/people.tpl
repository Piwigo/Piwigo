{combine_css path="themes/default/css/people.css"}
{combine_script id='core.switchbox' load='async' require='jquery' path='themes/default/js/switchbox.js'}
{if isset($MENUBAR)}{$MENUBAR}{/if}
<div id="content" class="content{if isset($MENUBAR)} contentWithMenu{/if}">

<div class="titrePage">
{if !empty($people_orders)}
	<ul class="categoryActions">
		<li>{strip}<a id="sortOrderLink" title="{'Sort order'|@translate}" class="pwg-state-default pwg-button" rel="nofollow">
			<span class="pwg-icon pwg-icon-sort"></span><span class="pwg-button-text">{'Sort order'|@translate}</span>
		</a>
		<div id="sortOrderBox" class="switchBox">
			<div class="switchBoxTitle">{'Sort order'|@translate}</div>
			{foreach from=$people_orders item=people_order name=loop}{if !$smarty.foreach.loop.first}<br>{/if}
			{if $people_order.SELECTED}
			<span>&#x2714; </span>{$people_order.DISPLAY}
			{else}
			<span style="visibility:hidden">&#x2714; </span><a href="{$people_order.URL}" rel="nofollow">{$people_order.DISPLAY}</a>
			{/if}
			{/foreach}
		</div>
		{footer_script}(window.SwitchBox=window.SwitchBox||[]).push("#sortOrderLink", "#sortOrderBox");{/footer_script}
		{/strip}</li>
	</ul>
{/if}
	<h2><a href="{$U_HOME}">{'Home'|@translate}</a>{$LEVEL_SEPARATOR}{'People'|@translate}</h2>
</div>

{include file='infos_errors.tpl'}

{if isset($people)}
<ul class="people-list">
	{foreach from=$people item=person}
	<li>
		<a class="people-list-person" href="{$person.url}">
			{if isset($person.face)}
			<span class="people-list-face" style="background-image:url('{$person.src}');background-size:{$person.face.size}% auto;background-position:{$person.face.x}% {$person.face.y}%;"></span>
			{else}
			<span class="people-list-face people-list-face-empty">{$person.initial|escape:html}</span>
			{/if}
			<span class="people-list-name">{$person.name|escape:html}</span>
			<span class="people-list-counter">{$person.counter|@translate_dec:'%d photo':'%d photos'}</span>
		</a>
	</li>
	{/foreach}
</ul>
{/if}

{if !empty($navbar)}{include file='navigation_bar.tpl'|@get_extent:'navbar'}{/if}

</div> <!-- content -->
