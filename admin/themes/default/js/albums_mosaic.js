$(function() {
  const VIEW_KEY = 'pwg_albums_view';
  const PHOTOS_PER_PAGE = 100;
  const PANEL_MARGIN = 20;
  const PANEL_MIN_HEIGHT = 300;
  const PANEL_MAX_WIDTH = 600;
  const PANEL_RATIO = 0.47;
  const ROOT = '0';
  const COLORS = ['icon-red', 'icon-blue', 'icon-yellow', 'icon-purple', 'icon-green'];

  const $tree = $('.tree');
  const $mosaic = $('.album-mosaic');
  const $albums = $mosaic.find('.album-mosaic-albums');
  const $photos = $mosaic.find('.album-mosaic-photos');
  const $loading = $mosaic.find('.album-mosaic-loading');
  const $body = $mosaic.find('.album-mosaic-body');
  const $main = $mosaic.find('.album-mosaic-main');
  const $panel = $mosaic.find('.album-mosaic-panel');
  const $panelImage = $panel.find('.album-mosaic-panel-image');
  const $panelImg = $panelImage.find('img');
  const $crumbs = $mosaic.find('.album-mosaic-crumbs');

  const albums = {};

  let view = 'list';
  let current = ROOT;
  let stale = false;
  let photos = {};
  let photosToken = 0;
  let panelToken = 0;

  // the spinner stays until the new image is displayed (or has failed). If
  // the src changes before the end, the previous load is aborted without event.
  $panelImg.on('load error', function() {
    $panelImage.removeClass('loading');
  });

  albums[ROOT] = {id: ROOT, name: str_root, parent: null, children: []};
  indexAlbums(data, ROOT);

  function indexAlbums(list, parentId) {
    list.forEach(function(album) {
      const id = String(album.id);

      albums[id] = {
        id: id,
        name: album.name,
        parent: parentId,
        children: [],
        isPrivate: 'private' == album.status,
        isLocked: 'false' == album.visible,
        hasNotAccess: !!album.has_not_access,
        nbImages: Number(album.nb_images) || 0,
        nbSubPhotos: Number(album.nb_sub_photos) || 0,
        nbSubcats: Number(album.nb_subcats) || 0,
      };
      albums[parentId].children.push(id);

      if (album.children) {
        indexAlbums(album.children, id);
      }
    });
  }

  function albumHash(id) {
    return ROOT == id ? '#' : '#album-' + id;
  }

  function albumFromHash() {
    const match = /^#album-(\d+)$/.exec(location.hash);
    return match && albums[match[1]] ? match[1] : ROOT;
  }

  function isSearching() {
    return '' != $('#cat_search_input').val();
  }

  function refreshVisibility() {
    $mosaic.toggle('mosaic' == view && !isSearching());

    if ('mosaic' == view) {
      $tree.stop(true, true).hide();
    } else if (!isSearching()) {
      $tree.show();
    }
  }

  function setView(newView) {
    view = newView;

    try {
      localStorage.setItem(VIEW_KEY, view);
    } catch (e) {}

    if ('mosaic' == view && stale) {
      location.reload();
      return;
    }

    refreshVisibility();

    if ('mosaic' == view) {
      current = albumFromHash();
      render();
    } else if (ROOT != current && !isSearching()) {
      // back to the list view on the album displayed in mosaic view
      loadTreePath(current);
      focusAlbumInTree(current);
    }
  }

  function render() {
    const album = albums[current];

    renderPath(album);
    renderAlbums();

    closePanel();
    $photos.empty();
    photosToken++;
    photos = {page: 0, loaded: 0, busy: false, done: ROOT == current || !album.nbImages};
    $loading.toggle(!photos.done);
    loadMorePhotos();
  }

  function renderAlbums() {
    $albums.empty();
    albums[current].children.forEach(function(id) {
      $albums.append(buildCard(albums[id]));
    });
    applyThumbs();
    albums[current].children.forEach(queueRepresentative);
  }

  function applyThumbs() {
    $albums.find('.album-mosaic-card').each(function() {
      const $thumb = $(this).find('.album-mosaic-thumb');
      const url = representative_urls[$(this).attr('data-id')];

      if (url && !$thumb.hasClass('has-image')) {
        $thumb.addClass('has-image').append($('<img alt="" loading="lazy">').attr('src', url));
      }
    });
  }

  function addAlbum(id, params) {
    const parentId = albums[params.get('parent')] ? params.get('parent') : ROOT;
    const parent = albums[parentId];

    albums[id] = {
      id: id,
      name: params.get('name'),
      parent: parentId,
      children: [],
      isPrivate: !!parent.isPrivate,
      isLocked: !!parent.isLocked,
      hasNotAccess: false,
      nbImages: 0,
      nbSubPhotos: 0,
      nbSubcats: 0,
    };

    if ('first' == params.get('position')) {
      parent.children.unshift(id);
    } else {
      parent.children.push(id);
    }
    parent.nbSubcats = parent.children.length;
  }

  function removeAlbum(id) {
    const album = albums[id];
    if (!album) {
      return;
    }

    const parent = albums[album.parent];
    const nbPhotos = album.nbImages + album.nbSubPhotos;

    parent.children = parent.children.filter(function(childId) {
      return childId != id;
    });
    parent.nbSubcats = parent.children.length;

    for (let albumId = album.parent; ROOT != albumId; albumId = albums[albumId].parent) {
      albums[albumId].nbSubPhotos = Math.max(0, albums[albumId].nbSubPhotos - nbPhotos);
    }

    forgetAlbum(id);
  }

  function forgetAlbum(id) {
    albums[id].children.forEach(forgetAlbum);
    delete albums[id];
  }

  function renderPath(album) {
    const atRoot = ROOT == album.id;
    const path = [];
    for (let id = album.id; null !== id; id = albums[id].parent) {
      path.push(id);
    }

    $mosaic.find('.album-mosaic-back')
      .toggleClass('notClickable', atRoot)
      .attr('href', atRoot ? '#' : albumHash(album.parent));
    const $actions = $mosaic.find('.album-mosaic-actions').toggle(!atRoot).find('.dropdown-content').empty();
    appendOptions($actions, [
      album.nbImages ? manageOption(album) : null,
      editOption(album),
      visitOption(album),
    ]);
    $actions.find('a').attr('target', '_blank');

    $crumbs.empty();
    if (!atRoot) {
      $crumbs.append(buildPathMenu(path), '<span class="album-mosaic-separator">/</span>');
    }
    $('<span class="album-mosaic-crumb">').attr('title', album.name).text(album.name).appendTo($crumbs);
  }

  function buildPathMenu(ids) {
    const $content = $('<div class="dropdown-content">');

    ids.forEach(function(id) {
      const isCurrent = current == id;
      let icon = 'icon-folder-open';
      if (isCurrent) {
        icon = 'icon-ok-circled';
      } else if (ROOT == id) {
        icon = 'icon-home';
      }

      $(isCurrent ? '<span>' : '<a>')
        .addClass('dropdown-option ' + icon)
        .toggleClass('current', isCurrent)
        .attr({href: isCurrent ? null : albumHash(id), title: albums[id].name})
        .text(' ' + albums[id].name)
        .appendTo($content);
    });

    return $('<div class="album-mosaic-path-menu">').append(
      '<a class="album-mosaic-path-toggle icon-ellipsis" href="#"></a>',
      $('<div class="album-mosaic-path-dropdown dropdown">').append($content)
    );
  }

  function buildCard(album) {
    const $thumb = $('<span class="album-mosaic-thumb">')
      .addClass(COLORS[Number(album.id) % COLORS.length])
      .append($('<i>').addClass(album.children.length ? 'icon-sitemap' : 'icon-folder-open'));

    const $name = $('<span class="album-mosaic-name">');
    if (album.isPrivate) {
      $name.append('<i class="icon-lock"></i>');
    }
    if (album.isLocked) {
      $name.append($('<i class="icon-cone">').attr('title', tiptip_locked_album));
    }
    $name.append($('<span>').text(album.name));

    const $badges = $('<span class="album-mosaic-badges">');
    addBadge($badges, 'icon-green icon-imagefolder-01', album.nbSubPhotos, x_nb_sub_photos);
    addBadge($badges, 'icon-blue icon-sitemap', album.nbSubcats, x_nb_subcats);
    addBadge($badges, 'icon-purple icon-picture', album.nbImages, x_nb_images);

    const $link = $('<a class="album-mosaic-card-link">')
      .attr({href: albumHash(album.id), title: album.name})
      .append($thumb, $name, $badges);

    return $('<div class="album-mosaic-card">')
      .attr('data-id', album.id)
      .append($link, '<a class="album-mosaic-card-toggle icon-ellipsis-vert" href="#"></a>');
  }

  function buildCardMenu(album) {
    const $content = $('<div class="dropdown-content">');

    $('<div class="people-dropdown-header">')
      .append($('<b>').text(album.name), $('<i>').text(x_nb_images.replace('%d', album.nbImages)))
      .appendTo($content);

    appendOptions($content, [
      {icon: 'icon-add-album', label: str_add_album, action: 'add'},
      editOption(album),
      {icon: 'icon-plus-circled', label: str_add_photo, href: 'admin.php?page=photos_add&album=' + album.id},
      manageOption(album),
      visitOption(album),
      {icon: 'icon-trash', label: str_delete_album, action: 'delete'},
    ]);

    return $('<div class="album-mosaic-card-menu dropdown">').append($content);
  }

  function editOption(album) {
    return {icon: 'icon-pencil', label: str_edit_album, href: 'admin.php?page=album-' + album.id};
  }

  function manageOption(album) {
    return {icon: 'icon-th', label: str_mosaic_manage_photos, href: 'admin.php?page=batch_manager&filter=album-' + album.id};
  }

  function visitOption(album) {
    return {icon: 'icon-eye', label: str_visit_gallery, href: 'index.php?/category/' + album.id, disabled: album.hasNotAccess};
  }

  function appendOptions($content, items) {
    items.forEach(function(item) {
      if (!item) {
        return;
      }

      $('<a class="dropdown-option">')
        .addClass(item.icon)
        .attr({href: item.href || '#', 'data-action': item.action || null})
        .toggleClass('notClickable', !!item.disabled)
        .text(' ' + item.label)
        .appendTo($content);
    });
  }

  function closeMenus() {
    $mosaic.find('.album-mosaic-path-menu').removeClass('open');
    $albums.find('.album-mosaic-card-menu').remove();
    $albums.find('.menu-open').removeClass('menu-open');
  }

  function addBadge($badges, classes, counter, label) {
    if (counter) {
      $('<i>').addClass(classes).attr('title', label.replace('%d', counter)).text(counter).appendTo($badges);
    }
  }

  function loadMorePhotos() {
    if ('mosaic' != view || photos.busy || photos.done) {
      return;
    }
    if ($loading[0].getBoundingClientRect().top > window.innerHeight + 300) {
      return;
    }

    const token = photosToken;
    const state = photos;
    state.busy = true;

    $.ajax({
      url: 'ws.php?format=json&method=pwg.categories.getAdminImages',
      type: 'GET',
      dataType: 'json',
      data: {cat_id: current, per_page: PHOTOS_PER_PAGE, page: state.page},
      success: function(response) {
        if (token != photosToken) {
          return;
        }

        const images = 'ok' == response.stat ? response.result.images : [];
        images.forEach(function(image) {
          $photos.append(buildPhoto(image));
        });

        state.page++;
        state.loaded += images.length;
        state.done = !images.length || state.loaded >= response.result.paging.total_count;
      },
      error: function() {
        if (token == photosToken) {
          state.done = true;
        }
      },
      complete: function() {
        if (token != photosToken) {
          return;
        }

        state.busy = false;
        $loading.toggle(!state.done);
        loadMorePhotos();
      },
    });
  }

  function derivativeUrl(image, types) {
    for (const type of types) {
      if (image.derivatives && image.derivatives[type] && image.derivatives[type].url) {
        return image.derivatives[type].url;
      }
    }
    return '';
  }

  function buildPhoto(image) {
    return $('<a class="album-mosaic-photo">')
      .attr({href: 'admin.php?page=photo-' + image.id, 'data-id': image.id, title: image.name || image.file})
      .append($('<img alt="" loading="lazy">').attr('src', derivativeUrl(image, ['square', 'thumb'])));
  }

  function openPhoto(id) {
    const token = ++panelToken;
    const $photo = $photos.find('.album-mosaic-photo[data-id="' + id + '"]');

    keepInPlace($photo, function() {
      $photos.find('.selected').removeClass('selected');
      $photo.addClass('selected');
      $mosaic.addClass('with-panel');
      $panel.addClass('loading');
      $panelImage.addClass('loading');
      resizePanel();
    });

    $.ajax({
      url: 'ws.php?format=json&method=pwg.images.getAdminInfo',
      type: 'GET',
      dataType: 'json',
      data: {image_id: id},
      success: function(response) {
        if (token != panelToken) {
          return;
        }
        if ('ok' != response.stat) {
          closePanel();
          return;
        }

        fillPanel(response.result);
        $panel.removeClass('loading');
      },
      error: function() {
        if (token == panelToken) {
          closePanel();
        }
      },
    });
  }

  function closePanel() {
    panelToken++;
    $mosaic.removeClass('with-panel');
    $main.css('width', '');
    $photos.find('.selected').removeClass('selected');
  }

  function keepInPlace($photo, change) {
    const before = $photo.length ? $photo[0].getBoundingClientRect().top : null;

    change();

    if (null !== before) {
      window.scrollBy(0, $photo[0].getBoundingClientRect().top - before);
    }
  }

  function resizePanel() {
    if (!$mosaic.hasClass('with-panel')) {
      return;
    }
    if ('sticky' != $panel.css('position')) {
      $panel.css('height', '');
      $main.css('width', '');
      return;
    }

    const bodyWidth = $body.width();
    const bodyGap = parseFloat(getComputedStyle($body[0]).columnGap);
    const photoGap = parseFloat(getComputedStyle($photos[0]).columnGap);
    const photoWidth = $photos.children().first().outerWidth() + photoGap;
    const panelWidth = Math.min(PANEL_MAX_WIDTH, bodyWidth * PANEL_RATIO);
    const columns = Math.max(1, Math.floor((bodyWidth - bodyGap - panelWidth + photoGap) / photoWidth));

    $main.css('width', columns * photoWidth - photoGap);

    const top = $body[0].getBoundingClientRect().top;
    const atRest = window.innerHeight - (top + window.pageYOffset) - PANEL_MARGIN;
    const available = window.innerHeight - Math.max(PANEL_MARGIN, top) - PANEL_MARGIN;
    const height = Math.max(atRest, Math.min(available, $main[0].offsetHeight));

    $panel.css('height', Math.max(PANEL_MIN_HEIGHT, height));
  }

  function fillPanel(photo) {
    const posted = formatDate(photo.date_available);
    let size = '';
    if (photo.width && photo.height) {
      size = str_mosaic_size
        .replace('%s', photo.width + '×' + photo.height)
        .replace('%.2f', (photo.filesize / 1024).toFixed(2));
    }

    $panel.find('.album-mosaic-panel-content').scrollTop(0);
    showPanelImage(derivativeUrl(photo, ['medium', 'small', 'xsmall', '2small', 'thumb', 'square']));
    $panel.find('.album-mosaic-panel-file').text(photo.file);
    $panel.find('.album-mosaic-panel-posted').text(posted ? str_mosaic_posted_on + ' ' + posted : '');
    $panel.find('.album-mosaic-panel-size').text(size);
    $panel.find('.album-mosaic-panel-edit').attr('href', 'admin.php?page=photo-' + photo.id);

    setInfo('title', photo.name);
    setInfo('author', photo.author);
    setInfo('date_creation', formatDate(photo.date_creation));
    setInfo('description', htmlToText(photo.comment));

    const $albumLinks = (photo.categories || []).map(function(category) {
      const $link = albums[category.id] ? $('<a>').attr('href', albumHash(category.id)) : $('<span>');
      return $link.text(category.name);
    });
    setInfo('albums', $albumLinks);

    const $tags = (photo.tags || []).map(function(tag) {
      return $('<span class="album-mosaic-tag">').text(tag.name);
    });
    setInfo('tags', $tags);
  }

  function showPanelImage(url) {
    $panelImg.attr('src', url);

    // same src as before (load event not fired again) or no image at all
    if ('' == url || ($panelImg[0].complete && $panelImg[0].naturalWidth > 0)) {
      $panelImage.removeClass('loading');
    }
  }

  function setInfo(name, value) {
    const $info = $panel.find('.album-mosaic-panel-info[data-info="' + name + '"]');
    const $value = $info.find('.album-mosaic-panel-value').empty();

    if (Array.isArray(value)) {
      value.forEach(function($item) {
        $value.append($item);
      });
    } else {
      $value.text(value || '');
    }
    $info.toggle('' != $value.text());
  }

  function formatDate(date) {
    const parsed = new Date(String(date || '').replace(' ', 'T'));
    const options = {weekday: 'long', day: 'numeric', month: 'long', year: 'numeric'};

    if (isNaN(parsed)) {
      return '';
    }

    try {
      return parsed.toLocaleDateString(document.documentElement.lang || undefined, options);
    } catch (e) {
      return parsed.toLocaleDateString(undefined, options);
    }
  }

  function htmlToText(html) {
    return new DOMParser().parseFromString(html || '', 'text/html').body.textContent.trim();
  }

  function loadTreePath(id) {
    const path = [];
    for (let albumId = id; ROOT != albumId; albumId = albums[albumId].parent) {
      path.unshift(albumId);
    }

    path.forEach(function(albumId) {
      const node = $tree.tree('getNodeById', albumId);
      if (node && node.load_on_demand && node.haveChildren) {
        loadOnDemand(node);
      }
    });
  }

  // "mosaic view" icon of an album in the list view
  $tree.on('click', '.move-cat-mosaic', function(e) {
    e.preventDefault();

    // the tree gets hidden, the tooltip would not get its mouseleave
    $(this).trigger('mouseleave');

    history.pushState(null, '', albumHash(String($(this).attr('data-id'))));
    $('#albumsViewMosaic').prop('checked', true);
    setView('mosaic');
    window.scrollTo(0, 0);
  });

  $('input[name=albums_view]').on('change', function() {
    setView($(this).val());
  });

  $('#cat_search_input').on('input', function() {
    if ('mosaic' == view) {
      refreshVisibility();
    }
  });

  $(document).on('representatives_loaded', function() {
    if ('mosaic' == view) {
      applyThumbs();
    }
  });

  $(window).on('hashchange', function() {
    if ('mosaic' == view) {
      current = albumFromHash();
      render();
    }
  });

  document.addEventListener('scroll', loadMorePhotos, true);
  document.addEventListener('scroll', resizePanel, true);
  $(window).on('resize', loadMorePhotos);
  $(window).on('resize', resizePanel);

  $photos.on('click', '.album-mosaic-photo', function(e) {
    if (e.ctrlKey || e.metaKey || e.shiftKey) {
      return;
    }
    e.preventDefault();
    openPhoto($(this).attr('data-id'));
  });

  // once the panel is open, the arrows go to the previous/next photo
  // (left/right) or to the photo above/below (up/down)
  $(document).on('keydown', function(e) {
    if ('mosaic' != view || !$mosaic.hasClass('with-panel')) {
      return;
    }
    if (e.altKey || e.ctrlKey || e.metaKey || e.shiftKey) {
      return;
    }
    if (-1 == ['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].indexOf(e.key)) {
      return;
    }
    // keep the arrows for text fields and for the popins of the album manager
    if ($(e.target).is('input, textarea, select') || e.target.isContentEditable) {
      return;
    }
    if ($('.AddAlbumPopIn, .DeleteAlbumPopIn, .RenameAlbumPopIn, .cat-move-order-popin').is(':visible')) {
      return;
    }

    const $all = $photos.children('.album-mosaic-photo');
    const index = $all.index($all.filter('.selected'));
    if (-1 == index) {
      return;
    }

    // no photo in that direction: the arrow keeps its default effect (page scroll)
    const target = targetPhotoIndex(e.key, index, $all);
    if (null === target || target == index) {
      return;
    }

    e.preventDefault();

    const $target = $all.eq(target);
    openPhoto($target.attr('data-id'));
    $target[0].scrollIntoView({block: 'nearest'});
  });

  function targetPhotoIndex(key, index, $all) {
    const last = $all.length - 1;
    const columns = photoColumns($all);

    switch (key) {
      case 'ArrowLeft':
        return Math.max(0, index - 1);
      case 'ArrowRight':
        return Math.min(last, index + 1);
      case 'ArrowUp':
        return index - columns >= 0 ? index - columns : index;
      case 'ArrowDown':
        // last row incomplete: go to the last photo
        if (Math.floor(index / columns) < Math.floor(last / columns)) {
          return Math.min(last, index + columns);
        }
        return index;
    }
    return null;
  }

  // number of photos per row, read from the layout (it depends on the panel width)
  function photoColumns($all) {
    const top = $all[0].offsetTop;
    let columns = 1;

    while (columns < $all.length && top == $all[columns].offsetTop) {
      columns++;
    }

    return columns;
  }

  $panel.find('.album-mosaic-panel-close').on('click', function(e) {
    e.preventDefault();
    keepInPlace($photos.find('.selected'), closePanel);
  });

  $mosaic.on('click', '.album-mosaic-path-toggle', function(e) {
    const $menu = $(this).closest('.album-mosaic-path-menu');
    const wasOpen = $menu.hasClass('open');

    e.preventDefault();
    e.stopPropagation();
    closeMenus();
    $menu.toggleClass('open', !wasOpen);
  });

  $albums.on('click', '.album-mosaic-card-toggle', function(e) {
    const $card = $(this).closest('.album-mosaic-card');
    const wasOpen = $card.hasClass('menu-open');

    e.preventDefault();
    e.stopPropagation();
    closeMenus();
    if (wasOpen) {
      return;
    }

    const $menu = buildCardMenu(albums[$card.attr('data-id')]).appendTo($card);
    $card.addClass('menu-open');
    $menu.toggleClass('align-right', $menu[0].getBoundingClientRect().right > window.innerWidth - 10);
  });

  $albums.on('click', '.album-mosaic-card-menu a[data-action]', function(e) {
    const id = $(this).closest('.album-mosaic-card').attr('data-id');

    e.preventDefault();
    loadTreePath(id);

    if ('add' == $(this).attr('data-action')) {
      openAddAlbumPopIn(id);
      $('.AddAlbumSubmit').data('a-parent', id);
    } else {
      triggerDeleteAlbum(id);
    }
  });

  $(document).on('click', closeMenus);

  $('.add-album-button').on('click', function() {
    if ('mosaic' != view || ROOT == current) {
      return;
    }

    loadTreePath(current);
    openAddAlbumPopIn(current);
    $('.AddAlbumSubmit').data('a-parent', current);
  });

  $(document).ajaxSuccess(function(event, xhr, settings) {
    const method = /method=pwg\.categories\.(add|delete|move|setRank|setInfo)\b/.exec(settings.url);
    if (!method) {
      return;
    }

    let response;
    try {
      response = JSON.parse(xhr.responseText);
    } catch (e) {
      return;
    }
    if ('ok' != response.stat) {
      return;
    }

    const params = new URLSearchParams('string' == typeof settings.data ? settings.data : '');

    if ('add' == method[1]) {
      addAlbum(String(response.result.id), params);
    } else if ('delete' == method[1]) {
      removeAlbum(params.get('category_id'));
    } else {
      stale = true;
      return;
    }

    if ('mosaic' != view) {
      return;
    }

    if ('delete' == method[1] && 'no_delete' != params.get('photo_deletion_mode')) {
      render();
    } else {
      renderAlbums();
    }
  });

  let storedView = 'list';
  try {
    storedView = localStorage.getItem(VIEW_KEY);
  } catch (e) {}

  if ('mosaic' == storedView) {
    // coming from the "Manage sub-albums" link (parent_id), open that album,
    // unless the URL already has one (reload after a navigation in mosaic view)
    if (-1 != openCat && '' == location.hash) {
      history.replaceState(null, '', albumHash(String(openCat)));
    }

    $('#albumsViewMosaic').prop('checked', true);
    setView('mosaic');
  }
});
