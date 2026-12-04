<h3 class="related-tags-title">{'Related people'|translate}</h3>

{foreach from=$COMBINABLE_PEOPLE item=person}
<span class="related-tags">{strip}
  <a href="{$person.U_ADD}" title="{$person.counter|@translate_dec:'%d photo is also linked to current people':'%d photos are also linked to current people'}" rel="nofollow">
    + {$person.name|escape:html}<div class="tag-counter">{$person.counter}</div></a></span>{/strip}
{/foreach}
