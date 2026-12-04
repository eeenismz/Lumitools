/* Gear search and best spare.
   PURE: no DOM, no fetch, no storage. Exposed as window.GearSearch (tests/gearsearch.html loads this file).
   Pieces follow the CharacterSnapshot shape: {serial, name, tier, slot, refine, worn, location, bonuses}.
   tier can be null (the explorer has no tier field for every gear name), so filters must handle it. */
(function () {
  'use strict';

  // Paper-doll slots in display order. The two accessories are separate slots:
  // a spare for accessory2 is never a spare for accessory1.
  var SLOTS = ['head', 'face', 'mouth', 'sword', 'armor', 'shield', 'garment', 'shoes', 'ammo', 'accessory1', 'accessory2'];

  // Numeric bonus for one stat on one piece (0 when missing, null or not a number).
  function bonus(piece, stat) {
    var v = piece && piece.bonuses && piece.bonuses[stat];
    return typeof v === 'number' ? v : 0;
  }

  // Where a piece is: worn pieces come from wornGear, the rest carry bag or storage.
  function where(piece) { return piece.worn ? 'worn' : piece.location; }

  // Tie-break used by every sort: name, then serial. The same input always gives the same order.
  function byName(a, b) {
    var an = String(a.name || '');
    var bn = String(b.name || '');
    if (an !== bn) return an < bn ? -1 : 1;
    var as = String(a.serial || '');
    var bs = String(b.serial || '');
    return as < bs ? -1 : (as > bs ? 1 : 0);
  }

  // Biggest bonus first for one stat. Ties fall back to byName. Returns a new array (input untouched).
  function sortByStat(pieces, stat) {
    return (pieces || []).slice().sort(function (a, b) {
      var d = bonus(b, stat) - bonus(a, stat);
      return d !== 0 ? d : byName(a, b);
    });
  }

  // opts: {text, slot, tier, location}. Each one is optional; 'all' or '' means no filter.
  // tier is compared as a number. A null tier never matches a tier filter, but shows under 'all'.
  function filter(pieces, opts) {
    opts = opts || {};
    var text = String(opts.text || '').trim().toLowerCase();
    var slot = opts.slot && opts.slot !== 'all' ? opts.slot : null;
    var loc = opts.location && opts.location !== 'all' ? opts.location : null;
    var tierWanted = opts.tier === null || opts.tier === undefined || opts.tier === '' || opts.tier === 'all'
      ? null
      : Number(opts.tier);
    return (pieces || []).filter(function (p) {
      if (!p) return false;
      if (text && String(p.name || '').toLowerCase().indexOf(text) === -1) return false;
      if (slot && p.slot !== slot) return false;
      if (tierWanted !== null && p.tier !== tierWanted) return false;
      if (loc && where(p) !== loc) return false;
      return true;
    });
  }

  // Best spare per slot for one stat. Always returns one entry per slot, in SLOTS order:
  //   {slot, worn, best, delta}
  // worn = the worn piece in that slot (or null), best = the spare with the biggest bonus (or null),
  // delta = best bonus minus worn bonus (negative means worn is better, null when there is no spare).
  // A null snapshot gives entries with everything null.
  function bestSpare(snapshot, stat) {
    var worn = (snapshot && snapshot.wornGear) || [];
    var spare = (snapshot && snapshot.inventoryGear) || [];
    return SLOTS.map(function (slot) {
      var w = null;
      for (var i = 0; i < worn.length; i++) {
        if (worn[i] && worn[i].slot === slot) { w = worn[i]; break; }
      }
      var candidates = spare.filter(function (p) { return p && p.slot === slot; });
      var best = sortByStat(candidates, stat)[0] || null;
      return {
        slot: slot,
        worn: w,
        best: best,
        delta: best ? bonus(best, stat) - bonus(w, stat) : null
      };
    });
  }

  window.GearSearch = {
    SLOTS: SLOTS,
    bonus: bonus,
    filter: filter,
    sortByStat: sortByStat,
    bestSpare: bestSpare
  };
})();
