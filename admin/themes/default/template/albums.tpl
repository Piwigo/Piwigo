{footer_script}
var data = {json_encode($album_data)};
var pwg_token = "{$PWG_TOKEN}";
var str_show_sub = "{'Show sub-albums'|@translate|escape:javascript}";
var str_hide_sub = "{'Hide sub-albums'|@translate|escape:javascript}";
var str_manage_sub_album = "{'Manage sub-albums'|@translate|escape:javascript}";
var str_apply_order_raw = "{'apply automatic sort order'|translate|escape:javascript}";
var str_apply_order = str_apply_order_raw.charAt(0).toUpperCase() + str_apply_order_raw.slice(1);
var str_edit = "{'Edit album'|@translate|escape:javascript}";
var str_are_you_sure = "{'The status of the album \'%s\' and its sub-albums will change to private. Are you sure?'|@translate|escape:javascript}";
var str_yes_change_parent = "{'Yes change parent anyway'|@translate|escape:javascript}";
var str_no_change_parent = "{'No, don\'t move this album here'|@translate|escape:javascript}";
var str_root = "{'Root'|@translate|escape:javascript}";
var openCat = {$open_cat};
var nb_albums = {$nb_albums};
var light_album_manager = {$light_album_manager};

var x_nb_subcats = "{'%d sub-albums'|@translate|escape:javascript}";
var x_nb_images = "{'%d photos'|@translate|escape:javascript}";
var x_nb_sub_photos = "{'%d pictures in sub-albums'|@translate|escape:javascript}";

var str_albums_found = '{"<b>%d</b> albums found"|translate|escape:javascript}';
var str_album_found = '{"<b>1</b> album found"|translate|escape:javascript}';
var str_result_limit = '{"<b>%d+</b> albums found, try to refine the search"|translate|escape:javascript}';
const str_albs_drag_drop = '{"Drag and drop to reorder albums"|translate|escape:javascript}';

var delay_autoOpen = {$delay_before_autoOpen}

const categoriesforSearch = Object.values(data);
{/footer_script}

{combine_script id='jquery.confirm' load='footer' require='jquery' path='themes/default/js/plugins/jquery-confirm.min.js'}
{combine_css path="themes/default/js/plugins/jquery-confirm.min.css"}
{combine_script id='common' load='footer' path='admin/themes/default/js/common.js'}
{combine_css path="themes/default/js/plugins/jqtree.css"}
{combine_script id='jtree' load='footer' path='themes/default/js/plugins/tree.jquery.js'}
{combine_css path="admin/themes/default/fontello/css/animation.css" order=10} {* order 10 is required, see issue 1080 *}

{footer_script}
const delete_album_with_name = '{'Delete album "%s".'|@translate|escape:javascript}';
const delete_album_with_subs = '{'Delete album "%s" and its %d sub-albums.'|@translate|escape:javascript}'
const has_images_associated_outside = '{"delete album and all %d photos, even the %d associated to other albums"|@translate|escape:javascript}';
const has_images_becomming_orphans = '{'delete album and the %d orphan photos'|@translate|escape:javascript}';
const has_images_recursives = '{'delete only album, not photos'|@translate|escape:javascript}';
const str_album_deletion_not_confirmed = '{'The server did not confirm the deletion. Reload the page in a few minutes: if the album is still there, delete it again to finish.'|@translate|escape:javascript}';
const rename_item = '{'Rename "%s"'|@translate|escape:javascript}';

const str_add_album = '{'Add sub-album'|@translate|escape:javascript}';
const str_edit_album = '{'Edit album'|@translate|escape:javascript}';
const str_add_photo = '{'Add Photos'|@translate|escape:javascript}';
const str_visit_gallery = '{'Visit Gallery'|@translate|escape:javascript}';
const str_mosaic_view = '{'Mosaic view'|@translate|escape:javascript}';
const str_sort_order = '{'Automatic sort order'|@translate|escape:javascript}';
const str_delete_album = '{'Delete album'|@translate|escape:javascript}';
const str_root_order = '{'Apply to root albums'|@translate|escape:javascript}';
str_sub_album_order = '{'Apply to direct sub-albums'|@translate|escape:javascript}';
str_album_name_empty = '{'Album name must not be empty'|@translate|escape:javascript}'

