<?php
// Model & harga per produk (tabel product_variants).
// Tabel dibuat otomatis saat pertama dipakai; bila DB tidak mengizinkan, semua fungsi mundur ke perilaku lama
// (kolom products.model teks bebas + products.price tunggal).
require_once __DIR__ . '/image-helper.php';
require_once __DIR__ . '/preorder.php';

if (!function_exists('variants_available')) {
    /** Pecah kolom model lama ("32\" | 40\"") menjadi daftar label. */
    function variants_split_model(string $model): array
    {
        return array_values(array_filter(array_map('trim', explode('|', $model)), fn($s) => $s !== ''));
    }

    /** Isi awal dari data lama: tiap model jadi baris, harga produk disalin ke tiap model. */
    function variants_backfill(PDO $pdo): void
    {
        $ins = $pdo->prepare('INSERT INTO product_variants (product_id, label, price, sort_order) VALUES (?, ?, ?, ?)');
        foreach ($pdo->query('SELECT id, model, price FROM products')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $labels = variants_split_model((string) $r['model']);
            $price = ($r['price'] !== null && (float) $r['price'] > 0) ? (float) $r['price'] : null;
            if (!$labels && $price === null) {
                continue;
            }
            foreach ($labels ?: [''] as $i => $label) {
                $ins->execute([$r['id'], $label, $price, $i]);
            }
        }
    }

    /** True bila tabel varian siap dipakai (dibuat otomatis jika belum ada). */
    function variants_available(PDO $pdo): bool
    {
        static $ok = null;
        if ($ok !== null) {
            return $ok;
        }
        try {
            if (!$pdo->query("SHOW TABLES LIKE 'product_variants'")->fetchColumn()) {
                $pdo->exec('CREATE TABLE product_variants (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    product_id INT NOT NULL,
                    label VARCHAR(255) NOT NULL DEFAULT \'\',
                    price DECIMAL(15,2) NULL,
                    sort_order INT NOT NULL DEFAULT 0,
                    KEY idx_product (product_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
                variants_backfill($pdo);
            }
            $ok = true;
        } catch (Throwable $e) {
            $ok = false;
        }
        return $ok;
    }

    /** Varian per produk: [product_id => [['label' => , 'price' => harga modal|null], ...]] */
    function variants_for(PDO $pdo, array $productIds): array
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        if (!$productIds || !variants_available($pdo)) {
            return [];
        }
        $in = implode(',', array_fill(0, count($productIds), '?'));
        $st = $pdo->prepare("SELECT product_id, label, price FROM product_variants WHERE product_id IN ($in) ORDER BY product_id, sort_order, id");
        $st->execute($productIds);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['product_id']][] = ['label' => (string) $r['label'], 'price' => $r['price'] === null ? null : (float) $r['price']];
        }
        return $out;
    }

    /** Rapikan input form: [[label, harga modal|null], ...]; baris kosong dibuang. */
    function variants_normalize(array $labels, array $prices): array
    {
        $rows = [];
        foreach ($labels as $i => $label) {
            $label = trim((string) $label);
            $raw = trim((string) ($prices[$i] ?? ''));
            $price = (is_numeric($raw) && (float) $raw > 0) ? round((float) $raw, 2) : null;
            if ($label === '' && $price === null) {
                continue;
            }
            $rows[] = [$label, $price];
        }
        return $rows;
    }

    /** Ringkasan untuk kolom lama: [products.model = "A | B", products.price = harga modal terendah|null]. */
    function variants_summary(array $rows): array
    {
        $names = array_values(array_filter(array_column($rows, 0), fn($l) => $l !== ''));
        $costs = array_values(array_filter(array_column($rows, 1), fn($p) => $p !== null));
        return [implode(' | ', $names), $costs ? min($costs) : null];
    }

    /**
     * Simpan baris model+harga sebuah produk, lalu sinkronkan kolom lama (products.model, products.price)
     * agar judul, pencarian, dan halaman admin lain tetap jalan.
     */
    function variants_save(PDO $pdo, int $productId, array $labels, array $prices): void
    {
        if (!variants_available($pdo)) {
            return;
        }
        $rows = variants_normalize($labels, $prices);
        [$model, $price] = variants_summary($rows);
        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM product_variants WHERE product_id = ?')->execute([$productId]);
            $ins = $pdo->prepare('INSERT INTO product_variants (product_id, label, price, sort_order) VALUES (?, ?, ?, ?)');
            foreach ($rows as $i => [$label, $cost]) {
                $ins->execute([$productId, $label, $cost, $i]);
            }
            $pdo->prepare('UPDATE products SET model = ?, price = ? WHERE id = ?')->execute([$model, $price, $productId]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** Hapus varian saat produk dihapus. */
    function variants_delete(PDO $pdo, int $productId): void
    {
        if (variants_available($pdo)) {
            $pdo->prepare('DELETE FROM product_variants WHERE product_id = ?')->execute([$productId]);
        }
    }

    /**
     * Baris tampilan publik: [['label' => , 'price' => harga jual|null], ...].
     * Tanpa varian tersimpan, memakai satu baris dari model/harga lama produk.
     */
    function variant_rows(PDO $pdo, array $variants, $fallbackCost, string $fallbackModel = ''): array
    {
        $rows = [];
        foreach ($variants as $v) {
            $rows[] = ['label' => $v['label'], 'price' => sell_price($pdo, $v['price'])];
        }
        if (!$rows) {
            $rows[] = ['label' => $fallbackModel, 'price' => sell_price($pdo, $fallbackCost)];
        }
        return $rows;
    }

    /** Rentang harga jual dari baris tampilan: low/high (null bila tak ada harga), n = jumlah model berharga. */
    function price_span(array $rows): array
    {
        $p = array_values(array_filter(array_column($rows, 'price'), fn($x) => $x !== null));
        return ['low' => $p ? min($p) : null, 'high' => $p ? max($p) : null, 'n' => count($p)];
    }

    /** Teks harga untuk kartu: "Rp X" bila sama semua, "Mulai Rp X" bila beda-beda, '' bila tak ada harga. */
    function price_label(array $rows): string
    {
        $s = price_span($rows);
        if ($s['low'] === null) {
            return '';
        }
        // "Mulai" juga bila ada model bernama yang belum berharga (harga itu belum berlaku untuk semuanya)
        $unpriced = count(array_filter($rows, fn($r) => $r['price'] === null && $r['label'] !== ''));
        return ($s['low'] === $s['high'] && !$unpriced ? '' : 'Mulai ') . rupiah($s['low']);
    }

    /** HTML harga untuk kartu produk: label kecil "Mulai" di atas angka (agar tidak terpotong di layar sempit). */
    function price_badge(array $rows): string
    {
        $t = price_label($rows);
        if ($t === '') {
            return '';
        }
        $from = strpos($t, 'Mulai ') === 0;
        $amount = $from ? substr($t, 6) : $t;
        return '<p class="mt-2">' . ($from ? '<span class="t-s text-[var(--soft)] block">Mulai</span>' : '')
            . '<span class="t-m font-semibold">' . htmlspecialchars($amount, ENT_QUOTES, 'UTF-8') . '</span></p>';
    }
}
