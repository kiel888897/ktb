<?php
// Penghitung pengunjung untuk footer. GET mengembalikan total; POST (dikirim visits.js sekali sehari per browser)
// menambah satu kunjungan. Data di <home>/ktb-data/visits.json (lihat stats-store.php), tanggal WITA.
// Tidak ada alamat IP atau data pribadi yang disimpan.
require __DIR__ . '/stats-store.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Robots-Tag: noindex');

$dir  = ktb_data_dir();
$file = $dir . '/visits.json';
$post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$ua   = $_SERVER['HTTP_USER_AGENT'] ?? '';
$bot  = $ua === '' || preg_match('/bot|crawl|spider|slurp|preview|headless|lighthouse|facebookexternalhit|whatsapp|curl|wget|python/i', $ua);

if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
    http_response_code(500);
    exit('{"error":"storage"}');
}
$fh = @fopen($file, 'c+');
if (!$fh) {
    http_response_code(500);
    exit('{"error":"storage"}');
}

flock($fh, $post ? LOCK_EX : LOCK_SH);
$data = json_decode(stream_get_contents($fh) ?: '', true);
if (!is_array($data)) {
    $data = ['total' => 0, 'days' => []];
}

if ($post && !$bot) {
    $day = (new DateTime('now', new DateTimeZone('Asia/Makassar')))->format('Y-m-d'); // waktu Bali (WITA)
    $data['total'] = (int) ($data['total'] ?? 0) + 1;
    $data['days'][$day] = (int) ($data['days'][$day] ?? 0) + 1;
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, json_encode($data));
    fflush($fh);
}
flock($fh, LOCK_UN);
fclose($fh);

echo json_encode(['total' => (int) ($data['total'] ?? 0)]);
