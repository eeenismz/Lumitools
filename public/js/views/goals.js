/* Goals screen (Goal Coach): the goal list with progress and estimates, checklist ticks, delete with an Undo banner,
   and the add-goal form. Data: Lumi.loadGoals (IndexedDB copy 'goals', so the list reads offline; changes need a
   connection). Registered as window.LumiViews.goals(root). window.LumiGoals is shared with Home (top goal card).
   Estimates are Silver only: materials are not counted (the server says so in its estimate). */
(function () {
  'use strict';
  window.LumiViews = window.LumiViews || {};

  var UNDO_MS = 8000; // how long the Undo banner stays after a delete
  var JOB_NAMES = { kensei: 'Kensei', ironfist: 'Iron Fist' };
  var TYPE_LABELS = { silver: 'Silver', gear: 'Gear refine', level: 'Level', custom: 'Checklist' };
  var TYPE_OPTIONS = [['silver', 'Silver amount'], ['gear', 'Gear refine'], ['level', 'Job or base level'], ['custom', 'Checklist']];
  var JOB_OPTIONS = [['kensei', 'Kensei'], ['ironfist', 'Iron Fist']];
  var SLOTS = ['head', 'face', 'mouth', 'sword', 'armor', 'shield', 'garment', 'shoes', 'ammo', 'accessory1', 'accessory2'];
  var SLOT_LABELS = { sword: 'Weapon', accessory1: 'Acc. 1', accessory2: 'Acc. 2' };
  // Plain words for the reason codes the server sends when progress or an estimate is not known
  var REASONS = {
    no_rates: 'Add refine success rates in Settings',
    no_refine_cost: 'No refine Silver figures saved yet',
    no_farm_history: 'Needs 3 days of saved Silver history',
    no_snapshot: 'No saved character data yet. Connect once.'
  };
  var OFFLINE_TEXT = 'Offline: goals can be changed when you are back online.';

  function el() { return window.Lumi.el.apply(null, arguments); }
  function num(n) { return window.Lumi.num(n); }
  function jobName(j) { return JOB_NAMES[j] || j; }
  function slotLabel(s) { return SLOT_LABELS[s] || (s.charAt(0).toUpperCase() + s.slice(1)); }
  function isNum(v) { return typeof v === 'number' && !isNaN(v); }

  // "45%", or a dash when the progress is not known yet
  function pctText(p) { return isNum(p) ? Math.round(p * 100) + '%' : '—'; }

  // One line describing the goal's target, in plain words
  function describe(g) {
    var t = g.target;
    if (g.type === 'silver') return 'Target ' + num(t.amount) + ' Silver';
    if (g.type === 'gear') {
      var started = g.start && isNum(g.start.refine) ? ' · started at +' + g.start.refine : '';
      return jobName(t.job) + ' · ' + slotLabel(t.slot) + ' · to +' + t.refine + started;
    }
    if (g.type === 'level') return jobName(t.job) + (t.kind === 'base' ? ' base level ' : ' job level ') + t.level;
    var items = t.items || [];
    var done = items.filter(function (i) { return i.done; }).length;
    return done + ' of ' + items.length + ' done';
  }

  // The time line: "≈ 6 days (4–11) · by 11 Dec", "Done", or the reason the server could not estimate. '' when the
  // goal has no estimate (level and checklist goals).
  function etaLine(g) {
    if (g.progress !== null && g.progress >= 1) return 'Done';
    var e = g.estimate;
    if (!e) return '';
    if (e.days) {
      var d = e.days;
      // A Silver goal has one amount, so best = worst and the range is left out
      var range = d.best === d.worst ? '' : ' (' + d.best + '–' + d.worst + ')';
      return '≈ ' + d.expected + (d.expected === 1 ? ' day' : ' days') + range + ' · by ' + window.Lumi.dayLabel(e.eta);
    }
    return REASONS[e.reason] || 'Estimate not available yet';
  }

  // Top goal for Home: the goal with the highest progress below 100%, else the newest one (the list is in id order).
  // Goals whose progress is not known yet are skipped.
  function topGoal(goals) {
    var best = null;
    goals.forEach(function (g) {
      if (isNum(g.progress) && g.progress < 1 && (best === null || g.progress > best.progress)) best = g;
    });
    return best || (goals.length ? goals[goals.length - 1] : null);
  }

  window.LumiGoals = { top: topGoal, describe: describe, etaLine: etaLine, pctText: pctText };

  // Message for a failed save. Plain text only: server messages are validation sentences.
  function writeText(err) {
    if (err && err.code === 'no_snapshot') return 'No saved gear for this job yet. Connect once so the game gear is saved.';
    if (err && err.kind === 'network') return OFFLINE_TEXT;
    if (err && err.kind === 'auth') return 'Token rejected. Check it in Settings.';
    return (err && err.message) || 'Could not save the goal.';
  }

  // Options for a native select, with the current value selected.
  function options(list, current) {
    return list.map(function (p) {
      return el('option', { value: p[0], text: p[1], selected: p[0] === current ? true : null });
    });
  }

  // One form field: visible label, the control (already has its id), and optional help text under it.
  function field(id, labelText, control, help) {
    var kids = [el('label', { class: 'label', 'for': id, text: labelText }), control];
    if (help) kids.push(el('p', { class: 'muted small', id: id + '-help', text: help }));
    return el('div', { class: 'field' }, kids);
  }

  function render(root) {
    var L = window.Lumi;
    var api = window.LumiApi;
    var goals = null;     // last goal list, null until something loaded
    var data = null;      // last loadGoals result
    var undo = null;      // {goal, timer} while the Undo banner shows
    var busy = false;     // one change at a time (saves and reloads)
    var focusKey = null;  // data-key of the control to focus after the next redraw

    var undoBox = el('div', { class: 'stack' });
    var listBox = el('div', { class: 'stack' });
    var msgNode = el('p', { class: 'small', text: '' });

    // The form is built once (not redrawn with the list), so what the user typed survives a redraw.
    var titleInput = el('input', { id: 'goal-title', class: 'input', type: 'text', autocomplete: 'off' });
    var typeSel = el('select', { id: 'goal-type', on: { change: buildFields } }, options(TYPE_OPTIONS, 'silver'));
    var fieldsBox = el('div', { class: 'stack' });
    var fields = {};      // controls for the type picked now

    function buildFields() {
      var type = typeSel.value;
      fieldsBox.textContent = '';
      fields = {};
      if (type === 'silver') {
        fields.amount = el('input', { id: 'goal-amount', class: 'input', type: 'number', inputmode: 'numeric',
          min: '1', step: '1', 'aria-describedby': 'goal-amount-help' });
        fieldsBox.appendChild(field('goal-amount', 'Amount of Silver', fields.amount, 'A whole number above 0.'));
      } else if (type === 'gear') {
        fields.job = el('select', { id: 'goal-job' }, options(JOB_OPTIONS, 'kensei'));
        fields.slot = el('select', { id: 'goal-slot' }, options(SLOTS.map(function (s) { return [s, slotLabel(s)]; }), 'sword'));
        fields.refine = el('input', { id: 'goal-refine', class: 'input', type: 'number', inputmode: 'numeric', min: '1',
          max: '20', step: '1', 'aria-describedby': 'goal-refine-help' });
        fieldsBox.appendChild(field('goal-job', 'Job', fields.job));
        fieldsBox.appendChild(field('goal-slot', 'Gear slot', fields.slot, 'The piece you wear in this slot now is the one counted.'));
        fieldsBox.appendChild(field('goal-refine', 'Target refine (+1 to +20)', fields.refine,
          'Starts from the refine worn now. Silver only: materials are not counted.'));
      } else if (type === 'level') {
        fields.kind = el('select', { id: 'goal-kind' }, options([['base', 'Base level'], ['job', 'Job level']], 'base'));
        fields.job = el('select', { id: 'goal-job' }, options(JOB_OPTIONS, 'kensei'));
        fields.level = el('input', { id: 'goal-level', class: 'input', type: 'number', inputmode: 'numeric', min: '1',
          max: '200', step: '1' });
        fieldsBox.appendChild(field('goal-kind', 'Level type', fields.kind));
        fieldsBox.appendChild(field('goal-job', 'Job', fields.job));
        fieldsBox.appendChild(field('goal-level', 'Target level (1 to 200)', fields.level));
      } else {
        fields.items = el('textarea', { id: 'goal-items', class: 'input', rows: '5', 'aria-describedby': 'goal-items-help' });
        fieldsBox.appendChild(field('goal-items', 'Checklist items, one per line', fields.items,
          '1 to 30 items, up to 120 characters each.'));
      }
    }
    buildFields();

    // The target object the server expects for the type picked in the form
    function targetFromFields(type) {
      if (type === 'silver') return { amount: Number(fields.amount.value) };
      if (type === 'gear') return { job: fields.job.value, slot: fields.slot.value, refine: Number(fields.refine.value) };
      if (type === 'level') return { kind: fields.kind.value, job: fields.job.value, level: Number(fields.level.value) };
      var items = fields.items.value.split('\n').map(function (t) { return t.trim(); }).filter(function (t) { return t !== ''; });
      return { items: items.map(function (t) { return { text: t, done: false }; }) };
    }

    function setMsg(text) { msgNode.textContent = text || ''; }

    // Runs one change: busy while it saves and reloads, then one redraw. Errors go to the message line and the live region.
    function change(request, okText) {
      busy = true;
      setMsg('');
      draw();
      return request()
        .then(function () {
          if (okText) L.announce(okText);
          return L.loadGoals(onData, true);
        })
        .catch(function (err) {
          var text = writeText(err);
          setMsg(text);
          L.announce(text);
        })
        .then(function () {
          busy = false;
          draw();
        });
    }

    function onData(d) {
      data = d;
      if (d.goals) goals = d.goals; // a failed reload keeps the list on screen
      draw();
    }

    function addGoal() {
      if (busy) return;
      if (!navigator.onLine) { setMsg(OFFLINE_TEXT); return; }
      var type = typeSel.value;
      var body = { type: type, title: titleInput.value.trim(), target: targetFromFields(type) };
      change(function () {
        return api.saveGoal(body).then(function () {
          titleInput.value = '';
          buildFields();
        });
      }, 'Goal added.');
    }

    function toggleItem(g, index, done) {
      if (busy) return;
      if (!navigator.onLine) { setMsg(OFFLINE_TEXT); draw(); return; }
      var items = g.target.items.map(function (it, i) {
        return { text: it.text, done: i === index ? done : it.done === true };
      });
      // Redraw keeps keyboard focus on the same tick box
      focusKey = 'item-' + g.id + '-' + index;
      change(function () {
        return api.saveGoal({ id: g.id, type: g.type, title: g.title, target: { items: items } });
      }, '');
    }

    function deleteGoal(g) {
      if (busy) return;
      if (!navigator.onLine) { setMsg(OFFLINE_TEXT); return; }
      change(function () {
        return api.deleteGoal(g.id).then(function () {
          if (undo) clearTimeout(undo.timer);
          undo = { goal: g, timer: setTimeout(expireUndo, UNDO_MS) };
          focusKey = 'undo';
        });
      }, 'Deleted "' + g.title + '". Undo is available for 8 seconds.');
    }

    function expireUndo() {
      undo = null;
      draw();
    }

    // Re-creates the deleted goal from the copy kept in memory. A gear goal gets the refine worn now as its start.
    function undoDelete() {
      if (!undo || busy) return;
      var g = undo.goal;
      clearTimeout(undo.timer);
      undo = null;
      if (!navigator.onLine) { setMsg(OFFLINE_TEXT); draw(); return; }
      change(function () {
        return api.saveGoal({ type: g.type, title: g.title, target: g.target });
      }, 'Goal restored.');
    }

    // The Undo banner for the last delete (above the list, so it is seen first).
    function undoNode() {
      return el('div', { class: 'banner', role: 'note' }, [
        el('p', { text: 'Goal deleted.' }),
        el('button', { type: 'button', class: 'btn', text: 'Undo', 'data-key': 'undo',
          disabled: busy || !navigator.onLine ? true : null, on: { click: undoDelete } })
      ]);
    }

    // One goal card: title, type, target, progress bar with its % text, the estimate, and the checklist if any.
    function goalCard(g) {
      var p = g.progress;
      var e = g.estimate;
      var offline = !navigator.onLine;
      var kids = [
        el('div', { class: 'goal-head' }, [
          el('h2', { id: 'goal-' + g.id, class: 'goal-title', text: g.title }),
          el('p', { class: 'eyebrow', text: TYPE_LABELS[g.type] || g.type })
        ]),
        el('p', { class: 'small muted', text: describe(g) }),
        el('div', { class: 'goal-bar' }, [
          el('div', { class: 'bar', 'aria-hidden': 'true' }, [
            el('i', { style: 'width:' + Math.round((isNum(p) ? p : 0) * 100) + '%' })
          ]),
          el('p', { class: 'mono small', text: pctText(p) })
        ])
      ];
      if (!isNum(p)) kids.push(el('p', { class: 'small', text: REASONS[g.progressReason] || 'Progress not available yet' }));
      if (e && e.silver && !(isNum(p) && p >= 1)) {
        kids.push(el('p', { class: 'small', text: g.type === 'silver'
          ? 'Silver to go: ' + num(e.silver.expected)
          : 'Silver for refines: ≈ ' + num(e.silver.expected) + ' (' + num(e.silver.best) + '–' + num(e.silver.worst) + ')' }));
      }
      var eta = etaLine(g);
      if (eta) kids.push(el('p', { class: 'small', text: eta }));
      if (g.type === 'gear') kids.push(el('p', { class: 'muted small', text: 'Silver only, materials not counted.' }));
      if (g.type === 'custom') {
        kids.push(el('ul', { class: 'check-list' }, g.target.items.map(function (item, i) {
          return el('li', null, [el('label', { class: 'check-row' + (item.done ? ' is-done' : '') }, [
            el('input', { type: 'checkbox', 'data-key': 'item-' + g.id + '-' + i, checked: item.done === true ? true : null,
              disabled: (busy || offline) ? true : null,
              on: { change: function (ev) { toggleItem(g, i, ev.target.checked); } } }),
            el('span', { text: item.text })
          ])]);
        })));
      }
      kids.push(el('button', { type: 'button', class: 'btn btn--danger', text: 'Delete', 'data-key': 'del-' + g.id,
        'aria-label': 'Delete ' + g.title, disabled: (busy || offline) ? true : null,
        on: { click: function () { deleteGoal(g); } } }));
      return el('li', null, [el('section', { class: 'card stack goal', 'aria-labelledby': 'goal-' + g.id }, kids)]);
    }

    function draw() {
      undoBox.textContent = '';
      listBox.textContent = '';
      if (undo) undoBox.appendChild(undoNode());
      if (data && data.needToken) {
        listBox.appendChild(L.tokenCard());
      } else {
        var notice = data ? L.errorNotice(data.error) : null;
        if (notice) listBox.appendChild(notice);
        if (goals) {
          if (goals.length === 0) {
            listBox.appendChild(el('section', { class: 'card' }, [el('p', { text: 'No goals yet. Add one below.' })]));
          } else {
            listBox.appendChild(el('ul', { class: 'goal-list' }, goals.map(goalCard)));
          }
          listBox.appendChild(el('p', { class: 'synced small muted', 'data-synced': String((data && data.savedAt) || 0), text: '' }));
          L.refreshSynced();
        } else if (!data) {
          listBox.appendChild(el('div', { class: 'skel', style: 'height:120px' }));
        } else if (!data.error) {
          listBox.appendChild(el('div', { class: 'skel', style: 'height:120px' }));
        }
      }
      // Restore focus only to a control that can take it (a disabled control cannot)
      if (focusKey) {
        var target = root.querySelector('[data-key="' + focusKey + '"]');
        if (target && !target.disabled) {
          target.focus();
          focusKey = null;
        }
      }
    }

    var form = el('form', { class: 'card goal-form stack', 'aria-labelledby': 'goal-add-head', novalidate: true,
      on: { submit: function (ev) { ev.preventDefault(); addGoal(); } } }, [
      el('h2', { id: 'goal-add-head', text: 'Add a goal' }),
      field('goal-type', 'Goal type', typeSel),
      field('goal-title', 'Goal name (1 to 80 characters)', titleInput),
      fieldsBox,
      // A real submit button: Enter in a field submits the form (the submit handler calls addGoal)
      el('button', { type: 'submit', class: 'btn btn--primary btn--block', text: 'Add goal' }),
      msgNode
    ]);

    root.appendChild(undoBox);
    root.appendChild(listBox);
    root.appendChild(form);
    draw();
    L.loadGoals(onData);
  }

  window.LumiViews.goals = render;
})();
