/**
 * Block Peek: preview images for Matrix block types in the control panel.
 *
 * - Hover a block type in a Matrix field's "New entry" menu to see a preview.
 * - Hover the eye button on a block (blocks and cards views) to see it; click to pin it.
 * - People who can manage images get "Replace" and "Remove" on a pinned
 *   preview, and a faded eye button on blocks without an image to add one.
 *
 * The plugin passes window.blockPeek: the image (if any) for every block type
 * in every Matrix field, so the browser never asks for an image that's missing.
 */
(function () {
  'use strict';

  if (!window.blockPeek || !window.Craft) {
    return;
  }

  let config = window.blockPeek;
  const t = (message, params) => Craft.t('block-peek', message, params);

  const ICON_EYE =
    '<svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false"><path fill="currentColor" d="M8 3C4.4 3 1.3 5.1.3 8c1 2.9 4.1 5 7.7 5s6.7-2.1 7.7-5c-1-2.9-4.1-5-7.7-5zm0 8.3A3.3 3.3 0 1 1 8 4.7a3.3 3.3 0 0 1 0 6.6zM8 6a2 2 0 1 0 0 4 2 2 0 0 0 0-4z"/></svg>';
  const ICON_ADD =
    '<svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false"><path fill="currentColor" d="M8 3C4.4 3 1.3 5.1.3 8c1 2.9 4.1 5 7.7 5 .5 0 1-.04 1.5-.12a4.5 4.5 0 0 1-.4-1.7A3.3 3.3 0 1 1 11.3 8c.5-.2 1-.3 1.6-.3.9 0 1.8.3 2.5.7l.3-.4c-1-2.9-4.1-5-7.7-5zM8 6a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm4.25 3h1.5v1.75h1.75v1.5h-1.75V14h-1.5v-1.75H10.5v-1.5h1.75z"/></svg>';

  // ─── Looking up block types ─────────────────────────────────────────────

  /** The block type's label and image in a field (or anywhere, as a fallback). */
  function getType(fieldHandle, typeHandle) {
    const field = fieldHandle ? config.fields[fieldHandle] : null;
    return (field && field[typeHandle]) || config.types[typeHandle] || null;
  }

  /** The block type handle for a menu label, in cards and index views where items have no handle. */
  function getTypeHandleByLabel(fieldHandle, label) {
    const search = (types) => {
      for (const handle in types) {
        if (types[handle].label === label) return handle;
      }
      return null;
    };
    const field = fieldHandle ? config.fields[fieldHandle] : null;
    return (field && search(field)) || search(config.types);
  }

  /** The handle of the Matrix field an element is in. */
  function getFieldHandle(el) {
    // Blocks view: "fields[contentBlocks][entries][uid:…]", nested fields repeat it, the last one wins
    const block = el.closest('.matrixblock');
    if (block && block.dataset.baseInputName) {
      const matches = [...block.dataset.baseInputName.matchAll(/(?:^|\])\[?fields\]?\[([^\]]+)\]\[entries\]/g)];
      if (matches.length) return matches[matches.length - 1][1];
    }
    const field = el.closest('.field[data-attribute]');
    return field ? field.dataset.attribute : null;
  }

  /** Whether a block type has anything to show: an image or a description. */
  function hasPreview(type) {
    return !!(type && (type.image || type.description));
  }

  // ─── The preview popup ──────────────────────────────────────────────────

  const popup = {
    el: null,
    anchor: null,
    target: null, // {fieldHandle, typeHandle}
    pinned: false,
  };

  function getPopup() {
    if (popup.el) return popup.el;

    const el = document.createElement('div');
    el.className = 'block-peek-popup';
    el.id = 'block-peek-popup';
    el.setAttribute('role', 'tooltip');
    el.hidden = true;
    el.innerHTML =
      '<div class="block-peek-popup__header">' +
      '<span class="block-peek-popup__label"></span>' +
      '<span class="block-peek-popup__field"></span>' +
      '<span class="block-peek-popup__badge" hidden></span>' +
      '</div>' +
      '<div class="block-peek-popup__frame"><img alt=""></div>' +
      '<div class="block-peek-popup__desc"></div>' +
      '<div class="block-peek-popup__actions"></div>';
    document.body.appendChild(el);

    el.querySelector('img').addEventListener('load', () => place());
    popup.el = el;
    return el;
  }

  /**
   * Show a block type's preview next to an element.
   * @param {'below'|'side'} placement below a button, or beside a menu item
   */
  function show(anchor, fieldHandle, typeHandle, placement, pin) {
    const type = getType(fieldHandle, typeHandle);
    if (!hasPreview(type)) return;

    const el = getPopup();
    const frame = el.querySelector('.block-peek-popup__frame');
    const img = el.querySelector('img');
    frame.hidden = !type.image;
    if (type.image && img.getAttribute('src') !== type.image) {
      img.src = type.image;
    }
    img.alt = t('Preview: {type}', { type: type.label });

    el.querySelector('.block-peek-popup__label').textContent = type.label;
    const field = fieldHandle && config.fieldNames ? config.fieldNames[fieldHandle] : null;
    el.querySelector('.block-peek-popup__field').textContent = field ? t('in {field}', { field }) : '';
    const badge = el.querySelector('.block-peek-popup__badge');
    badge.hidden = type.scope !== 'field';
    badge.textContent = t('This field only');
    badge.title = t('This image is only used in this field.');

    // Sanitised on the server (Markdown → purified HTML)
    const desc = el.querySelector('.block-peek-popup__desc');
    desc.innerHTML = type.description || '';
    desc.hidden = !type.description;
    el.classList.toggle('block-peek-popup--text', !type.image);

    popup.anchor = anchor;
    popup.target = { fieldHandle, typeHandle };
    popup.placement = placement;
    popup.pinned = !!pin;
    el.classList.toggle('is-pinned', popup.pinned);
    renderActions(type);

    el.hidden = false;
    // Next frame, so the fade-in transition runs
    requestAnimationFrame(() => {
      el.classList.add('is-visible');
      place();
    });

    document.querySelectorAll('.block-peek-btn[aria-expanded="true"]').forEach((btn) => btn.setAttribute('aria-expanded', 'false'));
    if (popup.pinned && anchor.classList.contains('block-peek-btn')) {
      anchor.setAttribute('aria-expanded', 'true');
    }
  }

  function hide() {
    if (!popup.el) return;
    popup.el.classList.remove('is-visible', 'is-pinned');
    popup.el.hidden = true;
    if (popup.anchor && popup.anchor.classList.contains('block-peek-btn')) {
      popup.anchor.setAttribute('aria-expanded', 'false');
    }
    popup.anchor = null;
    popup.target = null;
    popup.pinned = false;
  }

  /** Position the popup beside its anchor, inside the viewport. */
  function place() {
    const el = popup.el;
    if (!el || el.hidden || !popup.anchor) return;

    if (!popup.anchor.isConnected) {
      hide();
      return;
    }

    const gap = 8;
    const margin = 12;
    const a = popup.anchor.getBoundingClientRect();
    const p = el.getBoundingClientRect();
    const vw = document.documentElement.clientWidth;
    const vh = document.documentElement.clientHeight;
    const rtl = document.documentElement.dir === 'rtl';
    let top;
    let left;

    if (popup.placement === 'side') {
      // Beside the menu item, flipping to the other side when there's no room
      const after = rtl ? a.left - gap - p.width : a.right + gap;
      const before = rtl ? a.right + gap : a.left - gap - p.width;
      left = after >= margin && after + p.width <= vw - margin ? after : before;
      top = a.top - gap;
    } else {
      // Below the button, flipping above when there's no room
      left = rtl ? a.right - p.width : a.left;
      top = a.bottom + gap;
      if (top + p.height > vh - margin && a.top - gap - p.height >= margin) {
        top = a.top - gap - p.height;
      }
    }

    left = Math.max(margin, Math.min(left, vw - p.width - margin));
    top = Math.max(margin, Math.min(top, vh - p.height - margin));
    el.style.left = `${Math.round(left)}px`;
    el.style.top = `${Math.round(top)}px`;
  }

  // ─── Managing images from a block ───────────────────────────────────────

  function renderActions(type) {
    const actions = popup.el.querySelector('.block-peek-popup__actions');
    actions.textContent = '';

    if (!config.canManage || !popup.pinned) return;

    const { fieldHandle, typeHandle } = popup.target;
    const button = (label, onClick) => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn small';
      btn.textContent = label;
      btn.addEventListener('click', onClick);
      return btn;
    };

    if (type.image) {
      actions.append(button(t('Replace image'), () => upload(fieldHandle, typeHandle, type.scope === 'field')));
      if (type.canDelete) {
        actions.append(button(type.restores ? t('Use project image') : t('Remove'), () => removeImage(type)));
      }
    } else {
      actions.append(button(t('Add an image'), () => upload(fieldHandle, typeHandle, false)));
    }

    const hint = document.createElement('span');
    hint.className = 'block-peek-popup__hint';
    hint.textContent = t('or paste an image ({shortcut})', { shortcut: pasteShortcut });
    actions.append(hint);

    const manage = document.createElement('a');
    manage.className = 'block-peek-popup__manage';
    manage.href = `${config.utilityUrl}#block-peek-${encodeURIComponent(typeHandle)}`;
    manage.textContent = t('All previews');
    actions.append(manage);
  }

  /** Ask for an image file, then upload it for a block type. */
  function upload(fieldHandle, typeHandle, forField) {
    const input = document.createElement('input');
    input.type = 'file';
    input.accept = 'image/webp,image/png,image/jpeg';
    input.addEventListener('change', () => {
      const file = input.files && input.files[0];
      if (file) uploadFile(file, fieldHandle, typeHandle, forField);
    });
    input.click();
  }

  async function uploadFile(file, fieldHandle, typeHandle, forField) {
    const data = new FormData();
    data.append('image', file, file.name || 'pasted-image.png');
    data.append('type', typeHandle);
    if (forField && fieldHandle) {
      data.append('field', fieldHandle);
    }

    Craft.cp.displayNotice(t('Uploading…'));
    try {
      const response = await Craft.sendActionRequest('POST', 'block-peek/images/upload', { data });
      update(response.data.config);
      Craft.cp.displaySuccess(response.data.message);
    } catch (e) {
      Craft.cp.displayError((e.response && e.response.data && e.response.data.message) || t('Couldn’t upload the image.'));
    }
  }

  // ─── Pasting an image ───────────────────────────────────────────────────

  const pasteShortcut = /Mac|iPhone|iPad/.test(navigator.platform) ? '⌘V' : 'Ctrl+V';
  const IMAGE_TYPES = /^image\/(webp|png|jpeg)$/;

  /** The image on the clipboard, if any (a screenshot, or an image file copied in Finder or Explorer). */
  function pastedImage(e) {
    const items = e.clipboardData ? Array.from(e.clipboardData.items) : [];
    const item = items.find((i) => i.kind === 'file' && IMAGE_TYPES.test(i.type));
    return item ? item.getAsFile() : null;
  }

  function isEditable(el) {
    return !!(el && el.closest && el.closest('input, textarea, select, [contenteditable=""], [contenteditable="true"]'));
  }

  let hoveredCard = null;

  document.addEventListener('paste', (e) => {
    if (isEditable(e.target)) return;

    // A preview that's open: on a block, or a "New entry" menu item
    if (config.canManage && popup.el && !popup.el.hidden && popup.target) {
      const file = pastedImage(e);
      if (!file) return;
      e.preventDefault();
      const { fieldHandle, typeHandle } = popup.target;
      const type = getType(fieldHandle, typeHandle);
      uploadFile(file, fieldHandle, typeHandle, !!(type && type.scope === 'field'));
      return;
    }

    // The utility: the card under the pointer, or the one with focus
    const card = hoveredCard || (document.activeElement && document.activeElement.closest && document.activeElement.closest('[data-bp-dropzone]'));
    if (card) {
      const file = pastedImage(e);
      if (!file) return;
      e.preventDefault();
      uploadToCard(card, file);
    }
  });

  /** Upload a dropped or pasted file with a utility card's own upload form. */
  function uploadToCard(card, file) {
    const input = card.querySelector('[data-bp-upload] input[type="file"]');
    if (!input) return;
    if (!file || !IMAGE_TYPES.test(file.type)) {
      Craft.cp.displayError(t('Upload a WebP, PNG or JPEG image.'));
      return;
    }
    const transfer = new DataTransfer();
    transfer.items.add(file.name ? file : new File([file], 'pasted-image.png', { type: file.type }));
    input.files = transfer.files;
    card.classList.add('bp-card--uploading');
    input.form.submit();
  }

  async function removeImage(type) {
    const question = type.restores
      ? t('Remove the uploaded image and use the project image again?')
      : t('Remove the preview image for {type}?', { type: type.label });
    if (!type.path || !window.confirm(question)) {
      return;
    }
    try {
      const response = await Craft.sendActionRequest('POST', 'block-peek/images/delete', {
        data: { path: type.path },
      });
      hide();
      update(response.data.config);
      Craft.cp.displaySuccess(response.data.message);
    } catch (e) {
      Craft.cp.displayError((e.response && e.response.data && e.response.data.message) || t('Couldn’t remove the image.'));
    }
  }

  /** New images: refresh every button and menu item. */
  function update(newConfig) {
    if (!newConfig) return;
    config = window.blockPeek = newConfig;
    document.querySelectorAll('.block-peek-btn').forEach(renderButton);
    document.querySelectorAll('[data-block-peek-item]').forEach((item) => delete item.dataset.blockPeekItem);
    if (popup.pinned && popup.target) {
      const { fieldHandle, typeHandle } = popup.target;
      show(popup.anchor, fieldHandle, typeHandle, popup.placement, true);
    }
    run();
  }

  // ─── Eye buttons on blocks and cards ────────────────────────────────────

  function renderButton(btn) {
    const { fieldHandle, typeHandle } = btn.dataset;
    const type = getType(fieldHandle, typeHandle);
    const label = type ? type.label : typeHandle;
    const showsPreview = hasPreview(type);

    btn.hidden = !showsPreview && !config.canManage;
    btn.classList.toggle('block-peek-btn--add', !showsPreview);
    btn.innerHTML = showsPreview ? ICON_EYE : ICON_ADD;

    if (showsPreview) {
      btn.title = t('Preview: {type}', { type: label });
      btn.setAttribute('aria-label', t('Show a preview of the {type} block', { type: label }));
      btn.setAttribute('aria-expanded', 'false');
      btn.setAttribute('aria-controls', 'block-peek-popup');
    } else {
      btn.title = t('Add a preview image for {type}', { type: label });
      btn.setAttribute('aria-label', t('Add a preview image for {type}', { type: label }));
      btn.removeAttribute('aria-expanded');
      btn.removeAttribute('aria-controls');
    }
  }

  function createButton(fieldHandle, typeHandle, context) {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = `block-peek-btn block-peek-btn--${context}`;
    btn.dataset.fieldHandle = fieldHandle || '';
    btn.dataset.typeHandle = typeHandle;
    renderButton(btn);

    const hasImage = () => hasPreview(getType(btn.dataset.fieldHandle, typeHandle));

    btn.addEventListener('mouseenter', () => {
      if (hasImage() && !popup.pinned) show(btn, btn.dataset.fieldHandle, typeHandle, 'below', false);
    });
    btn.addEventListener('mouseleave', () => {
      if (!popup.pinned) hide();
    });
    btn.addEventListener('focus', () => {
      if (hasImage() && !popup.pinned && btn.matches(':focus-visible')) show(btn, btn.dataset.fieldHandle, typeHandle, 'below', false);
    });
    btn.addEventListener('blur', () => {
      if (!popup.pinned) hide();
    });

    // Don't let the click reach the block or card (which would collapse it or open the editor)
    ['mousedown', 'pointerdown', 'dblclick'].forEach((name) => btn.addEventListener(name, (e) => e.stopPropagation()));
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      if (!hasImage()) {
        upload(btn.dataset.fieldHandle, typeHandle, false);
      } else if (popup.pinned && popup.anchor === btn) {
        hide();
      } else {
        show(btn, btn.dataset.fieldHandle, typeHandle, 'below', true);
      }
    });

    return btn;
  }

  function decorateBlocks() {
    document.querySelectorAll('.matrixblock[data-type]:not([data-block-peek])').forEach((block) => {
      block.dataset.blockPeek = '';
      const actions = block.querySelector(':scope > .actions');
      if (!actions) return;
      actions.prepend(createButton(getFieldHandle(block), block.dataset.type, 'block'));
    });
  }

  function decorateCards() {
    document.querySelectorAll('.card[data-block-peek-type]:not([data-block-peek])').forEach((card) => {
      card.dataset.blockPeek = '';
      const actions = card.querySelector('.card-actions');
      if (!actions) return;
      actions.prepend(createButton(getFieldHandle(card), card.dataset.blockPeekType, 'card'));
    });
  }

  // ─── Hover previews in "New entry" menus ────────────────────────────────

  function decorateMenus() {
    document.querySelectorAll('.menu--disclosure[id]').forEach((menu) => {
      const trigger = document.querySelector(`[aria-controls="${CSS.escape(menu.id)}"]`);
      if (!trigger) return;
      const fieldHandle = getFieldHandle(trigger);
      if (!fieldHandle || !config.fields[fieldHandle]) return;

      menu.querySelectorAll('li > button:not([data-block-peek-item]), li > a:not([data-block-peek-item])').forEach((item) => {
        item.dataset.blockPeekItem = '';
        const labelEl = item.querySelector('.menu-item-label');
        const label = (labelEl ? labelEl.textContent : item.textContent).trim();
        const typeHandle = item.dataset.type || getTypeHandleByLabel(fieldHandle, label);
        if (!typeHandle) return;

        const open = () => show(item, fieldHandle, typeHandle, 'side', false);
        item.addEventListener('mouseenter', open);
        item.addEventListener('focus', open);
        item.addEventListener('mouseleave', hide);
        item.addEventListener('blur', hide);
        item.addEventListener('click', hide);
      });
    });
  }

  // ─── Utilities → Block Peek ─────────────────────────────────────────────

  function initUtility() {
    document.querySelectorAll('[data-block-peek-autosubmit]:not([data-block-peek])').forEach((input) => {
      input.dataset.blockPeek = '';
      input.addEventListener('change', () => {
        if (input.files && input.files.length) {
          input.closest('label').classList.add('loading');
          input.form.submit();
        }
      });
    });

    document.querySelectorAll('[data-block-peek-confirm]:not([data-block-peek])').forEach((btn) => {
      btn.dataset.blockPeek = '';
      btn.addEventListener('click', (e) => {
        if (!window.confirm(btn.dataset.blockPeekConfirm)) e.preventDefault();
      });
    });

    // Search and filter the block types
    const grid = document.querySelector('[data-bp-grid]:not([data-block-peek])');
    if (grid) {
      grid.dataset.blockPeek = '';
      const search = document.querySelector('[data-bp-search]');
      const filters = document.querySelectorAll('[data-bp-filter]');
      const noResults = document.querySelector('[data-bp-no-results]');
      const fieldFilter = document.querySelector('[data-bp-field-filter]');
      let status = 'all';
      const apply = () => {
        const query = (search ? search.value : '').trim().toLowerCase();
        const field = fieldFilter ? fieldFilter.value : '';
        let shown = 0;
        grid.querySelectorAll('[data-bp-card]').forEach((card) => {
          const match =
            (status === 'all' || card.dataset.bpStatus === status) &&
            (!field || card.dataset.bpFields.includes(` ${field} `)) &&
            (!query || card.dataset.bpSearchText.includes(query));
          card.hidden = !match;
          if (match) shown++;
        });
        if (noResults) noResults.hidden = shown > 0;
      };
      if (search) search.addEventListener('input', apply);
      if (fieldFilter) fieldFilter.addEventListener('change', apply);
      filters.forEach((btn) =>
        btn.addEventListener('click', () => {
          status = btn.dataset.bpFilter;
          filters.forEach((b) => {
            b.classList.toggle('active', b === btn);
            b.setAttribute('aria-pressed', String(b === btn));
          });
          apply();
        })
      );

      // Jumped here from a block: highlight its card
      if (location.hash.startsWith('#block-peek-')) {
        const card = document.getElementById(decodeURIComponent(location.hash.slice(1)));
        if (card) {
          card.classList.add('bp-card--highlight');
          card.scrollIntoView({ block: 'center' });
        }
      }
    }

    // Drag an image onto a card to upload it
    document.querySelectorAll('[data-bp-dropzone]:not([data-block-peek])').forEach((card) => {
      card.dataset.blockPeek = '';
      const input = card.querySelector('[data-bp-upload] input[type="file"]');
      if (!input) return;
      let depth = 0;
      const isFile = (e) => e.dataTransfer && Array.from(e.dataTransfer.types).includes('Files');
      card.addEventListener('dragenter', (e) => {
        if (!isFile(e)) return;
        e.preventDefault();
        depth++;
        card.classList.add('bp-card--dragover');
      });
      card.addEventListener('dragover', (e) => {
        if (isFile(e)) e.preventDefault();
      });
      card.addEventListener('dragleave', () => {
        depth = Math.max(0, depth - 1);
        if (!depth) card.classList.remove('bp-card--dragover');
      });
      card.addEventListener('drop', (e) => {
        if (!isFile(e)) return;
        e.preventDefault();
        depth = 0;
        card.classList.remove('bp-card--dragover');
        uploadToCard(card, e.dataTransfer.files[0]);
      });

      // Paste an image while pointing at the card
      card.addEventListener('mouseenter', () => {
        hoveredCard = card;
      });
      card.addEventListener('mouseleave', () => {
        if (hoveredCard === card) hoveredCard = null;
      });
    });

    // Show and hide the description editor
    document.querySelectorAll('[data-bp-desc-toggle]:not([data-block-peek])').forEach((btn) => {
      btn.dataset.blockPeek = '';
      const form = document.getElementById(btn.getAttribute('aria-controls'));
      if (!form) return;
      btn.addEventListener('click', () => {
        form.hidden = !form.hidden;
        btn.setAttribute('aria-expanded', String(!form.hidden));
        if (!form.hidden) form.querySelector('textarea').focus();
      });
    });

    document.querySelectorAll('[data-block-peek-target]:not([data-block-peek])').forEach((select) => {
      select.dataset.blockPeek = '';
      const form = select.form;
      const button = form.querySelector('[data-block-peek-add-btn]');
      const input = form.querySelector('input[type="file"]');
      const sync = () => {
        input.disabled = !select.value;
        button.classList.toggle('disabled', !select.value);
        button.setAttribute('aria-disabled', String(!select.value));
      };
      select.addEventListener('change', sync);
      sync();
    });
  }

  // ─── Start ──────────────────────────────────────────────────────────────

  function run() {
    decorateBlocks();
    decorateCards();
    decorateMenus();
    initUtility();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', run);
  } else {
    run();
  }

  // Blocks, cards, slideouts and menus are added on the fly
  let pending = null;
  new MutationObserver((mutations) => {
    if (pending) return;
    if (mutations.some((m) => m.addedNodes.length)) {
      pending = setTimeout(() => {
        pending = null;
        run();
      }, 100);
    }
  }).observe(document.body, { childList: true, subtree: true });

  // Close a pinned preview on outside click or Escape; keep it beside its anchor
  document.addEventListener('click', (e) => {
    if (popup.pinned && !e.target.closest('.block-peek-popup, .block-peek-btn')) hide();
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && popup.el && !popup.el.hidden) {
      const anchor = popup.anchor;
      hide();
      if (anchor && anchor.classList.contains('block-peek-btn')) anchor.focus();
    }
  });
  window.addEventListener('scroll', () => (popup.pinned ? place() : hide()), true);
  window.addEventListener('resize', place);
})();
