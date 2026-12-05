/* Home: the insight dashboard. Silver net for the chosen window (24h | 72h), the top Silver leak (24h), refine cost, the top
   goal (Goal Coach), the Digest card (newest build-affecting tip), the upgrade hint (best DEF spare), Build Check score, last synced. Data: Lumi.load (character, cache first) and Lumi.loadSilver
   (Silver, cached per window). Registered as window.LumiViews.home(root). */
(function () {
  'use strict';
  window.LumiViews = window.LumiViews || {};

  var HINT_STAT = 'def';  // the upgrade hint compares DEF, as the design says
  var SLOT_LABELS = { sword: 'Weapon', accessory1: 'Acc. 1', accessory2: 'Acc. 2' };

  function el() { return window.Lumi.el.apply(null, arguments); }

  function render(root) {
    var L = window.Lumi;
    var snap = null;    // last Lumi.load result (character, templates, tags)
    var silver = null;  // last Lumi.loadSilver result for the window shown
    var goals = null;   // last Lumi.loadGoals result (the top goal card)
    var digest = null;  // last Lumi.loadDigest result (the Digest card)
    var hours = L.getWindow();
    var body = el('div', { class: 'stack' });

    // Window switch: built once, sits above the Silver tile so the focused button survives redraws.
    var seg = window.LumiSilver.windowSeg(function (h) { switchWindow(h); });
    seg.mark(hours);
    root.appendChild(seg.node);
    root.appendChild(body);

    function redraw() { draw(body, snap, silver, hours, retry, goals, digest); }

    function retry() { L.loadSilver(hours, onSilver); }

    function onSilver(d) {
      if (d.hours !== hours) return; // answer for a window the user already left
      silver = d;
      redraw();
    }

    function onGoals(d) {
      goals = d;
      redraw();
    }

    function onDigest(d) {
      digest = d;
      redraw();
    }

    function switchWindow(h) {
      hours = h;
      L.setWindow(h);
      seg.mark(h);
      silver = null;
      redraw();
      L.announce('Showing ' + h + ' hours');
      L.loadSilver(h, onSilver);
    }

    L.load(null, function (d) { snap = d; redraw(); });
    L.loadSilver(hours, onSilver);
    L.loadGoals(onGoals);
    L.loadDigest(onDigest);
  }

  function draw(body, snap, silver, hours, retry, goals, digest) {
    var L = window.Lumi;
    body.textContent = '';
    if (!snap) {
      // Three blocks of stat height, so nothing jumps when the numbers arrive.
      for (var i = 0; i < 3; i++) body.appendChild(el('div', { class: 'skel', style: 'height:88px' }));
      return;
    }
    if (snap.needToken) { body.appendChild(L.tokenCard()); return; }
    var notice = L.errorNotice(snap.error);
    if (notice) body.appendChild(notice);
    var s = snap.snapshot;
    if (!s) {
      body.appendChild(el('section', { class: 'card' }, [
        el('p', { text: 'No saved data yet. Connect once to load your character.' })
      ]));
      return;
    }

    body.appendChild(header(s));
    body.appendChild(silverCard(silver, hours, retry));
    body.appendChild(statGrid(s, silver));
    // The goals list loads on its own; the card waits for it (no skeleton, so nothing jumps when it arrives)
    if (goals && goals.goals) body.appendChild(goalCard(goals.goals));
    // The digest card waits for its list too (same pattern as the goal card)
    if (digest && digest.items) body.appendChild(digestCard(digest.items));
    body.appendChild(hintBlock(s));
    body.appendChild(buildCard(snap));
    body.appendChild(el('p', {
      class: 'synced small muted',
      'data-synced': String(snap.syncedAt || 0),
      text: L.syncedText(snap.syncedAt || 0)
    }));
  }

  // One muted line: name, job and levels, plus the online state.
  function header(s) {
    var L = window.Lumi;
    return el('div', { class: 'row wrap' }, [
      el('p', { class: 'muted small', text: s.name + ' · ' + window.BuildCheck.jobName(s.job) + ' ' + s.baseLevel + '/' + s.jobLevel }),
      el('span', { class: 'status ' + (s.online ? 'status--ok' : 'status--muted') }, [
        el('span', { class: 'dot', 'aria-hidden': 'true' }),
        s.online ? 'Online' : 'Offline'
      ])
    ]);
  }

  // Silver for the window: net (signed, with a visually hidden net gain/loss prefix), farm estimate,
  // and the biggest cost with its share bar.
  function silverCard(d, hours, retry) {
    var S = window.LumiSilver;
    var L = window.Lumi;
    var section = el('section', { class: 'stat stat--wide', 'aria-labelledby': 'home-silver' }, [
      el('p', { class: 'stat-label', id: 'home-silver', text: 'Silver, last ' + hours + 'h' })
    ]);
    var n = S.notice(d, retry);
    if (n) section.appendChild(n);
    if (!d || !d.reply) {
      if (!n) section.appendChild(el('div', { class: 'skel', style: 'height:64px' }));
      return section;
    }
    var reply = d.reply;
    S.netNodes(reply, hours).forEach(function (node) { section.appendChild(node); });
    var farm = S.farmNode(reply);
    if (farm) section.appendChild(farm);

    // Top leak only (the server sorts the list by ratio). Leaks are 24 h figures, so only the 24 h window shows them.
    var leak = (reply.leaks || [])[0];
    if (hours === 24 && leak) {
      section.appendChild(el('p', { class: 'stat-note' }, [
        'Leak: ' + S.leakText(leak) + ' ',
        el('a', { href: '#silver', text: 'See Silver >' })
      ]));
    }

    var spend = S.spendRows(reply);
    var top = spend.rows[0];
    if (top) {
      section.appendChild(el('p', { class: 'stat-note', text: 'Biggest cost: ' + top.label + ' ' + top.pct + '%' }));
      section.appendChild(el('div', { class: 'bar', role: 'img', 'aria-label': top.label + ' ' + top.pct + ' percent of spending' }, [
        el('i', { style: 'width:' + top.pct + '%' })
      ]));
    } else {
      section.appendChild(el('p', { class: 'stat-note', text: 'No silver moved in the last ' + hours + 'h.' }));
    }
    return section;
  }

  // Two tiles: refine cost (per attempt) and Silver now.
  function statGrid(s, d) {
    var L = window.Lumi;
    var S = window.LumiSilver;
    if (!d || !d.reply) {
      return el('div', { class: 'stat-grid' }, [
        el('div', { class: 'skel', style: 'height:88px' }),
        el('div', { class: 'skel', style: 'height:88px' })
      ]);
    }
    var reply = d.reply;
    var refine = S.refineStats(reply);
    var refineValue = refine.attempts === 0
      ? el('p', { class: 'stat-num muted', text: 'No refines' })
      : el('p', { class: 'stat-num mono', text: refine.perTry === null ? '—' : L.num(refine.perTry) + '/try' });
    return el('div', { class: 'stat-grid' }, [
      el('section', { class: 'stat', 'aria-label': 'Refine cost' }, [
        el('p', { class: 'stat-label', text: 'Refine cost in last ' + d.hours + 'h' }),
        refineValue,
        el('p', { class: 'stat-note', text: refine.attempts ? refine.attempts + ' attempts' : '' })
      ]),
      el('section', { class: 'stat', 'aria-label': 'Silver now' }, [
        el('p', { class: 'stat-label', text: 'Silver now' }),
        el('p', { class: 'stat-num mono', text: L.num(reply.silverNow) }),
        el('p', { class: 'stat-note', text: s.area || '' })
      ])
    ]);
  }

  // Top goal (see LumiGoals.top): title, progress bar with % text, the time line, and a link to the Goals screen.
  // With no goals yet it says so and links to Goals too.
  function goalCard(list) {
    var G = window.LumiGoals;
    var g = G.top(list);
    if (!g) {
      return el('section', { class: 'card', 'aria-labelledby': 'home-goal' }, [
        el('p', { class: 'eyebrow', text: 'Top goal' }),
        el('p', { id: 'home-goal', class: 'muted small', text: 'No goals yet.' }),
        el('a', { class: 'btn btn--block', href: '#goals', text: 'Set a goal >' })
      ]);
    }
    return el('section', { class: 'card stack', 'aria-labelledby': 'home-goal' }, [
      el('p', { class: 'eyebrow', text: 'Top goal' }),
      el('p', { id: 'home-goal', text: g.title }),
      el('div', { class: 'goal-bar' }, [
        el('div', { class: 'bar', 'aria-hidden': 'true' }, [
          el('i', { style: 'width:' + Math.round((typeof g.progress === 'number' ? g.progress : 0) * 100) + '%' })
        ]),
        el('p', { class: 'mono small', text: G.pctText(g.progress) })
      ]),
      el('p', { class: 'muted small', text: G.etaLine(g) || G.describe(g) }),
      el('a', { class: 'btn btn--block', href: '#goals', text: 'See Goals >' })
    ]);
  }

  // Digest card: the first bullet of the newest item that affects the build, or "No build-affecting tips" with the
  // count of items posted in the last 24 h. Links to the Digest screen.
  function digestCard(items) {
    var D = window.LumiDigest;
    var build = D.newestBuild(items);
    var lines;
    if (build) {
      lines = [
        el('p', { id: 'home-digest', text: build.summary[0] }),
        el('p', { class: 'muted small', text: 'Affects your build: ' + build.matched.join(', ') })
      ];
    } else {
      var recent = D.recentCount(items, Date.now());
      lines = [
        el('p', { id: 'home-digest', text: 'No build-affecting tips' }),
        el('p', { class: 'muted small', text: recent + (recent === 1 ? ' new item' : ' new items') + ' in the last 24h' })
      ];
    }
    return el('section', { class: 'card stack', 'aria-labelledby': 'home-digest' }, [
      el('p', { class: 'eyebrow', text: 'Digest' })
    ].concat(lines, [el('a', { class: 'btn btn--block', href: '#digest', text: 'Open Digest >' })]));
  }

  // Upgrade hint: the biggest DEF upgrade over worn gear, in the same slot-label and refine-chip style as the doll.
  function hintBlock(s) {
    var L = window.Lumi;
    var upgrades = window.GearSearch.bestSpare(s, HINT_STAT).filter(function (r) {
      return r.best && r.delta > 0;
    });
    if (!upgrades.length) {
      return el('p', { class: 'muted small', text: 'No spare beats your worn gear on ' + HINT_STAT.toUpperCase() + '.' });
    }
    upgrades.sort(function (a, b) { return b.delta - a.delta; });
    var r = upgrades[0];
    var label = SLOT_LABELS[r.slot] || (r.slot.charAt(0).toUpperCase() + r.slot.slice(1));
    return el('section', { class: 'card card--hint', 'aria-labelledby': 'home-hint' }, [
      el('p', { class: 'eyebrow', text: 'Upgrade hint' }),
      el('p', { id: 'home-hint' }, [
        label + ': ',
        el('strong', { class: 'mono', text: L.signedNum(r.delta) + ' ' + HINT_STAT.toUpperCase() }),
        ' vs worn'
      ]),
      el('p', { class: 'muted small' }, [
        r.best.refine > 0 ? el('span', { class: 'refine refine--inline', text: '+' + r.best.refine }) : null,
        ' ' + r.best.name
      ]),
      el('a', { class: 'btn btn--block', href: '#gear', text: 'See in Gear >' })
    ]);
  }

  // Build Check card for the current job: score, one status icon per rule, link to Gear.
  function buildCard(data) {
    var s = data.snapshot;
    var BC = window.BuildCheck;
    var tpl = (data.templates || []).filter(function (t) { return t.job === s.job; })[0];
    var results = BC.run(s, tpl, data.tags);
    var sc = BC.score(results);
    var level = sc.ok === sc.total && sc.total > 0 ? 'ok' : (sc.ok === 0 ? 'fail' : 'warn');
    return el('section', { class: 'card card--check', 'aria-labelledby': 'home-build' }, [
      el('p', { class: 'eyebrow', text: 'Build Check · ' + BC.jobName(s.job) }),
      el('h2', { id: 'home-build', class: 'sr-only', text: 'Build Check' }),
      el('div', { class: 'row' }, [
        el('p', { class: 'score score--' + level }, [
          sc.ok + '/' + sc.total,
          el('span', { class: 'sr-only', text: ' checks OK' })
        ]),
        el('div', { class: 'pips' }, results.map(function (r) {
          return window.Lumi.statusIcon(r.status, 24);
        }))
      ]),
      tpl
        ? el('a', { class: 'btn btn--primary btn--block', href: '#gear', text: 'Open Gear' })
        : el('p', { class: 'muted small', text: 'No build template for this job yet.' })
    ]);
  }

  window.LumiViews.home = render;
})();
