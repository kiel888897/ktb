<?php
// Penyimpanan statistik pengunjung, di luar web root dan di luar git:
//   <home>/ktb-data/visits.json  -> { total, days: { "YYYY-MM-DD": n } } (tanggal WITA)
//   <home>/ktb-data/stats.key    -> kunci rahasia halaman /stats/?key=...
// Di hosting, repo ada di <home>/public_html/kusumatrisnabali.com, jadi <home> = dua folder di atas repo.
// Tidak ada alamat IP atau data pribadi yang disimpan.

if (!function_exists('ktb_data_dir')) {
    function ktb_data_dir(): string
    {
        return getenv('KTB_DATA_DIR') ?: dirname(__DIR__, 2) . '/ktb-data';
    }

    /** Isi visits.json; ['total' => 0, 'days' => []] bila belum ada. */
    function ktb_visits_read(): array
    {
        $data = json_decode((string) @file_get_contents(ktb_data_dir() . '/visits.json'), true);
        return [
            'total' => (int) ($data['total'] ?? 0),
            'days' => is_array($data['days'] ?? null) ? $data['days'] : [],
        ];
    }

    /** Kunci halaman statistik. $create: buat kunci acak bila belum ada (hanya dari admin). */
    function ktb_stats_key(bool $create = false): string
    {
        $dir = ktb_data_dir();
        $file = $dir . '/stats.key';
        $key = trim((string) @file_get_contents($file));
        if (strlen($key) >= 20 || !$create) {
            return strlen($key) >= 20 ? $key : '';
        }
        if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
            return '';
        }
        $key = bin2hex(random_bytes(16));
        if (@file_put_contents($file, $key . "\n", LOCK_EX) === false) {
            return '';
        }
        @chmod($file, 0600);
        return $key;
    }
}