const add_album_root_title = '{'Create a new album at root'|@translate|escape:javascript}';
const add_sub_album_of = '{'Create a sub-album of "%s"'|@translate|escape:javascript}';
const tiptip_locked_album = "{'Locked album'|translate|escape:javascript}";
const str_mosaic_posted_on = "{'Posted on'|translate|escape:javascript}";
const str_mosaic_size = "{'%s pixels, %.2f MB'|translate|escape:javascript}";
const str_mosaic_manage_photos = "{'Manage album photos'|translate|escape:javascript}";
{/footer_script}

{combine_script id='jquery.tipTip' load='footer' path='themes/default/js/plugins/jquery.tipTip.minified.js'}

{combine_script id='cat_search' load='footer' path='admin/themes/default/js/cat_search.js'}
{combine_script id='albums' load='footer' path='admin/themes/default/js/albums.js'}
{combine_script id='albums_mosaic' load='footer' require='albums' path='admin/themes/default/js/albums_mosaic.js'}

<div class="cat-move-order-popin">
  <div class="order-popin-container">
    <a class="close-popin icon-cancel" onClick="$('.cat-move-order-popin').fadeOut()"> </a>
    <div class="popin-title"><span class="icon-sort-name-up icon-purple"></span><span class="popin-title-text">{'apply automatic sort order'|translate}</span></div>
    <div class="album-name icon-sitemap"></div>
    <form action="{$F_ACTION}" method="post">
      <input type="hidden" name="id" value="-1">
      <div class="choice-container">
        <label class="font-checkbox">
          <span class="icon-dot-circled"> </span>
          <input type="radio" value="name ASC" name="order" checked>
          {'Album name, A &rarr; Z'|@translate}
        </label>

        <label class="font-checkbox">
          <span class="icon-dot-circled"> </span>
          <input type="radio" value="name DESC" name="order">
          {'Album name, Z &rarr; A'|@translate}
        </label>

        <label class="font-checkbox">
          <span class="icon-dot-circled"> </span>
          <input type="radio" value="natural_order ASC" name="order">
          {'Album name, 1 &rarr; 5 &rarr; 10 &rarr; 100'|@translate}
        </label>
        
        <label class="font-checkbox">
          <span class="icon-dot-circled"> </span>
          <input type="radio" value="natural_order DESC" name="order">
          {'Album name, 100 &rarr; 10 &rarr; 5 &rarr; 1'|@translate}
        </label>
        
        <label class="font-checkbox">
          <span class="icon-dot-circled"> </span>
          <input type="radio" value="date_creation DESC" name="order">
          {'Date created, new &rarr; old'|@translate}
        </label>

        <label class="font-checkbox">
          <span class="icon-dot-circled"> </span>
          <input type="radio" value="date_creation ASC" name="order">
          {'Date created, old &rarr; new'|@translate}
        </label>

        <label class="font-checkbox">
          <span class="icon-dot-circled"> </span>
          <input type="radio" value="date_available DESC" name="order">
          {'Date posted, new &rarr; old'|@translate}
        </label>

        <label class="font-checkbox">
          <span class="icon-dot-circled"> </span>
          <input type="radio" value="date_available ASC" name="order">
          {'Date posted, old &rarr; new'|@translate}
        </label>
      </div>
      <input type="submit" name="simpleAutoOrder" value="{'Apply to direct sub-albums'|@translate}"/>
      <input type="submit" name="recursiveAutoOrder" value="{'Apply to the whole hierarchy'|@translate}"/>
    </form>
  </div>
</div>

<div class="cat-move-header"> 
  <div class="add-album-button">
    <label class="head-button-2 icon-add-album">
      <p>{'Add Album'|@translate}</p>
    </label>
  </div>
  <div class="order-root-button">
    <label class="order-root head-button-2 icon-sort-name-up">
      <p>{'Automatic sort order'|@translate}</p>
    </label>
  </div>
  {* <div class="cat-move-info icon-help-circled"> {'Drag and drop to reorder albums'|@translate}</div> *}
  <div class="cat-move-info search-album">
    <div class="search-album-cont">
      {* <div class="search-album-label">{'Search albums'|@translate}</div> *}
      <span class="search-album-num-result"></span>
      <div class="search-album-input-container" style="position:relative">
        <span class="icon-search search-icon"></span>
        <span class="icon-cancel search-cancel"></span>
        <input id="cat_search_input" class='search-input' type="text" placeholder="{"Search"|@translate}">
      </div>
      <span class="search-album-help icon-help-circled" title="{'Enter a term to search for album'|@translate}"></span>
    </div>
  </div>
  <div class="UserViewSelector album-view-selector">
    <input type="radio" name="albums_view" class="switchLayout" id="albumsViewList" value="list" checked><label for="albumsViewList"><span class="icon-th-list firstIcon tiptip" title="{'Line View'|translate}"></span></label><input type="radio" name="albums_view" class="switchLayout" id="albumsViewMosaic" value="mosaic"><label for="albumsViewMosaic"><span class="icon-th-large lastIcon tiptip" title="{'Mosaic view'|translate}"></span></label>
  </div>
