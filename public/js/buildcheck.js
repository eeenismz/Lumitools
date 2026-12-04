/* Build Check rules, orphan-tag detection and stat totals.
   PURE: no DOM, no fetch, no storage. Exposed as window.BuildCheck (tests/buildcheck.html loads this file).
   Input shapes follow the API contract: CharacterSnapshot, BuildTemplate, GearTag. */
(function () {
  'use strict';

  var JOB_NAMES = { kensei: 'Kensei', ironfist: 'Iron Fist' };
  var BLOOD_LORD = 'Blood Lord';

  function jobName(job) { return JOB_NAMES[job] || job; }

  // Worn pieces of a snapshot, or [] when there is no snapshot.
  function worn(snapshot) { return (snapshot && snapshot.wornGear) || []; }

  function wornInSlot(snapshot, slot) {
    var list = worn(snapshot);
    for (var i = 0; i < list.length; i++) {
      if (list[i].slot === slot) return list[i];
    }
    return null;
  }

  // serial -> tag. Object.create(null) so an odd serial can never hit Object.prototype.
  function tagMap(tags) {
    var map = Object.create(null);
    (tags || []).forEach(function (t) { map[t.serial] = t; });
    return map;
  }

  // Numeric bonus for one stat on one piece (0 when missing).
  function bonus(piece, stat) {
    var v = piece.bonuses && piece.bonuses[stat];
    return typeof v === 'number' ? v : 0;
  }

  function result(id, title, status, reason) {
    return { id: id, status: status, title: title, reason: reason };
  }

  // Rule 1: Blood Lord set. Counts worn pieces in the required slots that carry the Blood Lord tag.
  // 6/6 ok; 3-5 warn; 0-2 fail.
  function ruleBloodLord(snapshot, template, tags) {
    var req = template.setRequirement;
    if (!req || !req.slots || !req.slots.length) {
      return result('bloodlord', 'Blood Lord set', 'ok', 'No set required for this job');
    }
    var map = tagMap(tags);
    var total = req.pieces || req.slots.length;
    var count = 0;
    var missing = [];
    req.slots.forEach(function (slot) {
      var piece = wornInSlot(snapshot, slot);
      var tag = piece ? map[piece.serial] : null;
      if (tag && tag.set === BLOOD_LORD) count++;
      else missing.push(slot);
    });
    var status = count >= total ? 'ok' : (count >= 3 ? 'warn' : 'fail');
    var reason = count + '/' + total;
    if (count < total) reason += ', missing: ' + missing.join(', ');
    return result('bloodlord', 'Blood Lord set', status, reason);
  }

  // Rule 2: weapon. The worn sword name must contain one of the template's weaponTypes (case-insensitive).
  function ruleWeapon(snapshot, template) {
    var sword = wornInSlot(snapshot, 'sword');
    var types = template.weaponTypes || [];
    if (!sword) return result('weapon', 'Weapon', 'fail', 'No weapon worn');
    if (!types.length) return result('weapon', 'Weapon', 'ok', sword.name + ' worn');
    var name = String(sword.name).toLowerCase();
    var match = types.some(function (t) { return name.indexOf(String(t).toLowerCase()) !== -1; });
    if (match) return result('weapon', 'Weapon', 'ok', sword.name + ' worn');
    return result('weapon', 'Weapon', 'fail',
      sword.name + ' worn, ' + jobName(snapshot.job || template.job) + ' needs ' + types.join(' or '));
  }

  // Rule 3: stats. Any avoided stat whose summed worn bonus is above 0 -> warn, naming the pieces.
  function ruleStats(snapshot, template) {
    var avoid = template.avoidStats || [];
    if (!avoid.length) return result('stats', 'Stats', 'ok', 'No stats to avoid for this job');
    var hits = [];
    avoid.forEach(function (stat) {
      var sum = 0;
      var from = [];
      worn(snapshot).forEach(function (p) {
        var v = bonus(p, stat);
        sum += v;
        if (v > 0) from.push(p.name + ' (' + p.slot + ')');
      });
      if (sum > 0) hits.push(stat.toUpperCase() + ' +' + sum + ' from ' + from.join(', '));
    });
    if (hits.length) return result('stats', 'Stats', 'warn', hits.join('; '));
    return result('stats', 'Stats', 'ok', 'No avoided stats on worn gear');
  }

  // Runs rules 1-3 in display order. Returns [] when there is nothing to check.
  function run(snapshot, template, tags) {
    if (!snapshot || !template) return [];
    return [
      ruleBloodLord(snapshot, template, tags),
      ruleWeapon(snapshot, template),
      ruleStats(snapshot, template)
    ];
  }

  // {ok, total} for the score line, e.g. 2/3.
  function score(results) {
    var ok = 0;
    (results || []).forEach(function (r) { if (r.status === 'ok') ok++; });
    return { ok: ok, total: (results || []).length };
  }

  // Tags whose serial is in none of the given snapshots. A fusion or tier-up makes a new serial,
  // so the old tag is orphaned and the user should re-tag the new piece.
  function orphanTags(tags, snapshots) {
    var known = Object.create(null);
    (snapshots || []).forEach(function (s) {
      if (!s) return;
      worn(s).forEach(function (p) { known[p.serial] = true; });
      (s.inventoryGear || []).forEach(function (p) { known[p.serial] = true; });
    });
    return (tags || []).filter(function (t) { return !known[t.serial]; });
  }

  // Sum of worn bonuses per stat, e.g. {str: 119, agi: 113}.
  function statTotals(snapshot) {
    var totals = {};
    worn(snapshot).forEach(function (p) {
      Object.keys(p.bonuses || {}).forEach(function (k) {
        var v = p.bonuses[k];
        if (typeof v === 'number') totals[k] = (totals[k] || 0) + v;
      });
    });
    return totals;
  }

  window.BuildCheck = {
    run: run,
    score: score,
    orphanTags: orphanTags,
    statTotals: statTotals,
    jobName: jobName,
    JOB_NAMES: JOB_NAMES
  };
})();
