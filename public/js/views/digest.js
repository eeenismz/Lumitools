/* Discord Digest screen: the items the scheduled digest job saved, grouped by Thailand day, newest first. Each item shows
   its channel chip, author and time, 1-3 bullets, the build badge (the matches the server found when the item was saved),
   tag chips, and an "Open in Discord" link (only for https links). Filter: All / Kensei / Iron Fist / Build.
   Data: Lumi.loadDigest (cache first, so it reads offline). Registered as window.LumiViews.digest(root).
   window.LumiDigest is shared with Home (the Digest card). The app never talks to Discord: it only shows what was saved. */
(function () {
  'use strict';
  window.LumiViews = window.LumiViews || {};

  var TZ = 'Asia/Bangkok';
  var DAY_MS = 24 * 60 * 60 * 1000;
  var CHANNEL_LABELS = { kensei: 'Kensei', ironfist: 'Iron Fist' };
  var FILTERS = [['all', 'All'], ['kensei', 'Kensei'], ['ironfist', 'Iron Fist'], ['build', '⚡ Build']];
  var EMPTY_TEXT = 'No digest yet — items arrive from the scheduled digest job (see README)';
  // 'en-CA' prints a date as 2026-12-05, the key the day headings are grouped by (Thailand calendar day)
  var dayKeyFmt = new Intl.DateTimeFormat('en-CA', { timeZone: TZ, year: 'numeric', month: '2-digit', day: '2-digit' });

  function el() { return window.Lumi.el.apply(null, arguments); }

  // Thailand day key 'YYYY-MM-DD' for a UTC ISO time. 'unknown' for a time the browser cannot read.
  function dayKey(iso) {
    var t = Date.parse(iso);
    return isNaN(t) ? 'unknown' : dayKeyFmt.format(new Date(t));
  }

  // The newest item that affects the build (the list is newest first), or null.
  function newestBuild(items) {
    for (var i = 0; i < items.length; i++) {
      if (items[i].affectsBuild) return items[i];
    }
    return null;
  }

  // How many items were posted in the 24 hours before now.
  function recentCount(items, now) {
    return items.filter(function (it) {
      var t = Date.parse(it.postedAt);
      return !isNaN(t) && t > now - DAY_MS;
    }).length;
  }

  window.LumiDigest = { newestBuild: newestBuild, recentCount: recentCount };

  // True when the item is in the chosen filter ('all', a channel id, or 'build')
  function passes(item, filter) {
    if (filter === 'all') return true;
    if (filter === 'build') return item.affectsBuild === true;
    return item.channel === filter;
  }

  // One item as a card. Build items get the accent border (card--hint), so they stand out without relying on colour alone:
  // the badge text says it too.
  function itemNode(item) {
    var L = window.Lumi;
    var t = Date.parse(item.postedAt);
    var kids = [
      el('div', { class: 'row wrap' }, [
        el('span', { class: 'chip', text: CHANNEL_LABELS[item.channel] || item.channel }),
        el('p', { class: 'small muted', text: item.author + ' · ' + (isNaN(t) ? '—' : L.clock(t)) })
      ]),
      el('ul', null, item.summary.map(function (line) { return el('li', { text: line }); }))
    ];
    if (item.affectsBuild) {
      kids.push(el('p', { class: 'small' }, [
        el('span', { 'aria-hidden': 'true', text: '⚡ ' }),
        'Affects your build: ' + item.matched.join(', ')
      ]));
    }
    if (item.tags.length) {
      kids.push(el('p', { class: 'chips' }, item.tags.map(function (tag) { return el('span', { class: 'chip', text: tag }); })));
    }
    // Only an https link is shown as a link. The server already checks the prefix; this is the second check.
    if (item.link.indexOf('https://') === 0) {
      kids.push(el('a', { class: 'btn', href: item.link, target: '_blank', rel: 'noopener noreferrer' }, [
        'Open in Discord', el('span', { class: 'sr-only', text: ' (opens in a new tab)' })
      ]));
    }
    return el('article', { class: 'card stack' + (item.affectsBuild ? ' card--hint' : '') }, kids);
  }

  // Items grouped by Thailand day, keeping the order they came in (newest first). One heading per day.
  function dayGroups(items) {
    var groups = [];
    items.forEach(function (item) {
      var key = dayKey(item.postedAt);
      var last = groups[groups.length - 1];
      if (last && last.key === key) last.items.push(item);
      else groups.push({ key: key, items: [item] });
    });
    return groups.map(function (g) {
      var heading = g.key === 'unknown' ? 'Unknown day' : window.Lumi.dayLabel(g.key);
      return el('section', { class: 'stack', 'aria-labelledby': 'digest-day-' + g.key }, [
        el('h2', { class: 'eyebrow', id: 'digest-day-' + g.key, text: heading })
      ].concat(g.items.map(itemNode)));
    });
  }

  function render(root) {
    var L = window.Lumi;
    var data = null;    // last Lumi.loadDigest result
    var filter = 'all'; // the chosen filter segment

    var seg = el('div', { class: 'seg', role: 'radiogroup', 'aria-label': 'Show' });
    var buttons = {};
    FILTERS.forEach(function (f) {
      buttons[f[0]] = el('button', {
        type: 'button', role: 'radio', 'aria-checked': String(f[0] === filter), 'data-filter': f[0], text: f[1],
        on: { click: function () { setFilter(f[0]); } }
      });
      seg.appendChild(buttons[f[0]]);
    });
    // Built once and only the list below is redrawn, so the focused filter button keeps focus
    var listBox = el('div', { class: 'stack' });

    function setFilter(f) {
      filter = f;
      FILTERS.forEach(function (p) { buttons[p[0]].setAttribute('aria-checked', String(p[0] === f)); });
      draw();
    }

    function draw() {
      listBox.textContent = '';
      if (data && data.needToken) {
        listBox.appendChild(L.tokenCard());
        return;
      }
      var notice = data ? L.errorNotice(data.error) : null;
      if (notice) listBox.appendChild(notice);
      if (!data || !data.items) {
        // Nothing saved yet: a skeleton while the network loads, and nothing more if it failed
        if (!data || !data.error) listBox.appendChild(el('div', { class: 'skel', style: 'height:120px' }));
        return;
      }
      if (data.items.length === 0) {
        listBox.appendChild(el('section', { class: 'card' }, [el('p', { text: EMPTY_TEXT })]));
      } else {
        var items = data.items.filter(function (it) { return passes(it, filter); });
        if (items.length === 0) {
          listBox.appendChild(el('section', { class: 'card' }, [el('p', { text: 'Nothing in this filter yet.' })]));
        } else {
          dayGroups(items).forEach(function (g) { listBox.appendChild(g); });
        }
      }
      listBox.appendChild(el('p', { class: 'synced small muted', 'data-synced': String(data.savedAt || 0), text: '' }));
      L.refreshSynced();
    }

    function onData(d) {
      data = d;
      draw();
    }

    root.appendChild(el('a', { class: 'btn', href: '#home', text: '< Back to Home' }));
    root.appendChild(seg);
    root.appendChild(listBox);
    draw();
    L.loadDigest(onData);
  }

  window.LumiViews.digest = render;
})();
