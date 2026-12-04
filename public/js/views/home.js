/* Home screen: character card, "Last synced" line, Build Check score for the current job.
   Registered as window.LumiViews.home(root). Data comes from window.Lumi.load (cache first, then network). */
(function () {
  'use strict';
  window.LumiViews = window.LumiViews || {};

  function el() { return window.Lumi.el.apply(null, arguments); }

  function render(root) {
    var body = el('div', { class: 'stack' });
    root.appendChild(body);
    window.Lumi.load(null, function (data) { draw(body, data); });
  }

  function draw(body, data) {
    body.textContent = '';
    var notice = window.Lumi.errorNotice(data.error);
    if (notice) body.appendChild(notice);
    if (data.needToken) body.appendChild(window.Lumi.tokenCard());
    if (!data.snapshot) {
      if (!data.needToken) {
        body.appendChild(el('section', { class: 'card' }, [
          el('p', { text: 'No saved data yet. Connect once to load your character.' })
        ]));
      }
      return;
    }
    body.appendChild(charCard(data));
    body.appendChild(buildCard(data));
  }

  // Character summary. Name, job and levels, online state, Silver, area, last sync.
  function charCard(data) {
    var s = data.snapshot;
    var L = window.Lumi;
    var ts = data.syncedAt || 0;
    var jobLabel = window.BuildCheck.jobName(s.job);
    return el('section', { class: 'card', 'aria-labelledby': 'home-char' }, [
      el('div', { class: 'char-head' }, [
        el('span', { class: 'avatar', 'aria-hidden': 'true', text: (s.name || '?').charAt(0).toUpperCase() }),
        el('div', { class: 'char-name' }, [
          el('h2', { id: 'home-char', text: s.name }),
          el('p', { class: 'muted small', text: jobLabel + '  ·  Base ' + s.baseLevel + ' / Job ' + s.jobLevel })
        ]),
        el('span', { class: 'status ' + (s.online ? 'status--ok' : 'status--muted') }, [
          el('span', { class: 'dot', 'aria-hidden': 'true' }),
          s.online ? 'Online' : 'Offline'
        ])
      ]),
      el('div', { class: 'row silver wrap' }, [
        el('span', { class: 'mono', text: 'Silver ' + L.num(s.silver) }),
        // the explorer does not report the map, so area is null with real data
        s.area ? el('span', { class: 'muted small', text: s.area }) : null
      ]),
      el('p', {
        class: 'synced small muted',
        'data-synced': String(ts),
        title: ts ? L.fullTime(ts) : null,
        text: L.syncedText(ts)
      })
    ]);
  }

  // Build Check card for the current job: score, one status icon per rule, link to Character.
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
        ? el('a', { class: 'btn btn--primary btn--block', href: '#character', text: 'Open Character' })
        : el('p', { class: 'muted small', text: 'No build template for this job yet.' })
    ]);
  }

  window.LumiViews.home = render;
})();