</div>

<div id="AddAlbum" class="AddAlbumPopIn">
  <div class="AddAlbumPopInContainer">
    <a class="icon-cancel CloseAddAlbum"></a>
    
    <div class="AddIconContainer">
      <span class="AddIcon icon-blue icon-add-album"></span>
    </div>
    <div class="AddIconTitle">
      <span></span>
    </div>

    <div class="AddAlbumInputContainer">
      <label class="user-property-label AddAlbumLabelUsername">{'Album name'|@translate}
        <input class="user-property-input" />
      </label>
    </div>

    <div class="AddAlbumInputContainer">
      <label class="user-property-label AddAlbumLabelUsername">{'Position'|@translate}

      <div class="AddAlbumPositionSelect">
        <div class="AddAlbumRadioInput">
          <input type="radio" id="place-start"
          name="position" value="first" {if "first" == {$POS_PREF}} checked {/if}>
          <label for="place-start">{'Place first'|translate}</label>
        </div>
        <div class="AddAlbumRadioInput">
          <input type="radio" id="place-end"
          name="position" value="last" {if "last" == {$POS_PREF}} checked {/if}>
          <label for="place-end">{'Place last'|translate}</label>
        </div>
      </div>
    </div>
    

    <div class="AddAlbumErrors icon-warning-circled">
    </div>

    <div class="AddAlbumFormValidation">
      <div class="AddAlbumSubmit">
        <span>{'Add'|@translate}</span>
      </div>

      <div class="AddAlbumCancel">
        <span>{'Cancel'|@translate}</span>
      </div>
    </div>
  </div>
</div>

<div id="RenameAlbum" class="RenameAlbumPopIn">
  <div class="RenameAlbumPopInContainer">
    <a class="icon-cancel CloseRenameAlbum"></a>
    
    <div class="AddIconContainer">
      <span class="AddIcon icon-blue icon-pencil"></span>
    </div>
    <div class="RenameAlbumTitle">
      <span></span>
    </div>

    <div class="RenameAlbumInputContainer">
      <label class="user-property-label RenameAlbumLabelUsername">{'Rename album'|@translate}
        <input class="user-property-input" />
      </label>
    </div>

    <div class="RenameAlbumErrors icon-cancel">
    </div>

    <div class="RenameAlbumFormValidation">
      <div class="RenameAlbumSubmit">
        <span>{'Yes, rename'|@translate}</span>
      </div>

      <div class="RenameAlbumCancel">
        <span>{'Cancel'|@translate}</span>
      </div>
    </div>
  </div>
</div>

<div id="DeleteAlbum" class="DeleteAlbumPopIn">
  <div class="DeleteAlbumPopInContainer">
    <div class="DeleteIconTitle">
      <span>{'Supprimer l\'album : tatatatattata'|translate}</span>
    </div>

    <div class="DeleteAlbumInputContainer">
      <ul class="deleteAlbumOptions">
        <li id="IMAGES_ASSOCIATED_OUTSIDE"><label class=""><input type="radio" name="photo_deletion_mode" value="force_delete"><span class="innerText"></span></label></li>
        <li id="IMAGES_BECOMING_ORPHAN"><label class=""><input type="radio" name="photo_deletion_mode" value="delete_orphans"><span class="innerText"></span></label></li>
        <li id="IMAGES_RECURSIVE"><label class=""><input type="radio" name="photo_deletion_mode" value="no_delete" checked="checked">{'delete only album, not photos'|translate}</label></li>
      </ul>
    </div>
    

    <div class="DeleteAlbumErrors icon-red-error icon-cancel">
    </div>

    <div class="DeleteAlbumFormValidation">
      <div class="DeleteAlbumSubmit">
        <span>{'Confirm deletion'|translate}</span>
      </div>

      <div class="DeleteAlbumCancel">
        <span>{'Cancel'|translate}</span>
      </div>
    </div>
  </div>
