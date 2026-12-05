<?php
// Statistik pengunjung privat: /stats/?key=<kunci>. Kunci ada di <home>/ktb-data/stats.key (dibuat dari Dashboard admin);
// kunci kosong atau salah dijawab 404 biasa, jadi halaman ini tidak terlihat ada.
// Membaca hitungan yang ditulis /visits.php (tanggal WITA).
require dirname(__DIR__) . '/stats-store.php';

header('Cache-Control: no-store, max-age=0');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$key = ktb_stats_key(false);
if (strlen($key) < 20 || !hash_equals($key, (string) ($_GET['key'] ?? ''))) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Not Found');
}

$data = ktb_visits_read();
$days = $data['days'];
$total = $data['total'];

$tz = new DateTimeZone('Asia/Makassar');
$today = new DateTimeImmutable('today', $tz);
$count = fn (DateTimeImmutable $d) => (int) ($days[$d->format('Y-m-d')] ?? 0);
$sum = function (int $n) use ($today, $count) {
    $s = 0;
    for ($i = 0; $i < $n; $i++) {
        $s += $count($today->modify("-$i day"));
    }
    return $s;
};

// 30 hari terakhir, terlama dulu, hari kosong diisi nol
$series = [];
for ($i = 29; $i >= 0; $i--) {
    $d = $today->modify("-$i day");
    $series[] = ['date' => $d, 'n' => $count($d)];
}
$max = max(1, max(array_column($series, 'n')));
$niceMax = $max <= 5 ? 5 : (int) (ceil($max / pow(10, floor(log10($max)))) * pow(10, floor(log10($max))));

krsort($days); // semua hari tercatat, terbaru dulu
$fmt = fn (int $n) => number_format($n, 0, ',', '.');
$e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');

