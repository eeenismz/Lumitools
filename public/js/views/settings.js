/* Settings: access token (localStorage 'lumi.token', masked by default), read-only character name,
   data source status, "Clear cached data" with a confirm step, the refine success rates for Goal Coach,
   and "Export data" (one JSON file of everything saved).
   Registered as window.LumiViews.settings(root). The route moves focus to the h1, not the token input. */
(function () {
  'use strict';
  window.LumiViews = window.LumiViews || {};

  function el() { return window.Lumi.el.apply(null, arguments); }

  // Calendar day in Thailand time as YYYY-MM-DD (en-CA formats that way), for the export file name.
  var dayKeyFmt = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Bangkok', year: 'numeric', month: '2-digit', day: '2-digit' });

  function render(root) {
    var L = window.Lumi;
    var api = window.LumiApi;

    // Token field
    var input = el('input', {
      id: 'token', class: 'input', type: 'password', autocomplete: 'off', autocapitalize: 'off',
      spellcheck: 'false', 'aria-describedby': 'token-help'
    });
    input.value = api.getToken();

    var showBtn = el('button', {
      type: 'button', class: 'btn', 'aria-pressed': 'false', text: 'Show',
      on: {
        click: function () {
          var shown = input.type === 'text';
          input.type = shown ? 'password' : 'text';
          showBtn.textContent = shown ? 'Show' : 'Hide';
          showBtn.setAttribute('aria-pressed', String(!shown));
        }
      }
    });

    var tokenMsg = el('p', { id: 'token-msg', class: 'small muted', text: '' });

    // Character name and data source (filled by draw())
    var charVal = el('span', { class: 'mono', text: '—' });
    var srcDot = el('span', { class: 'dot', 'aria-hidden': 'true' });
    var srcText = el('span', { text: 'unknown' });
    var srcVal = el('span', { class: 'status status--muted' }, [srcDot, srcText]);

    // Clear cached data, with a confirm step
    var clearBtn = el('button', {
      type: 'button', class: 'btn btn--danger btn--block', text: 'Clear cached data',
      on: {
        click: function () {
          confirmBox.hidden = false;
          clearBtn.hidden = true;
          cancelBtn.focus();
        }
      }
    });
    var yesBtn = el('button', { type: 'button', class: 'btn btn--danger', text: 'Yes, clear', on: { click: clearCache } });
    var cancelBtn = el('button', {
      type: 'button', class: 'btn', text: 'Cancel',
      on: {
        click: function () {
          confirmBox.hidden = true;
          clearBtn.hidden = false;
          clearBtn.focus();
        }
      }
    });
    var confirmBox = el('div', { class: 'stack', hidden: true }, [
      el('p', { text: 'Remove saved gear, templates and tags from this device? Your token stays.' }),
      el('div', { class: 'input-row' }, [yesBtn, cancelBtn])
    ]);

    // Remove token: separate from Clear cached data. Same inline confirm pattern. Hidden when no token is saved.
    var removeBtn = el('button', {
      type: 'button', class: 'btn btn--danger btn--block', text: 'Remove token',
      on: {
        click: function () {
          removeConfirm.hidden = false;
          removeBtn.hidden = true;
          removeCancel.focus();
        }
      }
    });
    var removeYes = el('button', { type: 'button', class: 'btn btn--danger', text: 'Yes, remove', on: { click: removeToken } });
    var removeCancel = el('button', {
      type: 'button', class: 'btn', text: 'Cancel',
      on: {
        click: function () {
          removeConfirm.hidden = true;
          syncRemove();
          removeBtn.focus();
        }
      }
    });
    var removeConfirm = el('div', { class: 'stack', hidden: true }, [
      el('p', { text: 'Remove the token from this device? The app stops loading data until you add it again.' }),
      el('div', { class: 'input-row' }, [removeYes, removeCancel])
    ]);

    root.appendChild(el('section', { class: 'card stack', 'aria-labelledby': 'set-token' }, [
      el('h2', { id: 'set-token', text: 'Access token' }),
      el('div', { class: 'field' }, [
        el('label', { class: 'label', 'for': 'token', text: 'Token' }),
        el('div', { class: 'input-row' }, [input, showBtn]),
        el('p', { id: 'token-help', class: 'muted small', text: 'Stored only on this device.' })
      ]),
      el('button', { type: 'button', class: 'btn btn--primary btn--block', text: 'Save token', on: { click: save } }),
      removeBtn,
      removeConfirm,
      tokenMsg
    ]));

    // Default Silver window (24h or 72h): the same saved choice that Home and Silver use.
    var winSeg = window.LumiSilver.windowSeg(function (h) {
      L.setWindow(h);
      winSeg.mark(h);
      L.announce('Default window: ' + h + ' hours');
    });
    winSeg.mark(L.getWindow());
    // Read-only: how many days the server has saved (from the last cached Silver reply).
    var historyVal = el('p', { class: 'small muted', text: 'Server history: not loaded yet' });

    root.appendChild(el('section', { class: 'card', 'aria-labelledby': 'set-app' }, [
      el('h2', { id: 'set-app', text: 'Character and data' }),
      el('div', { class: 'kv' }, [
        el('div', {}, [
          el('span', { text: 'Character' }),
          el('p', { class: 'muted small', text: 'Set on the server.' })
        ]),
        charVal
      ]),
      el('div', { class: 'kv' }, [el('span', { text: 'Data source' }), srcVal]),
      el('div', { class: 'stack' }, [
        el('span', { text: 'Data window default' }),
        winSeg.node,
        historyVal
      ]),
      el('div', { class: 'stack' }, [clearBtn, confirmBox])
    ]));

    // Export: the whole saved set as one JSON file, downloaded to the device. Import is not available yet.
    var exportMsg = el('p', { class: 'small muted', text: '' });
    var exportBtn = el('button', { type: 'button', class: 'btn btn--block', text: 'Export data', on: { click: exportData } });
    root.appendChild(el('section', { class: 'card stack', 'aria-labelledby': 'set-export' }, [
      el('h2', { id: 'set-export', text: 'Export data' }),
      el('p', { class: 'muted small', text: 'Downloads your tags, templates, goals, refine rates, Silver days and Digest items as one JSON file. Tokens are never included. Import is not available yet.' }),
      exportBtn,
      exportMsg
    ]));

    // Fetches the export and saves it as lumitools-export-YYYY-MM-DD.json. A Blob URL plus a temporary link does the
    // download; the URL is revoked after a short delay, because some browsers still need it for the save.
    function exportData() {
      if (!navigator.onLine) {
        exportMsg.textContent = 'Offline: export needs a connection. Try again when you are back online.';
        L.announce(exportMsg.textContent);
        return;
      }
      exportBtn.disabled = true;
      exportMsg.textContent = 'Preparing the export…';
      api.exportData().then(function (data) {
        var name = 'lumitools-export-' + dayKeyFmt.format(new Date()) + '.json';
        var url = URL.createObjectURL(new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' }));
        var link = el('a', { href: url, download: name });
        document.body.appendChild(link);
        link.click();
        link.parentNode.removeChild(link);
        setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
        exportMsg.textContent = 'Export saved as ' + name + '.';
        L.announce('Data exported.');
        exportBtn.disabled = false;
      }, function (err) {
        exportMsg.textContent = 'Export failed. ' + L.errorText(err);
        L.announce(exportMsg.textContent);
        exportBtn.disabled = false;
      });
    }

    // Refine success rates for Goal Coach estimates: one box per level. The box +N is the percent chance to go from
    // +(N-1) to +N. Blank = unknown. The whole set is saved at once, so a blank box removes that level.
    var rateInputs = {};
    var rateMsg = el('p', { class: 'small muted', text: '' });
    var rateGrid = el('div', { class: 'rate-grid' });
    for (var lv = 1; lv <= 20; lv++) {
      rateInputs[lv] = el('input', {
        id: 'rate-' + lv, class: 'input', type: 'number', inputmode: 'decimal', min: '0.01', max: '100', step: 'any',
        autocomplete: 'off', 'aria-describedby': 'rates-help'
      });
      rateGrid.appendChild(el('div', { class: 'field' }, [el('label', { class: 'label', 'for': 'rate-' + lv, text: '+' + lv }), rateInputs[lv]]));
    }
    root.appendChild(el('section', { class: 'card stack', 'aria-labelledby': 'set-rates' }, [
      el('h2', { id: 'set-rates', text: 'Refine success rates' }),
      el('p', { id: 'rates-help', class: 'muted small', text: 'Used for the Goal Coach refine estimates. Enter the percent chance per attempt, as the game shows it. Blank = unknown.' }),
      rateGrid,
      el('button', { type: 'button', class: 'btn btn--primary btn--block', text: 'Save rates', on: { click: saveRates } }),
      rateMsg
    ]));

    // Fills the boxes from a rates object (level => percent). Missing levels are left blank.
    function fillRates(rates) {
      Object.keys(rateInputs).forEach(function (k) {
        var v = rates ? rates[k] : undefined;
        rateInputs[k].value = typeof v === 'number' ? String(v) : '';
      });
    }

    // Loads the saved rates. Only after the server answered (the token check), so offline keeps what is on screen.
    function loadRates() {
      api.refineRates().then(function (rates) {
        fillRates(rates);
        rateMsg.textContent = '';
      }).catch(function (err) {
        rateMsg.textContent = L.errorText(err);
      });
    }

    // Checks every box before saving: blank is fine, anything else must be a percent above 0 and up to 100.
    function saveRates() {
      var rates = {};
      var bad = null;
      Object.keys(rateInputs).forEach(function (k) {
        var v = rateInputs[k].value.trim();
        if (v === '') return;
        var n = Number(v);
        if (!isFinite(n) || n <= 0 || n > 100) {
          if (bad === null) bad = k;
          return;
        }
        rates[k] = n;
      });
      if (bad !== null) {
        rateMsg.textContent = 'Level +' + bad + ': enter a percent above 0 and up to 100, or leave it blank.';
        rateInputs[bad].focus();
        return;
      }
      if (!navigator.onLine) {
        rateMsg.textContent = 'Offline: rates can be saved when you are back online.';
        return;
      }
      api.saveRefineRates(rates).then(function (saved) {
        fillRates(saved);
        rateMsg.textContent = 'Rates saved.';
        L.announce('Refine rates saved.');
      }).catch(function (err) {
        var text = L.errorText(err);
        rateMsg.textContent = text;
        L.announce(text);
      });
    }

    // Days of server history: read from the cached Silver reply (72h first, then 24h; same rows).
    Promise.resolve(window.LumiStore.get('silver:72')).then(function (c) {
      return c && c.reply && c.reply.days ? c : window.LumiStore.get('silver:24');
    }).then(function (c) {
      var days = c && c.reply && c.reply.days ? c.reply.days.length : null;
      historyVal.textContent = days === null
        ? 'Server history: not loaded yet'
        : 'Server history: ' + days + (days === 1 ? ' day' : ' days') + ' saved';
    });

    // Shows Remove token only while a token is saved and no confirm step is open.
    function syncRemove() {
      removeBtn.hidden = !api.getToken() || !removeConfirm.hidden;
    }

    function removeToken() {
      api.setToken('');
      // Without the token the cached personal data (gear, Silver, goals, digest) must not stay readable offline
      if (window.LumiStore) window.LumiStore.clear();
      input.value = '';
      removeConfirm.hidden = true;
      tokenMsg.textContent = 'No token saved. Add one to load your character.';
      L.announce('Token removed.');
      syncRemove();
      // The Remove token button is hidden now. Focus the card heading, not the input: focusing an input
      // opens the iPhone keyboard and shifts the layout (see STACK.md)
      var heading = document.getElementById('set-token');
      heading.setAttribute('tabindex', '-1');
      heading.focus();
      check();
    }

    function save() {
      var value = input.value.trim();
      api.setToken(value);
      L.announce(value ? 'Token saved.' : 'Token cleared.');
      tokenMsg.textContent = value ? 'Checking the token…' : 'No token saved. Add one to load your character.';
      check();
    }

    function clearCache() {
      window.LumiStore.clear().then(function () {
        L.state.syncedAt = null;
        confirmBox.hidden = true;
        clearBtn.hidden = false;
        clearBtn.focus();
        L.announce('Cached data cleared.');
        check();
      });
    }

    // Refreshes the character/source rows and reports the token check. Uses the shared loader.
    function check() {
      L.load(null, draw);
    }

    function draw(data) {
      syncRemove();
      var st = data.status;
      charVal.textContent = st && st.characterName ? st.characterName : '—';
      if (st && st.provider) {
        srcVal.className = 'status status--ok';
        srcText.textContent = st.provider;
      } else {
        srcVal.className = 'status status--muted';
        srcText.textContent = 'unknown';
      }
      if (data.needToken) {
        tokenMsg.textContent = 'No token saved. Add one to load your character.';
      } else if (data.error) {
        tokenMsg.textContent = L.errorText(data.error);
      } else if (data.source === 'network') {
        tokenMsg.textContent = 'Connected. Token accepted.';
      }
      // Rates load once the server has accepted the token
      if (data.needToken) {
        rateMsg.textContent = 'Add a token above to load and save rates.';
      } else if (data.source === 'network') {
        loadRates();
      } else if (!navigator.onLine) {
        rateMsg.textContent = 'Offline: rates load when you are back online.';
      }
    }

    check();
  }

  window.LumiViews.settings = render;
})();