</div>

<div class='tree'> </div>

<div class="album-mosaic" style="display:none">
  <div class="album-mosaic-path">
    <a class="album-mosaic-back icon-left-open" href="#"></a>
    <div class="album-mosaic-crumbs"></div>
    <div class="album-mosaic-path-menu album-mosaic-actions">
      <a class="album-mosaic-path-toggle album-mosaic-edit icon-cog-alt" href="#"></a>
      <div class="album-mosaic-path-dropdown dropdown"><div class="dropdown-content"></div></div>
    </div>
  </div>

  <div class="album-mosaic-body">
    <div class="album-mosaic-main">
      <div class="album-mosaic-albums"></div>
      <div class="album-mosaic-photos"></div>
      <div class="album-mosaic-loading"><span class="icon-spin6 animate-spin"></span></div>
    </div>

    <div class="album-mosaic-panel">
      <div class="album-mosaic-panel-content">
        <div class="album-mosaic-panel-preview">
          <div class="album-mosaic-panel-image"><img alt=""><span class="album-mosaic-panel-spinner icon-spin6 animate-spin"></span></div>
          <p class="album-mosaic-panel-file"></p>
          <p class="album-mosaic-panel-posted"></p>
          <p class="album-mosaic-panel-size"></p>
        </div>
        <div class="album-mosaic-panel-infos">
          <div class="album-mosaic-panel-info" data-info="title">
            <span class="album-mosaic-panel-label">{'Title'|translate}</span>
            <span class="album-mosaic-panel-value"></span>
          </div>
          <div class="album-mosaic-panel-info" data-info="author">
            <span class="album-mosaic-panel-label">{'Author'|translate}</span>
            <span class="album-mosaic-panel-value"></span>
          </div>
          <div class="album-mosaic-panel-info" data-info="date_creation">
            <span class="album-mosaic-panel-label">{'Creation date'|translate}</span>
            <span class="album-mosaic-panel-value"></span>
          </div>
          <div class="album-mosaic-panel-info" data-info="description">
            <span class="album-mosaic-panel-label">{'Description'|translate}</span>
            <span class="album-mosaic-panel-value"></span>
          </div>
          <div class="album-mosaic-panel-info" data-info="albums">
            <span class="album-mosaic-panel-label">{'Albums'|translate}</span>
            <span class="album-mosaic-panel-value"></span>
          </div>
          <div class="album-mosaic-panel-info" data-info="tags">
            <span class="album-mosaic-panel-label">{'Tags'|translate}</span>
            <span class="album-mosaic-panel-value"></span>
          </div>
        </div>
      </div>
      <div class="album-mosaic-panel-actions">
        <a class="album-mosaic-panel-close" href="#" title="{'Close'|translate}">&raquo;</a>
        <a class="buttonLike album-mosaic-panel-edit" target="_blank"><i class="icon-pencil"></i> {'Edit photo'|translate}</a>
      </div>
    </div>
  </div>
</div>

<div class="album-search-result-container" style="display: none;">
  <div class="search-album-result"></div>
  <div class="search-album-elem limit-album-reached" style="display: none;"></div>

  <div class="search-album-noresult">
    {'No albums found'|translate}
  </div>
</div>

<div class="search-album-elem-template" style="display:none">
  <div class="search-album-elem" style="display:none">
    <span class='search-album-icon'></span>
    <p class='search-album-name'></p>
    <div class="search-album-action-cont">
      <div class="search-album-action">
        <a class="icon-pencil search-album-edit">{'Edit album'|translate}</a>
      </div>
    </div>
  </div>
</div>
<style>

.animateFocus {
  position: relative;
  border-left: 4px solid #ff7700;
}

.animateFocus .icon-grip-vertical-solid {
  color: #ff7700;
}

.animateFocus:before {
  content: '';
  width: 100%;
  height: 100%;
  position:absolute;
  top:50%;
  left:50%;
  transform: translate(-50%,-50%);
  animation: ripples .8s ease-out 0.3s  ;
  opacity: 0;
  border-radius: 5px;
}

.jqtree_element {
  transition: 1s;
}