$W = 720; $H = 220; $padL = 34; $padB = 26; $padT = 10;
$plotW = $W - $padL; $plotH = $H - $padB - $padT;
$slot = $plotW / count($series); $barW = max(4, $slot - 4);
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Statistik pengunjung — Kusuma Trisna Bali</title>
<link rel="icon" href="/assets/favicon.ico">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;700&display=swap" rel="stylesheet">
<style>
  :root { --ink: #111827; --soft: #6b7280; --tile: #f3f4f6; --line: #e5e7eb; --accent: #c1121f; --accent-hi: #780000; }
  * { box-sizing: border-box; }
  body { margin: 0; background: #fff; color: var(--ink); font: 400 16px/1.5 'IBM Plex Sans', system-ui, sans-serif; }
  .st { max-width: 1040px; margin: 0 auto; padding: 28px 16px 64px; }
  .st-head { display: flex; align-items: center; gap: 12px; text-decoration: none; color: var(--ink); font-weight: 700; }
  .st-head img { width: 40px; height: 40px; border-radius: 50%; }
  .st h1 { font: 700 clamp(30px, 4vw, 46px)/1.05 'IBM Plex Sans', sans-serif; letter-spacing: -0.03em; margin: 34px 0 8px; }
  .st-note { color: var(--soft); font-size: 15px; margin: 0; }
  .st-tiles { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; margin: 28px 0; }
  .st-tile { padding: 18px; border-radius: 8px; background: var(--tile); }
  .st-tile:last-child { background: var(--ink); color: #fff; }
  .st-tile small { display: block; font: 500 12px/1.2 'IBM Plex Sans', sans-serif; letter-spacing: .12em; text-transform: uppercase; opacity: .7; }
  .st-tile b { display: block; margin-top: 10px; font: 700 clamp(26px, 3.4vw, 38px)/1 'IBM Plex Sans', sans-serif; font-variant-numeric: tabular-nums; }
  .st-card { position: relative; padding: 20px 20px 14px; border-radius: 8px; background: var(--tile); }
  .st-card h2, .st-table h2 { margin: 0 0 14px; font: 700 18px/1.2 'IBM Plex Sans', sans-serif; }
  .st-card svg { display: block; width: 100%; height: auto; overflow: visible; }
  .st-grid line { stroke: rgba(17, 24, 39, .1); }
  .st-axis { fill: var(--soft); font: 500 11px 'IBM Plex Sans', sans-serif; font-variant-numeric: tabular-nums; }
  .st-bar { fill: var(--accent); }
  .st-hit { fill: transparent; }
  .st-hit:hover + .st-bar, .st-hit:focus + .st-bar { fill: var(--accent-hi); }
  .st-tip { position: absolute; pointer-events: none; padding: 7px 10px; border-radius: 6px; background: var(--ink); color: #fff;
    font: 500 13px/1.3 'IBM Plex Sans', sans-serif; white-space: nowrap; transform: translate(-50%, -100%); opacity: 0; transition: opacity .12s; }
  .st-tip.is-on { opacity: 1; }
  .st-table { margin-top: 28px; }
  .st-table table { width: 100%; border-collapse: collapse; font-variant-numeric: tabular-nums; }
  .st-table th, .st-table td { padding: 11px 4px; border-bottom: 1px solid var(--line); text-align: left; }
  .st-table th { font: 500 12px/1.2 'IBM Plex Sans', sans-serif; letter-spacing: .12em; text-transform: uppercase; color: var(--soft); }
  .st-table td:last-child, .st-table th:last-child { text-align: right; }
  .st-empty { color: var(--soft); padding: 14px 0; }
  @media (max-width: 720px) { .st-tiles { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
</head>
<body>
<main class="st">
  <a class="st-head" href="/"><img src="/assets/img/logo.webp" alt="">Kusuma Trisna Bali</a>

  <h1>Statistik pengunjung</h1>
  <p class="st-note">Satu kunjungan = satu browser per hari. Bot tidak dihitung. Tanggal dalam waktu Bali (WITA). Dibuka <?= $e((new DateTimeImmutable('now', $tz))->format('d M Y, H:i')) ?> WITA.</p>

  <section class="st-tiles" aria-label="Ringkasan">
    <div class="st-tile"><small>Hari ini</small><b><?= $fmt($count($today)) ?></b></div>
    <div class="st-tile"><small>7 hari</small><b><?= $fmt($sum(7)) ?></b></div>
    <div class="st-tile"><small>30 hari</small><b><?= $fmt($sum(30)) ?></b></div>
    <div class="st-tile"><small>Total</small><b><?= $fmt($total) ?></b></div>
  </section>

  <section class="st-card" aria-labelledby="st-chart-title">
    <h2 id="st-chart-title">Pengunjung per hari, 30 hari terakhir</h2>
    <svg viewBox="0 0 <?= $W ?> <?= $H ?>" role="img" aria-label="Diagram batang pengunjung per hari selama 30 hari terakhir; angka lengkap ada di tabel di bawah.">
      <g class="st-grid">
        <?php foreach ([0, .5, 1] as $f): $y = $padT + $plotH * (1 - $f); ?>
          <line x1="<?= $padL ?>" x2="<?= $W ?>" y1="<?= $y ?>" y2="<?= $y ?>"/>
          <text class="st-axis" x="<?= $padL - 8 ?>" y="<?= $y + 4 ?>" text-anchor="end"><?= $fmt((int) round($niceMax * $f)) ?></text>
        <?php endforeach; ?>
      </g>
      <?php foreach ($series as $i => $p):
        $x = $padL + $i * $slot + ($slot - $barW) / 2;
        $h = $p['n'] ? max(2, $plotH * $p['n'] / $niceMax) : 0;
        $y = $padT + $plotH - $h;
        $r = min(4, $barW / 2, $h);
        $label = $p['date']->format('d M Y') . ': ' . $fmt($p['n']) . ' pengunjung';
      ?>
        <rect class="st-hit" x="<?= $padL + $i * $slot ?>" y="<?= $padT ?>" width="<?= $slot ?>" height="<?= $plotH ?>" tabindex="0"
              data-tip="<?= $e($p['date']->format('d M')) ?>" data-n="<?= $fmt($p['n']) ?>" aria-label="<?= $e($label) ?>"></rect>
        <?php if ($h > 0): ?>
          <path class="st-bar" d="M<?= $x ?>,<?= $padT + $plotH ?>V<?= $y + $r ?>Q<?= $x ?>,<?= $y ?> <?= $x + $r ?>,<?= $y ?>H<?= $x + $barW - $r ?>Q<?= $x + $barW ?>,<?= $y ?> <?= $x + $barW ?>,<?= $y + $r ?>V<?= $padT + $plotH ?>Z"/>
        <?php else: ?>
          <rect class="st-bar" x="<?= $x ?>" y="<?= $padT + $plotH - 1 ?>" width="<?= $barW ?>" height="1" opacity=".25"/>
        <?php endif; ?>
        <?php if (in_array($i, [0, 7, 14, 21, count($series) - 1], true)): ?>
          <text class="st-axis" x="<?= $padL + $i * $slot + $slot / 2 ?>" y="<?= $H - 6 ?>" text-anchor="middle"><?= $e($p['date']->format('d M')) ?></text>
        <?php endif; ?>
      <?php endforeach; ?>
    </svg>
    <div class="st-tip" role="status" aria-live="polite"></div>
  </section>

  <section class="st-table" aria-labelledby="st-table-title">
    <h2 id="st-table-title">Rincian harian</h2>
    <?php if (!$days): ?>
      <p class="st-empty">Belum ada kunjungan tercatat.</p>
    <?php else: ?>
      <table>
        <thead><tr><th>Tanggal</th><th>Pengunjung</th></tr></thead>
        <tbody>
          <?php foreach ($days as $d => $n): ?>
            <tr><td><?= $e(DateTimeImmutable::createFromFormat('Y-m-d', (string) $d, $tz)?->format('D, d M Y') ?? $d) ?></td><td><?= $fmt((int) $n) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </section>
</main>
<script>
(function () {
  var card = document.querySelector('.st-card'), tip = card.querySelector('.st-tip');
  function show(el) {
    var r = el.getBoundingClientRect(), c = card.getBoundingClientRect();
    tip.innerHTML = el.dataset.tip + ' · <b>' + el.dataset.n + '</b>';
    tip.style.left = Math.min(Math.max(r.left - c.left + r.width / 2, 60), c.width - 60) + 'px';
    tip.style.top = (r.top - c.top + 4) + 'px';
    tip.classList.add('is-on');
  }
  function hide() { tip.classList.remove('is-on'); }
  card.querySelectorAll('.st-hit').forEach(function (el) {
    el.addEventListener('mouseenter', function () { show(el); });
    el.addEventListener('focus', function () { show(el); });
    el.addEventListener('mouseleave', hide);
    el.addEventListener('blur', hide);
  });
})();
</script>
</body>
</html>
