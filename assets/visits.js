// Angka pengunjung di footer. Tiap browser menambah satu kunjungan per hari (diingat di localStorage); selain itu hanya membaca total.
// Elemen tetap tersembunyi sampai angka didapat, jadi permintaan yang gagal tidak menampilkan apa-apa.
(function () {
  var el = document.querySelector('[data-visits]');
  if (!el) return;
  if (/^(localhost|127\.0\.0\.1|\[::1\])$/.test(location.hostname)) return; // kunjungan lokal tidak dihitung

  var KEY = 'ktb-visit', today = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10), seen = false;
  try { seen = localStorage.getItem(KEY) === today; } catch (e) {}

  var en = (document.documentElement.lang || '').indexOf('en') === 0;
  var src = el.getAttribute('data-visits');
  fetch(seen ? src + '?t=' + Date.now() : src, { method: seen ? 'GET' : 'POST', cache: 'no-store' })
    .then(function (r) { return r.ok ? r.json() : null; })
    .then(function (d) {
      if (!d || typeof d.total !== 'number') return;
      if (!seen) { try { localStorage.setItem(KEY, today); } catch (e) {} }
      var n = d.total.toLocaleString(en ? 'en-US' : 'id-ID');
      el.textContent = ' \u00b7 ' + (en ? n + (d.total === 1 ? ' visitor' : ' visitors') : n + ' pengunjung');
      el.hidden = false;
    })
    .catch(function () {});
})();