@keyframes ripples {
  0% {
      border: 0px solid #ff7700;
      opacity: 0.7;
  }
  100% {
      border: 20px solid #ff7700;
      opacity: 0;
  }
}

.add-album-button label::before {
  margin-right: 7px;
}

#AddAlbum, #DeleteAlbum, #RenameAlbum {
  display: none;
}

.AddAlbumPopIn, .DeleteAlbumPopIn, .RenameAlbumPopIn{
  position: fixed;
  z-index: 100;
  left: 0;
  top: 0;
  width: 100%; 
  height: 100%;
  overflow: auto; 
  background-color: rgba(0,0,0,0.7);
}

.AddAlbumPopInContainer, .DeleteAlbumPopInContainer, .RenameAlbumPopInContainer{
  display:flex;
  position:absolute;
  left:50%;
  top: 50%;
  transform:translate(-50%, -48%);
  text-align:left;
  padding:20px;
  flex-direction:column;
  border-radius:15px;
  align-items:center;
  width: 270px;
}
.DeleteAlbumPopInContainer {
  width: 40%;
  border-radius: 4px;
  border-top: solid 7px #e74c3c;
}
.RenameAlbumPopInContainer {
  width: auto;
  min-width: 270px;
  max-width: 700px;
}

.AddIconContainer, .DeleteIconContainer, .AddIconContainer {
  margin-top: 10px;
}

.AddIcon {
  border-radius:50%;
  padding:10px;
  font-size: 2em;
}

.AddIconTitle, .RenameAlbumTitle {
  font-size:1.4em;
  font-weight:bold;
  margin-bottom:20px;
  margin-top:15px;
  text-align: center;
}
.DeleteIconTitle {
  font-size:1.7em;
  font-weight:bold;
  margin-bottom:10px;
  margin-top:15px;
  text-align: center;
}

.AddAlbumSubmit,
.DeleteAlbumSubmit,
.RenameAlbumSubmit {
  cursor:pointer;
  font-weight:bold;
  padding: 10px;
  margin: 20px;
  font-size:1em;
  margin-bottom:0;
}

.DeleteAlbumSubmit {
  border-radius: 4px;
  transition: .1s;
}

.AddAlbumCancel, .RenameAlbumCancel {
  font-weight: bold;
  cursor: pointer;
  font-size:1em;
}

.CloseAddAlbum, .CloseRenameAlbum {
  position:absolute;
  right:-40px;
  top:-40px;
  font-size:30px;
}

.AddAlbumPositionSelect {
  display: flex;
  flex-direction: column;
}
.AddAlbumInputContainer {
  width: 100%;
  margin: 15px 0;
}
.DeleteAlbumInputContainer {
  width: 70%;
  margin: 15px auto;
}
input[name="position"] {
  margin-right: 5px;
}

.AddAlbumRadioInput {
  display: flex;
  flex-direction: row;
  align-items: center;
  margin-top: 10px;
}
.AddAlbumRadioInput label {
  font-size: 12px;
  font-weight: 600;
}
.deleteAlbumOptions label {
  font-size: 13px;
  font-weight: 700;
  display: flex;
  flex-direction: row;
  align-items: center;
}
.AddAlbumFormValidation,
.DeleteAlbumFormValidation,
.RenameAlbumFormValidation {
  display: flex;
  flex-direction: row;
  align-items: baseline;
}
.AddAlbumCancel,
.DeleteAlbumCancel,
.RenameAlbumCancel {
  cursor: pointer;
  font-weight: bold;
  padding: 10px 20px;
  margin: 20px;
  margin-bottom: 20px;
  margin-left: 10px;
  font-size: 1em;
  margin-bottom: 0;
}
.DeleteAlbumCancel {
  background-color: #ecf0f1;
  color: #000;
  border-radius: 4px;
  transition: .1s;
}
.DeleteAlbumCancel:hover {
  background: #bdc3c7;
}
.AddAlbumSubmit,
.DeleteAlbumSubmit,
.RenameAlbumSubmit {
  margin-right: 10px;
  padding: 10px 20px;
}
.DeleteAlbumSubmit:hover {
  background: #c0392b;
}

.deleteAlbumOptions {
  list-style-type: none;
}
.deleteAlbumOptions input{
  margin-right: 5px;
}

