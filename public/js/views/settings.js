/* Settings: access token (localStorage 'lumi.token', masked by default), read-only character name,
   data source status, and "Clear cached data" with a confirm step.
   Registered as window.LumiViews.settings(root). The route moves focus to the h1, not the token input. */
(function () {
  'use strict';
  window.LumiViews = window.LumiViews || {};

  function el() { return window.Lumi.el.apply(null, arguments); }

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
    }

    check();
  }

  window.LumiViews.settings = render;
})();
