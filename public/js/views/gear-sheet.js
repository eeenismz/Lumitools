/* Gear bottom sheet: piece details, Blood Lord tag toggle, where it is and its history (gear-info).
   window.LumiGearSheet.open(opener, piece, opts), opts = {tags, onChange(newTags)}.
   The opener is passed in and refocused on close (iPhone Safari does not focus buttons on tap).
   If the opener was re-rendered away, focus goes to the same slot by its data-slot. */
(function () {
  'use strict';

  var BLOOD_LORD = 'Blood Lord';
  var LOCATION = { worn: 'Worn', bag: 'Bag', storage: 'Storage' };

  var sheetEl = null;
  var scrimEl = null;
  var current = null;  // {opener, piece, opts} while the sheet is open
  var busy = false;    // ignores taps while a tag request is in flight
  var switchEl = null; // the Blood Lord switch, updated in place after a save
  var msgEl = null;    // save progress / error line

  function el() { return window.Lumi.el.apply(null, arguments); }
  function byId(id) { return document.getElementById(id); }
  function signed(v) { return (v >= 0 ? '+' : '') + v; }

  function findTag(tags, serial) {
    for (var i = 0; i < (tags || []).length; i++) {
      if (tags[i].serial === serial) return tags[i];
    }
    return null;
  }

  // Why the toggle can't be used right now. Empty string = it can.
  function whyDisabled() {
    if (!window.LumiApi.getToken()) return 'Add your access token in Settings to change tags.';
    // navigator.onLine can stay true when the server is down, so also trust the app's own offline state.
    if (!navigator.onLine || window.Lumi.state.offline) return "Offline: can't save tags. Connect to change this.";
    return '';
  }

  var infoCache = Object.create(null); // serial -> gear-info reply (memory only, for this session)
  var whereBox = null;                 // "Where is it" section body
  var historyBox = null;               // "History" section body

  function open(opener, piece, opts) {
    current = { opener: opener, piece: piece, opts: opts || {} };
    var body = byId('sheet-body');
    body.textContent = '';

    var tag = findTag(current.opts.tags, piece.serial);
    var isBL = !!tag && tag.set === BLOOD_LORD;
    var why = whyDisabled();
    var bonusKeys = Object.keys(piece.bonuses || {});
    var title = el('h2', { id: 'sheet-title', tabindex: '-1', text: piece.name });
    var location = piece.worn ? 'Worn' : (LOCATION[piece.location] || piece.location);

    body.appendChild(el('div', { class: 'sheet-head' }, [
      title,
      el('button', { type: 'button', class: 'icon-btn', 'aria-label': 'Close', text: '×', on: { click: close } })
    ]));
    body.appendChild(el('p', {
      class: 'muted',
      // tier is null when the gear name has no Roman numeral (real explorer data has no tier field)
      text: (piece.tier ? 'Tier ' + piece.tier + ' · ' : '') + piece.slot + ' · ' + location + (piece.refine > 0 ? ' · Refine +' + piece.refine : '')
    }));

    body.appendChild(el('p', { class: 'label', text: 'Bonuses' }));
    body.appendChild(el('div', { class: 'chips' }, bonusKeys.length
      ? bonusKeys.map(function (k) {
        return el('span', { class: 'chip', text: k.toUpperCase() + ' ' + signed(piece.bonuses[k]) });
      })
      : [el('span', { class: 'muted small', text: 'No bonuses' })]));

    // Blood Lord toggle. Disabled (aria-disabled + described by the reason) when it can't save.
    switchEl = el('button', {
      type: 'button',
      role: 'switch',
      class: 'switch',
      'aria-checked': isBL ? 'true' : 'false',
      'aria-labelledby': 'bl-label',
      'aria-disabled': why ? 'true' : 'false',
      'aria-describedby': why ? 'sheet-why' : null,
      on: { click: toggle }
    });
    body.appendChild(el('div', { class: 'kv' }, [
      el('div', {}, [
        el('strong', { id: 'bl-label', text: 'Blood Lord set' }),
        el('p', { class: 'muted small', text: 'Manual tag: you set it here' })
      ]),
      switchEl
    ]));
    body.appendChild(el('p', { id: 'sheet-why', class: 'muted small', text: why, hidden: !why }));
    msgEl = el('p', { id: 'sheet-msg', class: 'small', text: '' });
    body.appendChild(msgEl);

    // Where + history come from the explorer (gear-info). The snapshot's location shows at once; the server's
    // answer replaces it when it arrives. Replies are kept per serial for the session.
    whereBox = el('div', { class: 'stack' });
    historyBox = el('div', { class: 'stack' });
    body.appendChild(el('h3', { class: 'label', text: 'Where is it' }));
    body.appendChild(whereBox);
    body.appendChild(el('h3', { class: 'label', text: 'History' }));
    body.appendChild(historyBox);
    drawWhere(piece, null);
    drawHistory(null);

    sheetEl.classList.add('is-open');
    scrimEl.classList.add('is-open');
    byId('app').inert = true; // page behind is not reachable while the sheet is open
    title.focus();            // focus the h2, never an input (keyboard would shift the iPhone layout)
    loadInfo(piece);
  }

  // Where it is now. info = gear-info reply, or null to use the snapshot's own location.
  function drawWhere(piece, info) {
    whereBox.textContent = '';
    var place = info ? info.where : (piece.worn ? 'worn' : piece.location);
    var text = {
      worn: 'Worn now', bag: 'In your bag now', storage: 'In storage now'
    }[place] || (info ? 'Not held any more' : 'Location unknown');
    whereBox.appendChild(el('p', { class: 'mono', text: text }));
    // Left-the-bag events from the last 3 days, newest first.
    if (info && info.left && info.left.length) {
      var cutoff = Date.now() - 3 * 86400000;
      var recent = info.left.filter(function (e) { return Date.parse(e.at) >= cutoff; })
        .sort(function (a, b) { return Date.parse(b.at) - Date.parse(a.at); });
      if (recent.length) {
        whereBox.appendChild(el('ul', { class: 'timeline' }, recent.map(function (e) {
          return el('li', null, [
            el('time', { text: window.Lumi.dayTime(e.at) }),
            el('span', { text: 'Left the bag' + (e.to ? ' to ' + e.to : '') })
          ]);
        })));
      }
    }
  }

  // History section. state: null (not loaded), {loading}, {err}, or the gear-info reply.
  function drawHistory(state) {
    historyBox.textContent = '';
    var L = window.Lumi;
    if (!state) {
      historyBox.appendChild(el('div', { class: 'skel', style: 'height:48px' }));
      historyBox.appendChild(el('div', { class: 'skel', style: 'height:48px' }));
      return;
    }
    if (state.err) {
      var e = state.err;
      var text = e.kind === 'network'
        ? 'History needs a connection.'
        : (e.kind === 'auth' || !window.LumiApi.getToken())
          ? 'Add your access token in Settings to see history.'
          : L.dataErrorText(e, 'history');
      historyBox.appendChild(el('p', { class: 'muted', text: text }));
      if (e.kind !== 'network' && e.code !== 'needs_explorer' && e.kind !== 'auth') {
        historyBox.appendChild(el('button', {
          type: 'button', class: 'btn btn--block', text: 'Try again',
          on: { click: function () { if (current) loadInfo(current.piece, true); } }
        }));
      }
      return;
    }
    var events = state.history || [];
    if (!events.length) {
      historyBox.appendChild(el('p', { class: 'muted', text: 'No sales or trades recorded for this serial.' }));
      return;
    }
    historyBox.appendChild(el('ul', { class: 'timeline' }, events.map(function (ev) {
      return el('li', null, [
        el('time', { text: L.dayTime(ev.at) }),
        el('span', { text: L.kindLabel(ev.how) }),
        ev.silver !== null && ev.silver !== undefined
          ? el('span', { class: 'mono', text: L.num(ev.silver) + ' silver' })
          : el('span', { class: 'muted small', text: 'no silver' }),
        el('span', { class: 'who', text: (ev.from || '—') + ' → ' + (ev.to || '—') })
      ]);
    })));
  }

  // Fetches gear-info for the open piece. Cached per serial (memory only, gone on reload).
  async function loadInfo(piece, force) {
    var serial = piece.serial;
    var L = window.Lumi;
    if (!force && infoCache[serial]) {
      drawWhere(piece, infoCache[serial]);
      drawHistory(infoCache[serial]);
      return;
    }
    if (!window.LumiApi.getToken()) { drawHistory({ err: { kind: 'auth' } }); return; }
    if (!navigator.onLine || L.state.offline) { drawHistory({ err: { kind: 'network' } }); return; }
    drawHistory(null);
    try {
      var info = await window.LumiApi.gearInfo(serial);
      infoCache[serial] = info;
      // Only draw if the sheet still shows this piece.
      if (current && current.piece.serial === serial) {
        drawWhere(piece, info);
        drawHistory(info);
        L.announce('History loaded, ' + (info.history || []).length + ' events');
      }
    } catch (err) {
      if (current && current.piece.serial === serial) {
        drawHistory({ err: err });
      }
    }
  }

  function close() {
    if (!current) return;
    var c = current;
    current = null;
    sheetEl.classList.remove('is-open');
    scrimEl.classList.remove('is-open');
    byId('app').inert = false;
    var target = c.opener && c.opener.isConnected
      ? c.opener
      : document.querySelector('[data-slot="' + c.piece.slot + '"]');
    if (target) target.focus();
  }

  async function toggle() {
    if (busy || !current || whyDisabled()) return;
    var L = window.Lumi;
    var c = current;
    var piece = c.piece;
    var tags = c.opts.tags || [];
    var on = (findTag(tags, piece.serial) || {}).set === BLOOD_LORD;

    busy = true;
    msgEl.textContent = on ? 'Removing tag…' : 'Saving tag…';
    try {
      var newTags;
      var without = tags.filter(function (t) { return t.serial !== piece.serial; });
      if (on) {
        await window.LumiApi.deleteTag(piece.serial);
        newTags = without;
      } else {
        var saved = await window.LumiApi.saveTag(piece.serial, BLOOD_LORD);
        // Fall back to a local copy if the reply is not the tag itself.
        var tag = saved && saved.serial ? saved : {
          serial: piece.serial, set: BLOOD_LORD, note: null, updatedAt: new Date().toISOString()
        };
        newTags = without.concat([tag]);
      }
      await window.LumiStore.set('tags', newTags);
      // Tell any network refresh that started before this save that its tags are out of date.
      L.state.tagsVersion += 1;
      c.opts.tags = newTags;
      switchEl.setAttribute('aria-checked', on ? 'false' : 'true');
      msgEl.textContent = '';
      L.announce(on ? 'Blood Lord tag removed' : 'Blood Lord tag saved');
      if (c.opts.onChange) c.opts.onChange(newTags);
    } catch (err) {
      var text = err.kind === 'network'
        ? "Not saved: you're offline."
        : (err.kind === 'auth' ? 'Not saved: token rejected. Check it in Settings.' : 'Not saved: ' + (err.message || 'try again.'));
      msgEl.textContent = text;
      L.announce(text);
    } finally {
      busy = false;
    }
  }

  function init() {
    sheetEl = byId('sheet');
    scrimEl = byId('scrim');
    scrimEl.addEventListener('click', close);
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') close();
    });
  }

  window.LumiGearSheet = { open: open, close: close };
  init();
})();