.album-add-button-label, .order-root-button-label {
  padding: 10px;
  border-radius: 5px;
  font-weight: bold;
  display: flex;
  align-items: baseline;
  cursor: pointer;
  font-size: 13px;
  height: 18px;
}
.album-add-button-label p,
.order-root-button-label p {
  white-space: nowrap;
  margin: 0 !important;
}

.badge-container {
  position: absolute;
  right: 275px;
}

.badge-container i {
  padding: 2px 6px 2px 4px!important;
  border-radius: 10px !important;
  font-size: 0.85em !important;
  margin: 0 2px !important;
  font-weight: 700;
  font-style: normal;
}

.notClickable {
  pointer-events: none;
  opacity: 0.5;
}

.notClickable:hover {
  cursor: not-allowed;
}

.move-cat-container, .move-cat-container .badge-container i {
  transition: 0.2s;
}

.jqtree-moving .move-cat-container {
  background-color: #ffd7ad;
}

.jqtree-moving .move-cat-container .badge-container i,
.jqtree-moving .move-cat-container .node-icon {
  color: #ffd7ad;
  background-color: #f98100;
}

.dragging .move-cat-container {
  pointer-events: none;
}

.dragging .move-cat-container .move-cat-toogler,
.dragging .move-cat-container .move-cat-action-cont a,
.dragging .move-cat-container .move-cat-title-container{
  pointer-events: all;
}


.last-update {
    display: none;
}

.badge-container:hover .badge-dropdown {
  display: flex;
}

.badge-dropdown {
  position: absolute;
  display: none;
  flex-direction: column;
  right: 50%;
  top: 30px;
  width: max-content;
  border-radius: 10px;
  z-index: 10;
  transform: translateX(48%);
  box-shadow: 0px 3px 3px 1px rgba(0,0,0,0.2);
  padding: 10px 20px;
}

.badge-dropdown:after {
  content: " ";
  position: absolute;
  top: -10px;
  left: 50%;
  transform: rotate(0);
  border-width: 5px;
  border-style: solid;
}

.badge-dropdown span {
  background: transparent;
  font-size: 14px;
  font-weight: 600;
  margin: 5px 0;
}
.badge-dropdown span::before {
  margin: 0 8px 0 0;
  width: 20px;
}

@media (max-width: 1415px) { 
  .badge-container  .last-update {
    display: none;
  }

  .badge-container .nb-sub-photos {
    display: none;
  }
}

@media (max-width: 1300px) { 
  .badge-container {
    display: none;
  }
}

@media (max-width: 1230px) { 
  .badge-container {
    display: none;
  }

  ul.jqtree-tree ul.jqtree_common {
    margin-left: 20px !important;
  }

  .move-cat-title-container {
    max-width: 60%;
  }
}

@media (max-width: 1100px) { 
  .move-cat-title-container {
    max-width: 50%;
  }
}

@media (max-width: 850px) { 
  .move-cat-title-container {
    max-width: 40%;
  }
}

.move-cat-container .node-icon.node-thumb {
  width: 23px;
  height: 23px;
  margin-right: 10px;
  overflow: hidden;
}

.move-cat-container .node-icon.node-thumb::before {
  visibility: hidden;
}

.album-view-selector {
  display: flex;
  margin-left: 15px;
  border-radius: 7px;
}

.album-view-selector label {
  display: flex;
  cursor: pointer;
}

.album-view-selector label span {
  display: block;
}

.album-view-selector label span.firstIcon {
  border-radius: 7px 0 0 7px;
}

.album-view-selector label span.lastIcon {
  border-radius: 0 7px 7px 0;
}

.album-mosaic {
  margin: 20px;
  text-align: left;
}

.album-mosaic-path {
  display: flex;
  align-items: center;
  gap: 5px;
  height: 24px;
  margin-bottom: 32px;
  font-size: 15px;
  font-weight: 700;
}

.album-mosaic-path a,
.album-mosaic-path a:hover {
  color: inherit;
  text-decoration: none;
  cursor: pointer;
}

.album-mosaic-back,
.album-mosaic-path-toggle,
.album-mosaic-edit {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 24px;
  height: 24px;
  border-radius: 4px;
}

.album-mosaic-back {
  margin-right: 8px;
  font-size: 16px;
}

.album-mosaic-path-toggle {
  font-size: 12px;
}

.album-mosaic-edit {
  font-size: 16px;
}

