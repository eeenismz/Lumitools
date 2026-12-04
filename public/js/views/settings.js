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

    root.appendChild(el('section', { class: 'card stack', 'aria-labelledby': 'set-token' }, [
      el('h2', { id: 'set-token', text: 'Access token' }),
      el('div', { class: 'field' }, [
        el('label', { class: 'label', 'for': 'token', text: 'Token' }),
        el('div', { class: 'input-row' }, [input, showBtn]),
        el('p', { id: 'token-help', class: 'muted small', text: 'Stored only on this device.' })
      ]),
      el('button', { type: 'button', class: 'btn btn--primary btn--block', text: 'Save token', on: { click: save } }),
      tokenMsg
    ]));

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
      el('div', { class: 'stack' }, [clearBtn, confirmBox])
    ]));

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
