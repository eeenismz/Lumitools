/* Gear screen (was Character). Two views behind a Worn | Search switch.
   Worn: job switcher, mismatch banner, paper-doll grid, Blood Lord tag-all with Undo, stat totals, Build Check.
   Search: search box, filters, best spare per slot, paged results (50 at a time). All search runs on the cached
   snapshot, so it works offline. Tapping a piece opens the gear sheet (window.LumiGearSheet).
   Registered as window.LumiViews.gear(root). */
(function () {
  'use strict';
  window.LumiViews = window.LumiViews || {};

  var JOBS = ['kensei', 'ironfist'];
  // Paper-doll order (3 columns). Keys match the API slot names.
  var SLOTS = ['head', 'face', 'mouth', 'sword', 'armor', 'shield', 'garment', 'shoes', 'ammo', 'accessory1', 'accessory2'];
  var SLOT_LABELS = { sword: 'Weapon', accessory1: 'Acc. 1', accessory2: 'Acc. 2' };
  var WORD = { ok: 'OK', warn: 'Warning', fail: 'Fail' };
  var BLOOD_LORD = 'Blood Lord';
  // The six armour-set slots the Blood Lord tag-all button covers.
  var TAG_SLOTS = ['armor', 'head', 'face', 'mouth', 'garment', 'shoes'];
  var UNDO_MS = 8000;       // how long the Undo banner stays
  var PAGE = 50;            // search results per page
  var ROMAN = ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X'];
  var WHERE_LABEL = { worn: 'worn', bag: 'bag', storage: 'storage' };

  function el() { return window.Lumi.el.apply(null, arguments); }
  function jobName(job) { return window.BuildCheck.jobName(job); }
  function slotLabel(slot) { return SLOT_LABELS[slot] || (slot.charAt(0).toUpperCase() + slot.slice(1)); }
  function bonus(p, stat) { return window.GearSearch.bonus(p, stat); }
  function whereOf(p) { return p.worn ? 'worn' : p.location; }

  function wornInSlot(snapshot, slot) {
    var list = (snapshot && snapshot.wornGear) || [];
    for (var i = 0; i < list.length; i++) {
      if (list[i].slot === slot) return list[i];
    }
    return null;
  }

  // Every piece in the snapshot: worn first, then bag and storage.
  function allPieces(s) { return (s.wornGear || []).concat(s.inventoryGear || []); }

  // serial -> tag. Object.create(null) so an odd serial can never hit Object.prototype.
  function tagMap(tags) {
    var map = Object.create(null);
    (tags || []).forEach(function (t) { map[t.serial] = t; });
    return map;
  }

  // Why tagging can't save right now. Empty string = it can.
  function tagWhy() {
    if (!window.LumiApi.getToken()) return 'Add your access token in Settings to change tags.';
    // navigator.onLine can stay true when the server is down, so also trust the app's own offline state.
    if (!navigator.onLine || window.Lumi.state.offline) return "Offline: can't save tags. Connect to change this.";
    return '';
  }

  function signed(v) { return (v > 0 ? '+' : (v < 0 ? '−' : '')) + Math.abs(v); }

  function render(root) {
    var L = window.Lumi;
    var GS = window.GearSearch;
    var last = null;   // last data drawn; reused for tag and filter changes (no network call)
    var view = 'worn';
    var undo = null;   // {serials, text, timer} while the Undo banner shows
    var busy = false;  // one tag save or undo at a time
    var query = { text: '', slot: 'all', tier: 'all', location: 'all', stat: 'atk' };
    var limit = PAGE;
    var debounceTimer = null;
    var countTimer = null;
    var statKeysKey = '';

    // ---- view switch: Worn | Search ----
    var viewBtns = {};
    var viewSeg = el('div', { class: 'seg', role: 'radiogroup', 'aria-label': 'Gear view' });
    [['worn', 'Worn'], ['search', 'Search']].forEach(function (pair) {
      viewBtns[pair[0]] = el('button', {
        type: 'button', role: 'radio', 'aria-checked': String(pair[0] === view), 'data-view': pair[0], text: pair[1],
        on: { click: function () { setView(pair[0]); } }
      });
      viewSeg.appendChild(viewBtns[pair[0]]);
    });

    // ---- Worn pane: job switch (Worn only) and body ----
    var jobBtns = {};
    var jobSeg = el('div', { class: 'seg', role: 'radiogroup', 'aria-label': 'Job' });
    JOBS.forEach(function (job) {
      jobBtns[job] = el('button', {
        type: 'button', role: 'radio', 'aria-checked': 'false', 'data-job': job, text: jobName(job),
        on: { click: function () { pick(job); } }
      });
      jobSeg.appendChild(jobBtns[job]);
    });
    var wornBody = el('div', { class: 'stack' });
    var wornPane = el('div', { class: 'stack' }, [jobSeg, wornBody]);

    // ---- Search pane: built once so typing and focus survive. Only the results below are redrawn. ----
    var qInput = el('input', {
      id: 'gear-q', class: 'input', type: 'search', autocomplete: 'off', autocapitalize: 'off', spellcheck: 'false',
      placeholder: 'e.g. Katana', on: { input: onTyping }
    });
    var slotSel = selectField('gear-slot', 'Slot', [['all', 'All slots']].concat(SLOTS.map(function (s) {
      return [s, slotLabel(s)];
    })), onFilter);
    var tierOpts = [['all', 'All tiers']];
    for (var t = 1; t <= 10; t++) tierOpts.push([String(t), 'Tier ' + ROMAN[t]]);
    var tierSel = selectField('gear-tier', 'Tier', tierOpts, onFilter);
    var whereSel = selectField('gear-where', 'Where', [
      ['all', 'Anywhere'], ['worn', 'Worn'], ['bag', 'Bag'], ['storage', 'Storage']
    ], onFilter);
    var statSel = selectField('gear-stat', 'Sort by', [['atk', 'ATK']], onFilter);
    var searchTop = el('div', { class: 'stack' });   // loading, token and "no data" notices
    var bestBox = el('div', { class: 'stack' });     // best spare per slot
    var countEl = el('p', { class: 'muted small' });
    var listEl = el('ul', { class: 'res-list' });
    var emptyBox = el('div', { class: 'stack' });
    var moreBtn = el('button', { type: 'button', class: 'btn btn--block', on: { click: showMore } });
    var searchPane = el('div', { class: 'stack', hidden: true }, [
      el('div', { class: 'field' }, [
        el('label', { class: 'label', 'for': 'gear-q', text: 'Search gear' }),
        qInput
      ]),
      el('div', { class: 'filters' }, [
        slotSel.wrap, tierSel.wrap, whereSel.wrap, statSel.wrap
      ]),
      searchTop,
      bestBox,
      countEl,
      emptyBox,
      listEl,
      moreBtn
    ]);

    root.appendChild(viewSeg);
    root.appendChild(wornPane);
    root.appendChild(searchPane);

    // ---- Shared state helpers ----
    function markJobs() {
      JOBS.forEach(function (j) { jobBtns[j].setAttribute('aria-checked', String(j === L.state.job)); });
    }

    function setView(v) {
      view = v;
      Object.keys(viewBtns).forEach(function (k) { viewBtns[k].setAttribute('aria-checked', String(k === v)); });
      wornPane.hidden = v !== 'worn';
      searchPane.hidden = v !== 'search';
    }

    function pick(job) {
      L.state.job = job;
      markJobs();
      L.load(job, show);
    }

    function show(data) {
      if (!L.state.job) L.state.job = data.job;
      if (data.job !== L.state.job) return; // stale answer for a job the user already left
      last = data;
      markJobs();
      redraw();
    }

    // Redraws both panes from `last`. Called after every tag change, so no network call is needed.
    function redraw() {
      drawWorn();
      drawSearch();
    }

    // ---- Worn pane ----
    function drawWorn() {
      wornBody.textContent = '';
      if (!last) {
        for (var i = 0; i < 3; i++) wornBody.appendChild(el('div', { class: 'skel', style: 'height:84px' }));
        return;
      }
      var data = last;
      var job = L.state.job;
      var notice = L.errorNotice(data.error);
      if (notice) wornBody.appendChild(notice);
      if (data.needToken) wornBody.appendChild(L.tokenCard());

      var s = data.snapshot;
      if (!s) {
        if (!data.needToken) {
          wornBody.appendChild(el('section', { class: 'card' }, [
            el('p', { text: 'No saved gear for ' + jobName(job) + ' yet. It appears after the game shows you on ' + jobName(job) + ' once.' })
          ]));
        }
        return;
      }

      // Game shows a different job than the one selected: say so, and check the saved gear anyway.
      var game = data.status && data.status.currentJob;
      if (game && game !== job) {
        wornBody.appendChild(el('div', { class: 'banner', role: 'note' }, [
          el('span', { class: 'info', 'aria-hidden': 'true', text: 'i' }),
          el('p', {
            text: 'Game shows you on ' + jobName(game) + '; checking your saved ' + jobName(job) + ' gear' +
              // takenAt = when this job's gear was last seen (the explorer only shows the current job)
              (s.takenAt ? ' from ' + L.fullTime(Date.parse(s.takenAt)) : '') + '.'
          })
        ]));
      }

      // Paper doll
      var wornBySlot = {};
      (s.wornGear || []).forEach(function (p) { wornBySlot[p.slot] = p; });
      var tagByS = tagMap(data.tags);
      var sheetOpts = { tags: data.tags || [], onChange: onTagChange };
      wornBody.appendChild(el('div', { class: 'doll' }, SLOTS.map(function (slot) {
        return slotNode(slot, wornBySlot[slot] || null, tagByS, sheetOpts);
      })));

      wornBody.appendChild(tagSection());

      // Stat totals from worn gear
      var totals = window.BuildCheck.statTotals(s);
      var totalKeys = Object.keys(totals);
      wornBody.appendChild(el('section', { class: 'stack', 'aria-labelledby': 'char-stats' }, [
        el('h2', { id: 'char-stats', text: 'Stats' }),
        el('p', { class: 'muted small', text: 'Sum of worn gear bonuses' }),
        el('div', { class: 'chips' }, totalKeys.length
          ? totalKeys.map(function (k) { return el('span', { class: 'chip', text: k.toUpperCase() + ' ' + L.num(totals[k]) }); })
          : [el('span', { class: 'muted small', text: 'No bonuses on worn gear' })])
      ]));

      // Build Check list + orphan notice
      var tpl = (data.templates || []).filter(function (t) { return t.job === job; })[0];
      var results = window.BuildCheck.run(s, tpl, data.tags);
      wornBody.appendChild(el('section', { class: 'stack', 'aria-labelledby': 'char-build' }, [
        el('h2', { id: 'char-build', text: 'Build Check' }),
        tpl
          ? el('ul', { class: 'checks' }, results.map(checkRow))
          : el('p', { class: 'muted', text: 'No build template for this job yet.' }),
        orphanNotice(data)
      ]));
    }

    // One paper-doll slot. Empty slots are not buttons; worn slots open the gear sheet.
    function slotNode(slot, piece, tagByS, opts) {
      var label = slotLabel(slot);
      if (!piece) {
        return el('div', { class: 'slot is-empty', 'data-slot': slot }, [
          el('span', { class: 'slot-name', text: label }),
          el('span', { class: 'piece', text: 'empty' })
        ]);
      }
      var tag = tagByS[piece.serial];
      var bl = !!tag && tag.set === BLOOD_LORD;
      return el('button', {
        type: 'button',
        class: 'slot' + (bl ? ' is-bl' : ''),
        'data-slot': slot,
        on: { click: function (e) { window.LumiGearSheet.open(e.currentTarget, piece, opts); } }
      }, [
        el('span', { class: 'slot-name', text: label }),
        piece.refine > 0 ? el('span', { class: 'refine', text: '+' + piece.refine }) : null,
        el('span', { class: 'piece', text: piece.name }),
        bl ? el('span', { class: 'bl-badge' }, [
          el('b', { text: 'BL' }),
          el('span', { class: 'manual', text: ' · manual' })
        ]) : null
      ]);
    }

    // Tag-all button, its reason when it can't save, and the Undo banner while it is up.
    // Built inside the worn body, so it is redrawn with the rest.
    function tagSection() {
      var why = tagWhy();
      var box = el('div', { class: 'stack' }, [
        el('button', {
          type: 'button', class: 'btn btn--ghost btn--block', text: 'Tag worn armor as Blood Lord (6 slots)',
          'aria-disabled': why ? 'true' : 'false', 'aria-describedby': why ? 'tag-why' : null,
          on: { click: tagAll }
        })
      ]);
      if (why) box.appendChild(el('p', { id: 'tag-why', class: 'muted small', text: why }));
      if (undo) {
        box.appendChild(el('div', { class: 'banner', role: 'note' }, [
          el('p', { text: undo.text }),
          el('button', { type: 'button', class: 'btn', text: 'Undo', on: { click: undoTags } })
        ]));
      }
      return box;
    }

    // Tags every worn set piece that isn't Blood Lord yet. Empty slots are skipped and named.
    // Each save is a POST; the saved pieces are kept so Undo can DELETE exactly those.
    async function tagAll() {
      if (busy || tagWhy() || !last || !last.snapshot) return;
      busy = true;
      var s = last.snapshot;
      var tags = (last.tags || []).slice();
      var byS = tagMap(tags);
      var added = [];
      var notes = [];
      var error = null;
      try {
        for (var i = 0; i < TAG_SLOTS.length; i++) {
          var slot = TAG_SLOTS[i];
          var piece = wornInSlot(s, slot);
          if (!piece) { notes.push(slotLabel(slot) + ' was empty.'); continue; }
          var have = byS[piece.serial];
          if (have && have.set === BLOOD_LORD) continue; // already tagged
          // Tagged with another set: leave it, Undo could not restore the old tag
          if (have) { notes.push(slotLabel(slot) + ' has another set tag, left as is.'); continue; }
          var saved = await window.LumiApi.saveTag(piece.serial, BLOOD_LORD);
          var tag = saved && saved.serial ? saved : {
            serial: piece.serial, set: BLOOD_LORD, note: null, updatedAt: new Date().toISOString()
          };
          tags = tags.filter(function (t) { return t.serial !== piece.serial; }).concat([tag]);
          added.push(piece.serial);
        }
      } catch (err) {
        error = err;
      }
      // Merge into the newest list, not the copy taken at the start: a background refresh or a sheet
      // edit may have replaced last.tags while the POSTs ran.
      if (added.length) {
        var newTags = tags.filter(function (t) { return added.indexOf(t.serial) !== -1; });
        await commitTags((last.tags || []).filter(function (t) {
          return added.indexOf(t.serial) === -1;
        }).concat(newTags));
      }
      busy = false;

      var text;
      if (error) {
        text = (added.length ? 'Tagged ' + added.length + ' before an error. ' : 'Not saved. ') + L.errorText(error);
      } else if (added.length) {
        text = 'Tagged ' + added.length + (added.length === 1 ? ' piece.' : ' pieces.');
      } else {
        text = 'All worn armor pieces are already tagged.';
      }
      if (notes.length) text += ' ' + notes.join(' ');
      if (added.length) {
        if (undo) clearTimeout(undo.timer);
        undo = { serials: added, text: text, timer: setTimeout(expireUndo, UNDO_MS) };
        text += ' Undo is available for 8 seconds.';
      }
      L.announce(text);
      redraw();
      if (undo) {
        var btn = wornBody.querySelector('.banner .btn');
        if (btn) btn.focus();
      }
    }

    function expireUndo() {
      undo = null;
      redraw();
    }

    // Removes the tags that tagAll added. Stops at the first failure and keeps the rest.
    async function undoTags() {
      if (!undo || busy) return;
      var u = undo;
      clearTimeout(u.timer);
      undo = null;
      busy = true;
      var tags = (last.tags || []).slice();
      var removed = 0;
      var error = null;
      try {
        for (var i = 0; i < u.serials.length; i++) {
          await window.LumiApi.deleteTag(u.serials[i]);
          tags = tags.filter(function (t) { return t.serial !== u.serials[i]; });
          removed++;
        }
      } catch (err) {
        error = err;
        // Keep Undo available for the tags that were not removed, so it can be tried again
        var left = u.serials.slice(removed);
        undo = { serials: left, text: u.text, timer: setTimeout(expireUndo, UNDO_MS) };
      }
      // Remove only what was deleted, from the newest list (see tagAll)
      var gone = u.serials.slice(0, removed);
      await commitTags((last.tags || []).filter(function (t) { return gone.indexOf(t.serial) === -1; }));
      busy = false;
      L.announce(error
        ? 'Undo stopped after ' + removed + ' tags: ' + L.errorText(error)
        : 'Undone: ' + removed + (removed === 1 ? ' tag' : ' tags') + ' removed.');
      redraw();
    }

    // Saves the tag list locally and tells any network refresh that started earlier to keep this copy.
    async function commitTags(tags) {
      await window.LumiStore.set('tags', tags);
      L.state.tagsVersion += 1;
      last.tags = tags;
    }

    // Called by the gear sheet after a Blood Lord toggle.
    function onTagChange(newTags) {
      if (!last) return;
      last.tags = newTags;
      redraw();
    }

    function checkRow(r) {
      return el('li', { class: 'check is-' + r.status }, [
        window.Lumi.statusIcon(r.status, 28),
        el('div', {}, [
          el('p', { class: 'check-title' }, [
            el('span', { class: 'sr-only', text: WORD[r.status] + ': ' }),
            r.title
          ]),
          el('p', { class: 'check-reason', text: r.reason })
        ])
      ]);
    }

    // Tags whose serial no longer exists. Only checked once both jobs' snapshots are known.
    function orphanNotice(data) {
      var allKnown = JOBS.every(function (j) { return data.snapshots && data.snapshots[j]; });
      if (!allKnown) return null;
      var orphans = window.BuildCheck.orphanTags(data.tags, JOBS.map(function (j) { return data.snapshots[j]; }));
      if (!orphans.length) return null;
      var n = orphans.length;
      var serials = orphans.map(function (t) { return t.serial; }).join(', ');
      return el('div', { class: 'banner', role: 'note' }, [
        el('span', { class: 'info', 'aria-hidden': 'true', text: '!' }),
        el('p', null, [
          n + (n > 1 ? ' tags have' : ' tag has') + ' no gear in your saved snapshots: ',
          el('span', { class: 'mono', text: serials }),
          '. A fusion or tier-up may have changed the serial. Re-tag the new piece.'
        ])
      ]);
    }

    // ---- Search pane ----
    function selectField(id, labelText, options, onChange) {
      var sel = el('select', { id: id, 'aria-label': labelText });
      options.forEach(function (o) { sel.appendChild(el('option', { value: o[0], text: o[1] })); });
      sel.addEventListener('change', onChange);
      var wrap = el('div', { class: 'field' }, [el('label', { class: 'small muted', 'for': id, text: labelText }), sel]);
      return { select: sel, wrap: wrap };
    }

    // Typing waits 150 ms; the list re-renders, the controls never do.
    function onTyping() {
      clearTimeout(debounceTimer);
      debounceTimer = setTimeout(onFilter, 150);
    }

    function onFilter() {
      query.text = qInput.value;
      query.slot = slotSel.select.value;
      query.tier = tierSel.select.value;
      query.location = whereSel.select.value;
      query.stat = statSel.select.value;
      limit = PAGE;
      renderBest();
      renderList();
    }

    // Shows the 'N results' count in #live, 500 ms after the last change.
    function announceCount(n) {
      clearTimeout(countTimer);
      countTimer = setTimeout(function () {
        L.announce(n + (n === 1 ? ' result' : ' results'));
      }, 500);
    }

    // Fills the sort options from the stats in the snapshot (ATK and DEF always offered). Rebuilt only when the set changes.
    function fillStats(s) {
      var seen = { atk: true, def: true };
      allPieces(s).forEach(function (p) {
        Object.keys(p.bonuses || {}).forEach(function (k) {
          if (typeof p.bonuses[k] === 'number') seen[k] = true;
        });
      });
      var keys = ['atk', 'def'].concat(Object.keys(seen).filter(function (k) { return k !== 'atk' && k !== 'def'; }).sort());
      var key = keys.join(',');
      if (key === statKeysKey) return;
      statKeysKey = key;
      statSel.select.textContent = '';
      keys.forEach(function (k) { statSel.select.appendChild(el('option', { value: k, text: k.toUpperCase() })); });
      statSel.select.value = keys.indexOf(query.stat) === -1 ? 'atk' : query.stat;
      query.stat = statSel.select.value;
    }

    function drawSearch() {
      searchTop.textContent = '';
      bestBox.textContent = '';
      emptyBox.textContent = '';
      listEl.textContent = '';
      countEl.textContent = '';
      moreBtn.hidden = true;
      if (!last) {
        // Loading: six rows of result height.
        for (var i = 0; i < 6; i++) listEl.appendChild(el('li', null, [el('div', { class: 'skel', style: 'height:64px' })]));
        return;
      }
      if (last.needToken) { searchTop.appendChild(L.tokenCard()); return; }
      if (!last.snapshot) {
        searchTop.appendChild(el('section', { class: 'card' }, [
          el('p', { text: 'No saved gear for ' + jobName(L.state.job) + ' yet. Search works once it is saved.' })
        ]));
        return;
      }
      var notice = L.errorNotice(last.error);
      if (notice) searchTop.appendChild(notice);
      fillStats(last.snapshot);
      renderBest();
      renderList();
    }

    // Best spare per slot: upgrades as rows, slots where worn already wins as one muted line.
    function renderBest() {
      bestBox.textContent = '';
      if (!last || !last.snapshot) return;
      var stat = query.stat;
      var rows = GS.bestSpare(last.snapshot, stat);
      var upgrades = rows.filter(function (r) { return r.best && r.delta > 0; });
      var wornWins = rows.filter(function (r) { return r.best && r.worn && r.delta <= 0; })
        .map(function (r) { return slotLabel(r.slot).toLowerCase(); });
      bestBox.appendChild(el('div', { class: 'sec-head' }, [
        el('h2', { text: 'Best spare per slot' }),
        el('span', { class: 'muted small', text: 'bonus only, refine ignored' })
      ]));
      if (!upgrades.length && !wornWins.length) {
        bestBox.appendChild(el('p', {
          class: 'muted small',
          text: (last.snapshot.inventoryGear || []).length
            ? 'No spare beats your worn gear on ' + stat.toUpperCase() + '.'
            : 'Nothing in bag or storage.'
        }));
        return;
      }
      upgrades.forEach(function (r) {
        var worn = r.worn
          ? r.worn.name + ' (' + stat.toUpperCase() + ' ' + bonus(r.worn, stat) + ')'
          : 'empty slot';
        bestBox.appendChild(el('ul', { class: 'res-list' }, [el('li', null, [
          el('button', {
            type: 'button', class: 'res res--best',
            on: { click: function (e) { openPiece(e.currentTarget, r.best); } }
          }, [
            el('span', { class: 'res-name', text: r.best.name + (r.best.refine > 0 ? ' +' + r.best.refine : '') }),
            el('span', { class: 'res-meta', text: slotLabel(r.slot) + ' · vs worn ' + worn }),
            el('span', { class: 'res-val delta delta--up', text: '▲ ' + signed(r.delta) + ' ' + stat.toUpperCase() })
          ])
        ])]));
      });
      if (wornWins.length) {
        bestBox.appendChild(el('p', { class: 'muted small', text: 'Worn is best: ' + wornWins.join(', ') + '.' }));
      }
    }

    // Results: filtered, sorted by the chosen stat, first `limit` rows. Counts go to #live after a pause.
    function renderList() {
      listEl.textContent = '';
      emptyBox.textContent = '';
      if (!last || !last.snapshot) return;
      var s = last.snapshot;
      var list = GS.sortByStat(GS.filter(allPieces(s), query), query.stat);
      var shown = list.slice(0, limit);
      shown.forEach(function (p) { listEl.appendChild(el('li', null, [resultButton(p)])); });
      countEl.textContent = list.length + (list.length === 1 ? ' result' : ' results');
      announceCount(list.length);

      if (!list.length) {
        var filtersOn = query.text.trim() !== '' || query.slot !== 'all' || query.tier !== 'all' || query.location !== 'all';
        if (!filtersOn && !(s.inventoryGear || []).length) {
          emptyBox.appendChild(el('p', { class: 'muted', text: 'Nothing in bag or storage.' }));
        } else {
          emptyBox.appendChild(el('div', { class: 'card' }, [
            el('p', { text: 'No gear matches.' }),
            el('button', { type: 'button', class: 'btn btn--block', text: 'Clear filters', on: { click: clearFilters } })
          ]));
        }
      }
      var more = list.length - shown.length;
      moreBtn.hidden = more <= 0;
      moreBtn.textContent = 'Show ' + Math.min(PAGE, more) + ' more';
    }

    function resultButton(p) {
      var meta = [
        slotLabel(p.slot),
        p.tier ? 'Tier ' + (ROMAN[p.tier] || p.tier) : null,
        WHERE_LABEL[whereOf(p)] || whereOf(p)
      ].filter(Boolean).join(' · ');
      return el('button', {
        type: 'button', class: 'res',
        on: { click: function (e) { openPiece(e.currentTarget, p); } }
      }, [
        el('span', { class: 'res-name', text: p.name }),
        el('span', { class: 'res-meta', text: meta }),
        el('span', { class: 'res-val', text: String(bonus(p, query.stat)) })
      ]);
    }

    // Appends the next page and moves focus to its first new row.
    function showMore() {
      var before = listEl.children.length;
      limit += PAGE;
      renderList();
      var first = listEl.children[before];
      if (first && first.firstChild) first.firstChild.focus();
    }

    function clearFilters() {
      qInput.value = '';
      slotSel.select.value = 'all';
      tierSel.select.value = 'all';
      whereSel.select.value = 'all';
      onFilter();
      qInput.focus();
    }

    function openPiece(opener, piece) {
      window.LumiGearSheet.open(opener, piece, {
        tags: last ? (last.tags || []) : [],
        onChange: onTagChange
      });
    }

    // ---- start ----
    setView(view);
    drawWorn();
    drawSearch();
    L.load(L.state.job, show);
  }

  window.LumiViews.gear = render;
})();
