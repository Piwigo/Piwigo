<span id="selected-tags-container">

{foreach $SELECT_RELATED_PEOPLE as $PERSON}
<span class="selected-related-tag {if 1 == count($SELECT_RELATED_PEOPLE)}unique-tag{/if}">
    <a href="{$PERSON.index_url}" title="{'display photos linked to this person'|translate}">
      {$PERSON.person_name|escape:html}
    </a>
    {if count($SELECT_RELATED_PEOPLE) > 1}
    <a class="selected-related-tag-remove" href="{$PERSON.remove_url}" style="border:none;" title="{'remove this person from the list'|translate}">
      <i class="gallery-icon-cancel fas fa-plus"></i>
    </a>
    {/if}
  </span>
{/foreach}

</span>
