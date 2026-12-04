/* Silver screen: where silver went (spend by kind), what you earned (farm estimate), between-player transfers,
   receipts and a daily farm trend. Data: Lumi.loadSilver (cached per window in IndexedDB, so it works offline).
   Registered as window.LumiViews.silver(root). Also exposes window.LumiSilver, the shared pieces Home uses.
   Money: spend is printed as a magnitude with a minus sign; farm, net and receipts use the signed value from the server. */
(function () {
  'use strict';
  window.LumiViews = window.LumiViews || {};

  var TOP_KINDS = 5;        // spend rows before the "Other" row
  var RECEIPT_PAGE = 20;    // newest receipts shown before "Show all"
  var TREND_RANGES = [7, 14, 30];
  var COLLECTING = 'Collecting history — check back in 24 h';
  var FARM_NOTE = 'Farm income ≈ (silver now − silver at start) + paid to game + sent − received. ' +
    'The explorer cannot see monster, quest or NPC-sale income, so this is an estimate.';

  function el() { return window.Lumi.el.apply(null, arguments); }
  function num(n) { return window.Lumi.num(Math.abs(Number(n) || 0)); }
  function isNum(v) { return typeof v === 'number' && !isNaN(v); }

  // Window switch (24h | 72h). Built once by the view so the focused button survives redraws.
  // Returns {node, mark(hours)}.
  function windowSeg(onPick) {
    var buttons = {};
    var node = el('div', { class: 'seg', role: 'radiogroup', 'aria-label': 'Hours' });
    [24, 72].forEach(function (h) {
      buttons[h] = el('button', {
        type: 'button', role: 'radio', 'aria-checked': 'false', 'data-hours': h, text: h + 'h',
        on: { click: function () { onPick(h); } }
      });
      node.appendChild(buttons[h]);
    });
    return {
      node: node,
      mark: function (hours) {
        [24, 72].forEach(function (h) { buttons[h].setAttribute('aria-checked', String(h === hours)); });
      }
    };
  }

  // Net line for the window. null net = no Silver point near the window start yet.
  function netNodes(reply, hours) {
    var L = window.Lumi;
    if (!isNum(reply.net)) return [el('p', { class: 'stat-note', text: COLLECTING })];
    var n = reply.net;
    var prefix = n < 0 ? 'net loss ' : (n > 0 ? 'net gain ' : 'net change ');
    var nodes = [el('p', { class: 'stat-num ' + (n < 0 ? 'num-neg' : 'num-pos') }, [
      el('span', { class: 'sr-only', text: prefix }),
      L.signedNum(n)
    ])];
    // Window too young: say how much data the net is based on.
    var start = Date.parse(reply.startAt);
    if (!isNaN(start)) {
      var soFar = Math.max(0, Math.floor((Date.now() - start) / 3600000));
      if (soFar < hours - 1) nodes.push(el('p', { class: 'stat-note', text: 'Based on ' + soFar + 'h of data so far' }));
    }
    return nodes;
  }

  // Farm line with the formula in a details element. Always labelled as an estimate (≈).
  // null when there is no farm figure yet: farm needs the net, and netNodes already says "Collecting history".
  function farmNode(reply) {
    if (!isNum(reply.farm)) return null;
    return el('p', { class: 'stat-note' }, [
      'Farm income ≈ ' + window.Lumi.signedNum(reply.farm),
      el('details', {}, [
        el('summary', { text: 'How is this worked out?' }),
        el('p', { class: 'small muted', text: FARM_NOTE })
      ])
    ]);
  }

  // Spend split: top kinds (biggest first, as the server sends them) plus one "Other" row for the rest.
  // Shares are of the total spend in the window.
  function spendRows(reply) {
    var L = window.Lumi;
    var kinds = reply.byKind || [];
    var total = 0;
    kinds.forEach(function (k) { total += Math.abs(Number(k.silver) || 0); });
    function share(silver) { return total ? Math.round(Math.abs(silver) / total * 100) : 0; }
    var rows = kinds.slice(0, TOP_KINDS).map(function (k) {
      var s = Math.abs(Number(k.silver) || 0);
      return { label: L.kindLabel(k.how), silver: s, count: k.count || 0, pct: share(s) };
    });
    var rest = kinds.slice(TOP_KINDS);
    if (rest.length) {
      var rs = 0;
      var rc = 0;
      rest.forEach(function (k) { rs += Math.abs(Number(k.silver) || 0); rc += k.count || 0; });
      rows.push({ label: 'Other ' + rest.length + (rest.length === 1 ? ' kind' : ' kinds'), silver: rs, count: rc, pct: share(rs) });
    }
    return { total: total, rows: rows };
  }

  // Refine cost per attempt (server value, null if unknown) and the attempt count in the window.
  function refineStats(reply) {
    var refine = (reply.byKind || []).filter(function (k) { return k.how === 'refine'; })[0];
    return {
      perTry: isNum(reply.refinePerAttempt) ? reply.refinePerAttempt : null,
      attempts: refine ? (refine.count || 0) : 0
    };
  }

  // Notice for a Silver load that failed. Returns a node or null (null = nothing extra to say).
  // Offline with a cached reply is covered by the offline banner; without one we say so here.
  function notice(d, retry) {
    if (!d || !d.error) return null;
    var err = d.error;
    if (err.code === 'needs_explorer') {
      return el('section', { class: 'card' }, [el('p', { class: 'muted', text: 'Needs real data (server is on mock).' })]);
    }
    if (err.kind === 'network') {
      return d.reply ? null : el('p', { class: 'muted', text: d.hours + 'h needs a connection.' });
    }
    return el('div', { class: 'banner banner--fail' }, [
      el('p', { text: window.Lumi.dataErrorText(err, 'Silver') }),
      el('button', { type: 'button', class: 'btn', text: 'Try again', on: { click: retry } })
    ]);
  }

  // Shared with Home: exported for home.js.
  window.LumiSilver = {
    windowSeg: windowSeg,
    netNodes: netNodes,
    farmNode: farmNode,
    spendRows: spendRows,
    refineStats: refineStats,
    notice: notice
  };

  // One spend row: label and silver, share and count, then a CSS bar (role=img with the percent).
  function spendRow(r) {
    return el('div', { class: 'spend-row' }, [
      el('span', { class: 'label', text: r.label }),
      el('span', { class: 'mono', text: num(r.silver) }),
      el('span', { class: 'spend-meta', text: r.pct + '% · ' + r.count + ' times' }),
      el('div', { class: 'bar', role: 'img', 'aria-label': r.label + ' ' + r.pct + ' percent of spending' }, [
        el('i', { style: 'width:' + r.pct + '%' })
      ])
    ]);
  }

  // One receipt: "Mail to Bob" (or "from"), muted line with time and item, signed silver on the right.
  function receiptRow(r) {
    var L = window.Lumi;
    var who = r.who ? (r.direction === 'out' ? ' to ' : ' from ') + r.who : '';
    var item = r.item ? r.item + ' x' + (r.quantity || 1) : '';
    var silver = Number(r.silver) || 0;
    var amount = silver === 0
      ? el('span', { class: 'muted small', text: 'no silver' })
      : el('span', { class: 'mono ' + (silver > 0 ? 'num-pos' : 'num-neg'), text: L.signedNum(silver) });
    return el('li', { class: 'receipt' }, [
      el('span', { text: L.kindLabel(r.how) + who }),
      amount,
      el('span', { class: 'spend-meta', text: [L.dayTime(r.at), item].filter(Boolean).join(' · ') })
    ]);
  }

  function render(root) {
    var L = window.Lumi;
    var hours = L.getWindow();
    var data = null;         // last loadSilver result for the window shown
    var rangeDays = 14;      // trend range; changes only when the user picks one
    var showAll = false;     // receipts: newest 20 until "Show all"
    var body = el('div', { class: 'stack' });

    var seg = windowSeg(function (h) { switchWindow(h); });
    seg.mark(hours);
    root.appendChild(seg.node);
    root.appendChild(body);

    function switchWindow(h) {
      hours = h;
      L.setWindow(h);
      seg.mark(h);
      data = null;
      drawBody();
      L.announce('Showing ' + h + ' hours');
      L.loadSilver(h, show);
    }

    function show(d) {
      if (d.hours !== hours) return; // answer for a window the user already left
      data = d;
      drawBody();
    }

    function retry() { L.loadSilver(hours, show); }

    // Redraws the whole body. focusSel (optional) is a selector to focus afterwards, so keyboard focus
    // stays on the control the user just pressed.
    function drawBody(focusSel) {
      body.textContent = '';
      if (!data) {
        body.appendChild(el('div', { class: 'skel', style: 'height:88px' }));
        body.appendChild(el('div', { class: 'skel', style: 'height:64px' }));
        return;
      }
      if (data.needToken) { body.appendChild(L.tokenCard()); return; }
      var reply = data.reply;
      if (!reply) {
        var n = notice(data, retry);
        if (n) body.appendChild(n);
        else body.appendChild(el('div', { class: 'skel', style: 'height:88px' }));
        return;
      }
      var err = notice(data, retry);
      if (err) body.appendChild(err);

      body.appendChild(statCard(reply));

      var spend = spendRows(reply);
      var moved = spend.total > 0 || (reply.receipts || []).length > 0;
      if (!moved) {
        var other = hours === 24 ? 72 : 24;
        body.appendChild(el('section', { class: 'card', role: 'note' }, [
          el('p', { text: 'No silver moved in the last ' + hours + 'h.' }),
          el('button', { type: 'button', class: 'btn btn--block', text: 'Try ' + other + 'h', 'data-hours': other, on: {
            click: function () { switchWindow(other); }
          } })
        ]));
      } else {
        body.appendChild(spendSection(spend));
        body.appendChild(transferSection(reply));
      }
      body.appendChild(trendSection(reply.days || []));
      body.appendChild(el('p', {
        class: 'synced small muted',
        'data-synced': String(Date.parse(reply.fetchedAt) || data.savedAt || 0),
        text: ''
      }));
      L.refreshSynced(); // fills the synced line in place from its data-synced time

      if (focusSel) {
        var target = body.querySelector(focusSel);
        if (target) target.focus();
      }
    }

    // Silver now, net and farm for the window.
    function statCard(reply) {
      return el('section', { class: 'stat stat--wide', 'aria-labelledby': 'silver-now' }, [
        el('p', { class: 'stat-label', id: 'silver-now', text: 'Silver now' }),
        el('p', { class: 'stat-num mono', text: L.num(reply.silverNow) }),
        el('p', { class: 'stat-label', text: 'Net, last ' + hours + 'h' })
      ].concat(netNodes(reply, hours), [farmNode(reply)]));
    }

    // Where it went: total spend, then one row per kind.
    function spendSection(spend) {
      return el('section', { class: 'stack', 'aria-labelledby': 'silver-spend' }, [
        el('div', { class: 'sec-head' }, [
          el('h2', { id: 'silver-spend', text: 'Where it went' }),
          el('span', { class: 'mono small', text: '−' + num(spend.total) + ' total' })
        ]),
        el('div', {}, spend.rows.map(spendRow))
      ]);
    }

    // Sent and received totals, then the newest receipts.
    function transferSection(reply) {
      var receipts = (reply.receipts || []).slice().sort(function (a, b) {
        return Date.parse(b.at) - Date.parse(a.at);
      });
      var shown = showAll ? receipts : receipts.slice(0, RECEIPT_PAGE);
      var list = el('ul', { id: 'receipt-list', class: 'receipt-list', tabindex: '-1' }, shown.map(receiptRow));
      var more = receipts.length > RECEIPT_PAGE && !showAll
        ? el('button', {
          type: 'button', class: 'btn btn--block', text: 'Show all ' + receipts.length + ' receipts',
          on: { click: function () { showAll = true; drawBody('#receipt-list'); } }
        })
        : null;
      return el('section', { class: 'stack', 'aria-labelledby': 'silver-between' }, [
        el('h2', { id: 'silver-between', text: 'Between players' }),
        el('div', { class: 'stat-grid' }, [
          el('div', { class: 'stat' }, [
            el('p', { class: 'stat-label', text: 'Sent' }),
            el('p', { class: 'stat-num num-neg', text: '−' + num(reply.sent) })
          ]),
          el('div', { class: 'stat' }, [
            el('p', { class: 'stat-label', text: 'Received' }),
            el('p', { class: 'stat-num num-pos', text: '+' + num(reply.received) })
          ])
        ]),
        receipts.length
          ? list
          : el('p', { class: 'muted small', text: 'No transfers in this window.' }),
        more
      ]);
    }

    // Daily farm bars. Shown after 3 saved days; 7d / 14d / 30d picker only when there are more than 7 rows.
    function trendSection(days) {
      var box = el('section', { class: 'stack', 'aria-labelledby': 'silver-trend' });
      if (days.length < 3) {
        box.appendChild(el('h2', { id: 'silver-trend', text: 'Trend' }));
        box.appendChild(el('p', { class: 'muted small', text: 'Trend appears after 3 days of data. Day ' + days.length + ' of 3 saved.' }));
        return box;
      }
      var options = TREND_RANGES.filter(function (n) { return n === 7 || n <= days.length; });
      var range = options.indexOf(rangeDays) === -1 ? options[options.length - 1] : rangeDays;
      var shown = days.slice(-range);
      var withFarm = shown.filter(function (d) { return isNum(d.farm); });
      var maxAbs = 0;
      withFarm.forEach(function (d) { maxAbs = Math.max(maxAbs, Math.abs(d.farm)); });

      var head = [el('h2', { id: 'silver-trend', text: 'Last ' + shown.length + ' days' })];
      if (days.length > 7) {
        var rangeSeg = el('div', { class: 'seg', role: 'radiogroup', 'aria-label': 'Trend range' }, options.map(function (n) {
          return el('button', {
            type: 'button', role: 'radio', 'aria-checked': String(n === range), 'data-range': n, text: n + 'd',
            on: { click: function () { rangeDays = n; drawBody('[data-range="' + n + '"]'); } }
          });
        }));
        head.push(rangeSeg);
      }
      box.appendChild(el('div', { class: 'stack' }, head));

      // Bars: newest on the right. Days without a farm value are empty columns, labelled as such.
      var bars = shown.map(function (d) {
        var farm = isNum(d.farm) ? d.farm : null;
        var pct = farm === null || !maxAbs ? 2 : Math.max(2, Math.round(Math.abs(farm) / maxAbs * 100));
        return el('li', {
          class: farm !== null && farm < 0 ? 'neg' : null,
          style: '--h:' + pct + '%',
          'aria-label': L.dayLabel(d.day) + ': farm ' + (farm === null ? 'not known' : L.signedNum(farm))
        });
      });
      box.appendChild(el('ol', { class: 'trend' }, bars));
      box.appendChild(el('div', { class: 'trend-labels', 'aria-hidden': 'true' }, [
        el('span', { text: L.dayLabel(shown[0].day) }),
        el('span', { text: L.dayLabel(shown[shown.length - 1].day) })
      ]));
      // Text version of the chart, so the bars are not the only source.
      var total = 0;
      withFarm.forEach(function (d) { total += d.farm; });
      var best = withFarm.reduce(function (b, d) { return b === null || d.farm > b.farm ? d : b; }, null);
      box.appendChild(el('p', { class: 'small muted', text: best
        ? 'Best day ' + L.signedNum(best.farm) + ' on ' + L.dayLabel(best.day) + ', average ' +
          L.signedNum(Math.round(total / withFarm.length)) + '.'
        : 'No farm values in this range yet.' }));
      return box;
    }

    drawBody();
    L.loadSilver(hours, show);
  }

  window.LumiViews.silver = render;
})();
