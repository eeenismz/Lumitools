/* Character screen: job switcher, mismatch banner, paper-doll gear grid, stat totals, Build Check list,
   orphan-tag notice. Tapping a worn slot opens the gear sheet (window.LumiGearSheet).
   Registered as window.LumiViews.character(root). */
(function () {
  'use strict';
  window.LumiViews = window.LumiViews || {};

  var JOBS = ['kensei', 'ironfist'];
  // Paper-doll order (3 columns). Keys match the API slot names.
  var SLOTS = ['head', 'face', 'mouth', 'sword', 'armor', 'shield', 'garment', 'shoes', 'ammo', 'accessory1', 'accessory2'];
  var SLOT_LABELS = { sword: 'Weapon', accessory1: 'Acc. 1', accessory2: 'Acc. 2' };
  var WORD = { ok: 'OK', warn: 'Warning', fail: 'Fail' };
  var BLOOD_LORD = 'Blood Lord';

  function el() { return window.Lumi.el.apply(null, arguments); }
  function jobName(job) { return window.BuildCheck.jobName(job); }

  function render(root) {
    var L = window.Lumi;
    var last = null; // last data drawn, reused when a tag changes so no network call is needed

    // Job switcher: built once so the focused button survives redraws.
    var buttons = {};
    var segWrap = el('div', { class: 'seg', role: 'radiogroup', 'aria-label': 'Job' });
    JOBS.forEach(function (job) {
      buttons[job] = el('button', {
        type: 'button', role: 'radio', 'aria-checked': 'false', 'data-job': job,
        text: jobName(job), on: { click: function () { pick(job); } }
      });
      segWrap.appendChild(buttons[job]);
    });

    var body = el('div', { class: 'stack' });
    root.appendChild(segWrap);
    root.appendChild(body);

    function markSeg() {
      JOBS.forEach(function (j) {
        buttons[j].setAttribute('aria-checked', String(j === L.state.job));
      });
    }

    function pick(job) {
      L.state.job = job;
      markSeg();
      L.load(job, show);
    }

    function show(data) {
      if (!L.state.job) L.state.job = data.job;
      if (data.job !== L.state.job) return; // stale answer for a job the user already left
      last = data;
      markSeg();
      draw(body, data, onTagChange);
    }

    function onTagChange(newTags) {
      if (!last) return;
      last.tags = newTags;
      show(last);
    }

    markSeg();
    L.load(L.state.job, show);
  }

  function draw(body, data, onTagChange) {
    var L = window.Lumi;
    var job = L.state.job;
    body.textContent = '';

    var notice = L.errorNotice(data.error);
    if (notice) body.appendChild(notice);
    if (data.needToken) body.appendChild(L.tokenCard());

    var s = data.snapshot;
    if (!s) {
      if (!data.needToken) {
        body.appendChild(el('section', { class: 'card' }, [
          el('p', { text: 'No saved gear for ' + jobName(job) + ' yet. It appears after the game shows you on ' + jobName(job) + ' once.' })
        ]));
      }
      return;
    }

    // Game shows a different job than the one selected: say so, and check the saved gear anyway.
    var game = data.status && data.status.currentJob;
    if (game && game !== job) {
      body.appendChild(el('div', { class: 'banner', role: 'note' }, [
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
    var tagMap = Object.create(null);
    (data.tags || []).forEach(function (t) { tagMap[t.serial] = t; });
    var sheetOpts = { tags: data.tags || [], onChange: onTagChange };
    body.appendChild(el('div', { class: 'doll' }, SLOTS.map(function (slot) {
      return slotNode(slot, wornBySlot[slot] || null, tagMap, sheetOpts);
    })));

    // Stat totals from worn gear
    var totals = window.BuildCheck.statTotals(s);
    var totalKeys = Object.keys(totals);
    body.appendChild(el('section', { class: 'stack', 'aria-labelledby': 'char-stats' }, [
      el('h2', { id: 'char-stats', text: 'Stats' }),
      el('p', { class: 'muted small', text: 'Sum of worn gear bonuses' }),
      el('div', { class: 'chips' }, totalKeys.length
        ? totalKeys.map(function (k) { return el('span', { class: 'chip', text: k.toUpperCase() + ' ' + L.num(totals[k]) }); })
        : [el('span', { class: 'muted small', text: 'No bonuses on worn gear' })])
    ]));

    // Build Check list + orphan notice
    var tpl = (data.templates || []).filter(function (t) { return t.job === job; })[0];
    var results = window.BuildCheck.run(s, tpl, data.tags);
    body.appendChild(el('section', { class: 'stack', 'aria-labelledby': 'char-build' }, [
      el('h2', { id: 'char-build', text: 'Build Check' }),
      tpl
        ? el('ul', { class: 'checks' }, results.map(checkRow))
        : el('p', { class: 'muted', text: 'No build template for this job yet.' }),
      orphanNotice(data)
    ]));
  }

  // One paper-doll slot. Empty slots are not buttons; worn slots open the gear sheet.
  function slotNode(slot, piece, tagMap, opts) {
    var label = SLOT_LABELS[slot] || (slot.charAt(0).toUpperCase() + slot.slice(1));
    if (!piece) {
      return el('div', { class: 'slot is-empty', 'data-slot': slot }, [
        el('span', { class: 'slot-name', text: label }),
        el('span', { class: 'piece', text: 'empty' })
      ]);
    }
    var tag = tagMap[piece.serial];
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

  window.LumiViews.character = render;
})();
