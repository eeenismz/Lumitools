/* Fetch wrapper for api/index.php. Sends the X-App-Token header from localStorage 'lumi.token'.
   Failures are thrown as Error objects with .kind:
     'network' (no connection / server unreachable), 'auth' (401), 'server' (500 or non-JSON reply),
     'http' (any other status). */
(function () {
  'use strict';

  var TOKEN_KEY = 'lumi.token';

  function getToken() {
    try { return localStorage.getItem(TOKEN_KEY) || ''; } catch (e) { return ''; }
  }

  function setToken(value) {
    try {
      if (value) localStorage.setItem(TOKEN_KEY, value);
      else localStorage.removeItem(TOKEN_KEY);
    } catch (e) { /* storage blocked: the token simply isn't kept */ }
  }

  function fail(kind, message, status) {
    var err = new Error(message);
    err.kind = kind;
    if (status) err.status = status;
    return err;
  }

  // query is the part after "api/index.php?", e.g. 'route=snapshot&job=kensei'.
  // Relative URL on purpose: works at /workplaces/lumitools/public/ locally and at /apps/lumitools/ on the server.
  function request(query, options) {
    options = options || {};
    var headers = { 'X-App-Token': getToken(), 'Accept': 'application/json' };
    var init = { method: options.method || 'GET', headers: headers, cache: 'no-store' };
    if (options.body !== undefined) {
      headers['Content-Type'] = 'application/json';
      init.body = JSON.stringify(options.body);
    }
    return fetch('api/index.php?' + query, init)
      .catch(function () { throw fail('network', 'Network unavailable'); })
      .then(function (res) {
        return res.text().then(function (text) {
          var body = null;
          try { body = text ? JSON.parse(text) : null; } catch (e) { body = null; }
          if (res.ok) {
            // A 200 that isn't JSON means the PHP side isn't serving the API (for example a misconfigured host).
            if (body === null) throw fail('server', 'Unexpected reply from server', res.status);
            return body;
          }
          var kind = res.status === 401 ? 'auth' : (res.status === 500 ? 'server' : 'http');
          var err = fail(kind, (body && body.error) || ('HTTP ' + res.status), res.status);
          // Keep the server's code (for example needs_explorer on mock data) so screens can show a specific state.
          if (body && body.code) err.code = body.code;
          throw err;
        });
      });
  }

  window.LumiApi = {
    getToken: getToken,
    setToken: setToken,
    status: function () { return request('route=status'); },
    // Resolves null when the server has no data for that job yet (404): the explorer only shows the current job.
    snapshot: function (job) {
      return request('route=snapshot&job=' + encodeURIComponent(job)).catch(function (err) {
        if (err.status === 404) return null;
        throw err;
      });
    },
    // Explorer-backed routes. On mock data they fail with err.code === 'needs_explorer' (HTTP 409).
    gearInfo: function (serial) { return request('route=gear-info&serial=' + encodeURIComponent(serial)); },
    silver: function (hours) { return request('route=silver&hours=' + encodeURIComponent(hours)); },
    templates: function () { return request('route=templates'); },
    tags: function () { return request('route=tags'); },
    saveTag: function (serial, set, note) {
      var body = { serial: serial, set: set };
      if (note) body.note = note;
      return request('route=tags', { method: 'POST', body: body });
    },
    deleteTag: function (serial) {
      return request('route=tags&serial=' + encodeURIComponent(serial), { method: 'DELETE' });
    },
    // Goal Coach. goals() is the list with progress and estimates; saveGoal() creates a goal, or edits one when
    // the body has an id; both resolve the saved goal. Refine rates: an object of level => percent.
    goals: function () { return request('route=goals'); },
    saveGoal: function (goal) { return request('route=goals', { method: 'POST', body: goal }); },
    deleteGoal: function (id) {
      return request('route=goals&id=' + encodeURIComponent(id), { method: 'DELETE' });
    },
    // Discord Digest: the items the scheduled digest job posted, newest first (server default: 14 days).
    digest: function () { return request('route=digest'); },
    // Settings: every saved item as one object (tags, templates, goals, refine rates, Silver days, Digest items).
    exportData: function () { return request('route=export'); },
    refineRates: function () { return request('route=refine-rates'); },
    saveRefineRates: function (rates) { return request('route=refine-rates', { method: 'POST', body: rates }); }
  };
})();
