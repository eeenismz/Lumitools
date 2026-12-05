/* Lumitools app shell (plain JS, no modules).
   window.Lumi holds the helpers the views share: DOM builder, status icons, Thailand-time formatting,
   the cache-first data loader, and the error notice/token card.
   Router: #home #gear #silver #goals #settings #digest (#character redirects to #gear). #digest is not a tab, so no tab is highlighted. The page h1 is the title and gets focus on route change.
   Also: offline banner, progress line, "Last synced" ticker, the one live region (#live),
   and the service worker registration (relative path, so it works in any subfolder). */
(function () {
  'use strict';

  var TITLES = { home: 'Lumitools', gear: 'Gear', silver: 'Silver', goals: 'Goals', settings: 'Settings', digest: 'Digest' };
  var JOBS = ['kensei', 'ironfist'];
  var TZ = 'Asia/Bangkok';        // all times are shown in Thailand time
  var STALE_MS = 60 * 60 * 1000;  // "Last synced" turns warn after 60 min
  var WINDOW_KEY = 'lumi.window'; // Silver window choice (24 or 72 hours), shared by Home and Silver

  // Readable names for the raw "how" ids the explorer sends. Unknown ids fall back to the id with _ -> space.
  var KIND_LABELS = {
    refine: 'Refine', reset: 'Reset', repair: 'Repair', npc_buy: 'NPC shop', revive: 'Revive',
    storage: 'Storage', shop: 'Shop', autoplay: 'Autoplay', affix_forge: 'Affix forge', fee: 'Fee',
    mail: 'Mail', trade: 'Trade'
  };

  // Shared state. job = the job selected on the Character screen (null = the game's current job).
  // tagsVersion goes up after every tag save (gear-sheet.js), so a network refresh that started before
  // the save can tell it must not overwrite the newer tags.
  var state = { route: 'home', job: null, status: null, syncedAt: null, offline: false, tagsVersion: 0 };

  // Glyphs drawn in the background colour on top of a coloured circle.
  var GLYPHS = {
    ok: 'M7.5 12.5 L10.5 15.5 L16.5 9',
    warn: 'M12 6.8 L17.6 16.4 H6.4 Z M12 10.2 V13.4 M12 14.8 V15.1',
    fail: 'M8.5 8.5 L15.5 15.5 M15.5 8.5 L8.5 15.5'
  };
  var SVG_NS = 'http://www.w3.org/2000/svg';

  function byId(id) { return document.getElementById(id); }

  // DOM builder. Strings become text nodes, never HTML, so API data cannot inject markup.
  // attrs: class, text, on:{event: fn}; true = boolean attribute; null/false/undefined = skipped.
  function el(tag, attrs, kids) {
    var node = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      var v = attrs[k];
      if (v === null || v === undefined || v === false) return;
      if (k === 'text') node.textContent = String(v);
      else if (k === 'class') node.className = v;
      else if (k === 'on') Object.keys(v).forEach(function (ev) { node.addEventListener(ev, v[ev]); });
      else if (v === true) node.setAttribute(k, '');
      else node.setAttribute(k, String(v));
    });
    (Array.isArray(kids) ? kids : [kids]).forEach(function add(k) {
      if (Array.isArray(k)) { k.forEach(add); return; }
      if (k === null || k === undefined || k === false) return;
      node.appendChild(typeof k === 'object' ? k : document.createTextNode(String(k)));
    });
    return node;
  }

  function svgNode(tag, attrs) {
    var node = document.createElementNS(SVG_NS, tag);
    Object.keys(attrs).forEach(function (k) { node.setAttribute(k, String(attrs[k])); });
    return node;
  }

  // Coloured circle with a glyph. The colour comes from the .sicon--<status> class,
  // and the words OK / Warning / Fail are always printed next to it, so colour is never the only signal.
  function statusIcon(status, size) {
    var s = svgNode('svg', {
      viewBox: '0 0 24 24', width: size, height: size, 'aria-hidden': 'true', focusable: 'false',
      'class': 'sicon sicon--' + status
    });
    s.appendChild(svgNode('circle', { cx: 12, cy: 12, r: 11 }));
    s.appendChild(svgNode('path', {
      d: GLYPHS[status], fill: 'none', 'stroke-width': 2.4, 'stroke-linecap': 'round', 'stroke-linejoin': 'round'
    }));
    return s;
  }

  // Time helpers. Thailand time (Asia/Bangkok) for every timestamp the user sees.
  var clockFmt = new Intl.DateTimeFormat('en-GB', { timeZone: TZ, hour: '2-digit', minute: '2-digit', hour12: false });
  var fullFmt = new Intl.DateTimeFormat('en-GB', {
    timeZone: TZ, day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', hour12: false
  });
  var dayFmt = new Intl.DateTimeFormat('en-GB', { timeZone: TZ, day: 'numeric', month: 'short' });

  function clock(ts) { return clockFmt.format(new Date(ts)); }
  function fullTime(ts) { return fullFmt.format(new Date(ts)) + ' Thailand time'; }

  // "12 Dec, 14:02" in Thailand time. Takes ms or a UTC ISO string from the server (converted once, here).
  function dayTime(ts) {
    var d = new Date(ts);
    return isNaN(d) ? '—' : fullFmt.format(d);
  }

  // "12 Dec" for a Thailand calendar day string 'YYYY-MM-DD' (noon Bangkok avoids any day-edge shift).
  function dayLabel(day) {
    var d = new Date(day + 'T12:00:00+07:00');
    return isNaN(d) ? day : dayFmt.format(d);
  }

  // Signed number with the real minus sign: "+1,200", "−300", "0". Never colour alone (callers add the class too).
  function signedNum(n) {
    n = Number(n || 0);
    if (n > 0) return '+' + n.toLocaleString('en-US');
    if (n < 0) return '−' + (-n).toLocaleString('en-US');
    return '0';
  }

  // Friendly name for a spend or receipt kind. hasOwnProperty so ids like "constructor" fall through.
  function kindLabel(how) {
    if (!how) return 'Other';
    return Object.prototype.hasOwnProperty.call(KIND_LABELS, how) ? KIND_LABELS[how] : String(how).replace(/_/g, ' ');
  }

  // Window choice (24 or 72 hours) saved on this device. Defaults to 24.
  function getWindow() {
    try { return Number(localStorage.getItem(WINDOW_KEY)) === 72 ? 72 : 24; } catch (e) { return 24; }
  }
  function setWindow(hours) {
    try { localStorage.setItem(WINDOW_KEY, String(hours)); } catch (e) { /* storage blocked: default 24 next time */ }
  }

  // Plain text for explorer-backed screens (Silver, Gear history). Same wording on every screen.
  function dataErrorText(err, what) {
    if (!err) return '';
    if (err.code === 'needs_explorer') return 'Needs real data (server is on mock).';
    if (err.kind === 'network') return 'You are offline.';
    if (err.kind === 'auth') return 'Token rejected. Check it in Settings.';
    if (err.kind === 'server') return 'Explorer not reachable, try again in a minute.';
    return 'Could not read ' + what + ' from the explorer.';
  }

  function ago(ts) {
    var mins = Math.floor((Date.now() - ts) / 60000);
    if (mins < 1) return 'just now';
    if (mins < 60) return mins + ' min ago';
    var hrs = Math.floor(mins / 60);
    if (hrs < 24) return hrs + ' h ago';
    return Math.floor(hrs / 24) + ' d ago';
  }

  function syncedText(ts) { return 'Last synced: ' + (ts ? ago(ts) : 'never'); }

  // Re-writes every [data-synced] element (its value is a ms timestamp, 0 = never). Runs on a timer.
  function refreshSynced() {
    document.querySelectorAll('[data-synced]').forEach(function (n) {
      var ts = Number(n.getAttribute('data-synced')) || 0;
      var old = ts > 0 && Date.now() - ts > STALE_MS;
      // Old data gets a word as well as the warn colour, so colour is not the only signal.
      n.textContent = syncedText(ts) + (old ? ' · Old data' : '');
      n.classList.toggle('is-stale', old);
    });
  }

  function num(n) { return Number(n || 0).toLocaleString('en-US'); }

  // Plain-language text for an API error (no secrets, no raw server internals).
  function errorText(err) {
    if (!err) return '';
    if (err.kind === 'network') return 'You are offline.';
    if (err.kind === 'auth') return 'Token rejected. Check it in Settings.';
    if (err.kind === 'server') return 'The server is not set up yet. Try again later.';
    return 'Request failed' + (err.status ? ' (HTTP ' + err.status + ')' : '') + '.';
  }

  // Banner for API errors the screens should show. Network errors are covered by the offline banner, so null.
  function errorNotice(err) {
    if (!err || err.kind === 'network') return null;
    return el('div', { class: 'banner banner--fail' }, [
      el('p', { text: errorText(err) }),
      err.kind === 'auth' ? el('a', { class: 'btn', href: '#settings', text: 'Settings' }) : null
    ]);
  }

  // Shown on Home and Character when no access token is saved.
  function tokenCard() {
    return el('section', { class: 'card' }, [
      el('h2', { text: 'Add your access token' }),
      el('p', { class: 'muted', text: 'Lumitools needs your access token to load your character and gear.' }),
      el('div', { class: 'stack' }, [el('a', { class: 'btn btn--primary btn--block', href: '#settings', text: 'Settings' })])
    ]);
  }

  // Counts the loads in flight, so an older load finishing cannot hide the progress bar of a newer one.
  var busyCount = 0;
  function setBusy(on) {
    busyCount = Math.max(0, busyCount + (on ? 1 : -1));
    byId('progress').hidden = busyCount === 0;
  }

  // Returns the tags to keep. If a tag was saved since this load started (tagsVersion changed), the saved copy
  // in IndexedDB is newer than the server reply, so use it instead.
  async function freshestTags(serverTags, startVersion) {
    if (state.tagsVersion === startVersion) return serverTags;
    return (await window.LumiStore.get('tags')) || serverTags;
  }

  function setOffline(on, syncedAt) {
    state.offline = !!on; // read by the gear sheet to disable tag saves
    byId('offline').hidden = !on;
    if (on) {
      byId('offline-text').textContent = syncedAt
        ? 'Offline: data from ' + clock(syncedAt)
        : 'Offline: no saved data yet';
    }
  }

  function announce(message) { byId('live').textContent = message; }

  // Reads everything the screens need from IndexedDB. Never touches the network.
  async function readCache(job) {
    var Store = window.LumiStore;
    var status = await Store.get('status');
    var want = job || (status && status.currentJob) || null;
    var snapshots = {};
    for (var i = 0; i < JOBS.length; i++) {
      snapshots[JOBS[i]] = await Store.get('snap:' + JOBS[i]);
    }
    return {
      status: status || null,
      job: want,
      snapshot: (want && snapshots[want]) || null,
      snapshots: snapshots,
      templates: (await Store.get('templates')) || [],
      tags: (await Store.get('tags')) || [],
      syncedAt: (await Store.get('syncedAt')) || null,
      source: 'cache',
      error: null,
      needToken: false
    };
  }

  // Shared loader. Calls onData(data) with what is in IndexedDB straight away (instant render, may be empty
  // on first run), then again after the network refresh. data = {status, job, snapshot, snapshots, templates,
  // tags, syncedAt, source: 'cache'|'network', error, needToken}.
  // job: a job id to show, or null for the game's current job.
  async function load(job, onData) {
    var api = window.LumiApi;
    var Store = window.LumiStore;
    var data = await readCache(job);
    data.needToken = !api.getToken();
    onData(data);

    if (data.needToken) return data;

    if (!navigator.onLine) {
      data.error = { kind: 'network' };
      setOffline(true, data.syncedAt);
      onData(data);
      return data;
    }

    setBusy(true);
    var tagsAt = state.tagsVersion; // tag saves that happen during this load are detected below
    try {
      var st = await api.status();
      var want = job || st.currentJob;
      // Both jobs' snapshots are fetched so the orphan-tag check can see every serial.
      var results = await Promise.all(JOBS.map(function (j) { return api.snapshot(j); }).concat([
        api.templates(),
        api.tags()
      ]));
      var snaps = {};
      JOBS.forEach(function (j, i) { snaps[j] = results[i]; });
      var templates = results[JOBS.length];
      var tags = await freshestTags(results[JOBS.length + 1], tagsAt);
      var now = Date.now();

      data = {
        status: st, job: want, snapshot: snaps[want] || null, snapshots: snaps,
        templates: templates, tags: tags, syncedAt: now, source: 'network', error: null, needToken: false
      };

      // Save for the next offline start. Store.set never throws (a failed write resolves to undefined),
      // so every write runs; the cache is best effort.
      await Store.set('status', st);
      for (var i = 0; i < JOBS.length; i++) await Store.set('snap:' + JOBS[i], snaps[JOBS[i]]);
      await Store.set('templates', templates);
      // Check again right before the tags write: a save during the writes above must not be overwritten.
      tags = await freshestTags(tags, tagsAt);
      data.tags = tags;
      await Store.set('tags', tags);
      await Store.set('syncedAt', now);

      state.status = st;
      state.syncedAt = now;
      setOffline(false);
      // A save may have finished while the writes ran: show the newest tags, not the server copy.
      data.tags = await freshestTags(data.tags, tagsAt);
      onData(data);
    } catch (err) {
      data.error = err;
      if (err.kind === 'network') setOffline(true, data.syncedAt);
      onData(data);
    } finally {
      setBusy(false);
    }
    return data;
  }

  // Silver reply for one window (24 or 72 hours). Cache first (IndexedDB key 'silver:<hours>', with the time it was
  // saved), then the network. onData(d) gets {hours, reply, savedAt, source, error, needToken}. reply is null until
  // something is cached or the network answers. Same shape as load(), so Home and Silver render offline.
  async function loadSilver(hours, onData) {
    var api = window.LumiApi;
    var Store = window.LumiStore;
    var cached = await Store.get('silver:' + hours);
    var d = {
      hours: hours, reply: cached ? cached.reply : null, savedAt: cached ? cached.savedAt : null,
      source: 'cache', error: null, needToken: !api.getToken()
    };
    onData(d);
    if (d.needToken) return d;

    if (!navigator.onLine) {
      d.error = { kind: 'network' };
      setOffline(true, d.savedAt);
      onData(d);
      return d;
    }

    setBusy(true);
    try {
      var reply = await api.silver(hours);
      var now = Date.now();
      // Store.set never throws: a failed write only means no offline copy next time.
      await Store.set('silver:' + hours, { reply: reply, savedAt: now });
      d = { hours: hours, reply: reply, savedAt: now, source: 'network', error: null, needToken: false };
      onData(d);
    } catch (err) {
      d.error = err;
      if (err.kind === 'network') setOffline(true, d.savedAt);
      onData(d);
    } finally {
      setBusy(false);
    }
    return d;
  }

  // Goal Coach list (route goals), the same pattern as loadSilver: cache first (IndexedDB 'goals', with the time it was
  // saved), then the network. onData(d) gets {goals, savedAt, source, error, needToken}; goals stays null until
  // something is cached or the network answers. networkOnly (after a save or delete) skips the cached copy, because
  // the list just changed and the cache is older than the change.
  async function loadGoals(onData, networkOnly) {
    var api = window.LumiApi;
    var Store = window.LumiStore;
    var cached = networkOnly ? null : await Store.get('goals');
    var d = {
      goals: cached ? cached.goals : null, savedAt: cached ? cached.savedAt : null,
      source: 'cache', error: null, needToken: !api.getToken()
    };
    if (!networkOnly) onData(d);
    if (d.needToken) {
      if (networkOnly) onData(d);
      return d;
    }

    if (!navigator.onLine) {
      d.error = { kind: 'network' };
      setOffline(true, d.savedAt);
      onData(d);
      return d;
    }

    setBusy(true);
    try {
      var goals = await api.goals();
      var now = Date.now();
      // Store.set never throws: a failed write only means no offline copy next time.
      await Store.set('goals', { goals: goals, savedAt: now });
      d = { goals: goals, savedAt: now, source: 'network', error: null, needToken: false };
      onData(d);
    } catch (err) {
      d.error = err;
      if (err.kind === 'network') setOffline(true, d.savedAt);
      onData(d);
    } finally {
      setBusy(false);
    }
    return d;
  }

  // Discord Digest list (route digest): the same pattern as loadGoals, cache first (IndexedDB 'digest', with the time it
  // was saved), then the network. onData(d) gets {items, savedAt, source, error, needToken}; items stays null until
  // something is cached or the network answers. The items are written by the scheduled digest job, not by the app.
  async function loadDigest(onData) {
    var api = window.LumiApi;
    var Store = window.LumiStore;
    var cached = await Store.get('digest');
    var d = {
      items: cached ? cached.items : null, savedAt: cached ? cached.savedAt : null,
      source: 'cache', error: null, needToken: !api.getToken()
    };
    onData(d);
    if (d.needToken) return d;

    if (!navigator.onLine) {
      d.error = { kind: 'network' };
      setOffline(true, d.savedAt);
      onData(d);
      return d;
    }

    setBusy(true);
    try {
      var items = await api.digest();
      var now = Date.now();
      // Store.set never throws: a failed write only means no offline copy next time.
      await Store.set('digest', { items: items, savedAt: now });
      d = { items: items, savedAt: now, source: 'network', error: null, needToken: false };
      onData(d);
    } catch (err) {
      d.error = err;
      if (err.kind === 'network') setOffline(true, d.savedAt);
      onData(d);
    } finally {
      setBusy(false);
    }
    return d;
  }

  // Router. Replaces the view content and moves focus to the page h1 when asked.
  function mount(name, focus) {
    if (!TITLES[name]) name = 'home';
    state.route = name;
    document.querySelectorAll('.tabs a').forEach(function (a) {
      var on = a.getAttribute('href') === '#' + name;
      a.classList.toggle('is-active', on);
      if (on) a.setAttribute('aria-current', 'page');
      else a.removeAttribute('aria-current');
    });
    var title = byId('title');
    title.textContent = TITLES[name];
    var view = byId('view');
    view.textContent = '';
    window.LumiViews[name](view);
    if (focus) title.focus();
  }

  // Old bookmarks: #character was renamed #gear. Rewrite the hash without adding a history entry.
  function routeFromHash() {
    var name = (location.hash || '#home').slice(1);
    if (name === 'character') {
      name = 'gear';
      history.replaceState(null, '', '#gear');
    }
    return name;
  }

  window.Lumi = {
    el: el,
    svgNode: svgNode,
    statusIcon: statusIcon,
    clock: clock,
    fullTime: fullTime,
    dayTime: dayTime,
    dayLabel: dayLabel,
    signedNum: signedNum,
    kindLabel: kindLabel,
    getWindow: getWindow,
    setWindow: setWindow,
    ago: ago,
    syncedText: syncedText,
    refreshSynced: refreshSynced,
    num: num,
    errorText: errorText,
    dataErrorText: dataErrorText,
    errorNotice: errorNotice,
    tokenCard: tokenCard,
    setOffline: setOffline,
    setBusy: setBusy,
    announce: announce,
    load: load,
    loadSilver: loadSilver,
    loadGoals: loadGoals,
    loadDigest: loadDigest,
    mount: mount,
    state: state
  };

  function init() {
    window.addEventListener('hashchange', function () { mount(routeFromHash(), true); });
    window.addEventListener('offline', function () {
      setOffline(true, state.syncedAt);
      announce('You are offline. Showing saved data.');
    });
    window.addEventListener('online', function () {
      setOffline(false);
      announce('Back online. Refreshing.');
      mount(state.route, false);
    });
    setInterval(refreshSynced, 30000);
    mount(routeFromHash(), false);
    refreshSynced();

    if ('serviceWorker' in navigator) {
      window.addEventListener('load', function () {
        // Relative path: the worker and its scope follow the folder the app is served from.
        navigator.serviceWorker.register('./sw.js').catch(function (err) {
          console.warn('Service worker registration failed', err);
        });
      });
    }
  }

  init();
})();
