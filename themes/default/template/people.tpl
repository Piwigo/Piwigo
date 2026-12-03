{combine_css path="themes/default/css/people.css"}
{if isset($MENUBAR)}{$MENUBAR}{/if}
<div id="content" class="content{if isset($MENUBAR)} contentWithMenu{/if}">

<div class="titrePage">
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
