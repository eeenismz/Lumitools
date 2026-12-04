/* Tiny IndexedDB key-value wrapper: database 'lumitools', object store 'kv'.
   Values must be plain JSON-able objects. Errors resolve to undefined so the app still works
   (for example in private browsing where IndexedDB is missing) and just has no cache. */
(function () {
  'use strict';

  var DB_NAME = 'lumitools';
  var STORE = 'kv';
  var dbPromise = null;

  // Open once and reuse the connection.
  function open() {
    if (dbPromise) return dbPromise;
    dbPromise = new Promise(function (resolve, reject) {
      var req = indexedDB.open(DB_NAME, 1);
      req.onupgradeneeded = function () { req.result.createObjectStore(STORE); };
      req.onsuccess = function () {
        var db = req.result;
        // The browser can close the connection (storage cleared, private mode ended) or ask us to
        // release it for an upgrade. Forget the cached promise so the next call reopens the database.
        db.onclose = function () { dbPromise = null; };
        db.onversionchange = function () { db.close(); dbPromise = null; };
        resolve(db);
      };
      req.onerror = function () { reject(req.error); };
    });
    return dbPromise;
  }

  // Run one request in a transaction. fn(store) returns the IDBRequest whose result we want (or null).
  function run(mode, fn) {
    return open().then(function (db) {
      return new Promise(function (resolve, reject) {
        var tx;
        var req;
        try {
          tx = db.transaction(STORE, mode);
          req = fn(tx.objectStore(STORE));
        } catch (err) {
          // InvalidStateError means this connection is closing or closed. Forget it so the next call reopens.
          if (err && err.name === 'InvalidStateError') dbPromise = null;
          reject(err);
          return;
        }
        tx.oncomplete = function () { resolve(req ? req.result : undefined); };
        tx.onerror = function () { reject(tx.error); };
        tx.onabort = function () { reject(tx.error); };
      });
    }).catch(function () { return undefined; });
  }

  window.LumiStore = {
    get: function (key) {
      return run('readonly', function (s) { return s.get(key); });
    },
    set: function (key, value) {
      return run('readwrite', function (s) { s.put(value, key); return null; });
    },
    clear: function () {
      return run('readwrite', function (s) { return s.clear(); });
    }
  };
})();