.album-mosaic-path-toggle:hover,
.album-mosaic-edit:hover {
  background: rgba(128, 128, 128, 0.15);
}

.album-mosaic-crumbs {
  display: flex;
  align-items: center;
  gap: 5px;
  min-width: 0;
}

.album-mosaic-crumb {
  max-width: 200px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.album-mosaic-path-menu {
  position: relative;
}

.album-mosaic-path-dropdown {
  display: none;
  position: absolute;
  top: calc(100% + 8px);
  left: -12px;
}

.album-mosaic-path-menu.open .album-mosaic-path-dropdown {
  display: block;
}

.album-mosaic-path-dropdown.dropdown::after {
  left: 24px;
}

.album-mosaic-path-dropdown .dropdown-option,
.album-mosaic-path-dropdown .dropdown-option:hover {
  max-width: 300px;
  padding: 6px 18px 6px 12px;
  overflow: hidden;
  color: white;
  font-size: 15px;
  text-overflow: ellipsis;
}

.album-mosaic-path-dropdown .dropdown-option.current,
.album-mosaic-path-dropdown .dropdown-option.current:hover {
  background: none;
  opacity: 0.6;
  cursor: default;
}

.album-mosaic-card-menu {
  position: absolute;
  top: 38px;
  right: 18px;
  max-width: 280px;
  transform: translateX(50%);
}

.album-mosaic-menu-separator {
  margin: 5px 0;
  border-top: solid 1px #ffffff3d;
}

.album-mosaic-card-menu.align-right {
  right: 0;
  transform: none;
}

.album-mosaic-card-menu.align-right.dropdown::after {
  right: 13px;
  left: auto;
  transform: none;
}

.album-mosaic-body {
  display: flex;
  align-items: flex-start;
  gap: 25px;
}

.album-mosaic-main {
  flex: 1;
  min-width: 0;
}

.album-mosaic.with-panel .album-mosaic-main {
  flex: none;
}

.album-mosaic-albums {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.album-mosaic-albums:not(:empty) {
  margin-bottom: 20px;
}

.album-mosaic-card {
  position: relative;
  width: 162px;
  height: 159px;
  border-radius: 10px;
}

.album-mosaic-card:hover,
.album-mosaic-card.menu-open {
  background: rgba(128, 128, 128, 0.1);
}

.album-mosaic-card-link,
.album-mosaic-card-link:hover {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 7px;
  box-sizing: border-box;
  height: 100%;
  padding: 12px 7px 0;
  color: inherit;
  text-decoration: none;
}

.album-mosaic-card-toggle,
.album-mosaic-card-toggle:hover {
  display: none;
  position: absolute;
  top: 10px;
  right: 8px;
  align-items: center;
  justify-content: center;
  width: 20px;
  height: 24px;
  border-radius: 4px;
  color: inherit;
  font-size: 16px;
  text-decoration: none;
}

.album-mosaic-card-toggle:hover {
  background: rgba(128, 128, 128, 0.2);
}

.album-mosaic-card:hover .album-mosaic-card-toggle,
.album-mosaic-card.menu-open .album-mosaic-card-toggle {
  display: flex;
}

@media (hover: none) {
  .album-mosaic-card-toggle {
    display: flex;
  }
}

.album-mosaic-thumb {
  position: relative;
  display: flex;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  box-sizing: border-box;
  width: 81px;
  height: 81px;
  overflow: hidden;
  border-radius: 50%;
  font-size: 28px;
}

.album-mosaic-thumb.has-image {
  border: 2px solid currentColor;
}

.album-mosaic-thumb img {
  position: absolute;
  top: 0;
  left: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.album-mosaic-name {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 4px;
  max-width: 147px;
  font-size: 15px;
  font-weight: 700;
  line-height: 20px;
}

.album-mosaic-name i {
  font-size: 12px;
}

.album-mosaic-name i::before {
  width: auto;
  margin: 0;
}

.album-mosaic-name span {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.album-mosaic-badges {
  display: flex;
  gap: 4px;
}

.album-mosaic-badges i {
  display: flex;
  align-items: center;
  gap: 3px;
  height: 17px;
  padding: 0 8px;
  border-radius: 23px;
  font-size: 9px;
  font-weight: 700;
  font-style: normal;
}

.album-mosaic-badges i::before {
  width: auto;
  margin: 0;
  font-size: 11px;
}

.album-mosaic-photos {
  display: flex;
  flex-wrap: wrap;
  gap: 7px;
}

.album-mosaic-photo {
  display: block;
  width: 93px;
  height: 93px;
  scroll-margin: 20px;
  overflow: hidden;
  border-radius: 7px;
  background: rgba(128, 128, 128, 0.2);
}

.album-mosaic-photo img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.album-mosaic-photo.selected {
  outline: 4px solid #ffa646;
  outline-offset: 2px;
}

.album-mosaic-loading {
  padding: 20px;
  font-size: 20px;
  text-align: center;
}

.album-mosaic-panel {
  display: none;
  position: sticky;
  top: 20px;
  flex: 1 1 0;
  flex-direction: column;
  min-width: 0;
}

.album-mosaic.with-panel .album-mosaic-panel {
  display: flex;
}

.album-mosaic-panel.loading .album-mosaic-panel-content,
.album-mosaic-panel.loading .album-mosaic-panel-actions {
  visibility: hidden;
}

/* the image box stays visible while loading, to show the spinner */
.album-mosaic-panel.loading .album-mosaic-panel-image {
  visibility: visible;
}

.album-mosaic-panel-close,
.album-mosaic-panel-close:hover {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 24px;
  height: 24px;
  border-radius: 4px;
  background: rgba(128, 128, 128, 0.15);
  color: inherit;
  font-size: 18px;
  font-weight: 700;
  line-height: 1;
  text-decoration: none;
}

.album-mosaic-panel-content {
  display: flex;
  flex: 1 1 auto;
  flex-wrap: wrap;
  align-content: flex-start;
  gap: 25px;
  min-height: 0;
  padding-right: 10px;
  overflow-y: auto;
}

.album-mosaic-panel-preview {
  flex: 1 1 240px;
  min-width: 0;
  max-width: 313px;
}

.album-mosaic-panel-image {
  display: flex;
  align-items: center;
  justify-content: center;
  aspect-ratio: 1;
  overflow: hidden;
  border-radius: 7px;
  background: #3c3c3c;
}

.album-mosaic-panel-image img {
  max-width: 100%;
  max-height: 100%;
}

.album-mosaic-panel-spinner {
  display: none;
  color: #bbb;
  font-size: 32px;
}

.album-mosaic-panel-image.loading img {
  display: none;
}

.album-mosaic-panel-image.loading .album-mosaic-panel-spinner {
  display: block;
}

.album-mosaic-panel-preview p {
  margin: 0;
  font-size: 12px;
  overflow-wrap: anywhere;
}

.album-mosaic-panel-preview p.album-mosaic-panel-file {
  margin: 8px 0 3px;
  font-size: 15px;
  font-weight: 700;
}

.album-mosaic-panel-infos {
  flex: 1 1 200px;
  min-width: 0;
}

.album-mosaic-panel-info {
  margin-bottom: 14px;
}

.album-mosaic-panel-label {
  display: block;
  margin-bottom: 2px;
  font-size: 13px;
  font-weight: 700;
}

.album-mosaic-panel-value {
  display: block;
  font-size: 12px;
  overflow-wrap: anywhere;
  white-space: pre-line;
}

.album-mosaic-panel-info[data-info="albums"] .album-mosaic-panel-value > * {
  display: block;
  color: inherit;
}

.album-mosaic-panel-info[data-info="tags"] .album-mosaic-panel-value {
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
}

.album-mosaic-tag {
  padding: 3px 7px;
  border-radius: 23px;
  background: #ffa646;
  color: black;
  font-size: 13px;
  line-height: 18px;
  text-shadow: 0 1px 0 rgba(0, 51, 83, 0.3);
}

.album-mosaic-panel-actions {
  display: flex;
  flex: none;
  align-items: center;
  justify-content: space-between;
  margin-top: 20px;
  margin-right: -20px;
  padding-top: 14px;
  padding-right: 20px;
  border-top: 1px solid rgba(128, 128, 128, 0.35);
}

.album-mosaic-panel-actions .album-mosaic-panel-edit {
  padding: 10px 16px;
  font-size: 15px;
}

@media (max-width: 1100px) {
  .album-mosaic-body {
    flex-direction: column-reverse;
  }

  .album-mosaic-panel {
    position: static;
    flex-basis: auto;
    width: 100%;
  }

  .album-mosaic-panel-content {
    overflow-y: visible;
  }
}

</style>