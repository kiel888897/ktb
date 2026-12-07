<?php
// Pre-order per produk: kolom products.is_preorder (0/1) dan products.preorder_note (estimasi, opsional).
// Kolom ditambahkan otomatis saat pertama dipakai; bila DB menolak, semua fungsi diam-diam menganggap tidak ada pre-order.

if (!function_exists('preorder_available')) {
    function preorder_available(PDO $pdo): bool
    {
        static $ok = null;
        if ($ok !== null) {
            return $ok;
        }
        try {
            $cols = array_column($pdo->query('SHOW COLUMNS FROM products')->fetchAll(PDO::FETCH_ASSOC), 'Field');
            if (!in_array('is_preorder', $cols, true)) {
                $pdo->exec('ALTER TABLE products ADD COLUMN is_preorder TINYINT(1) NOT NULL DEFAULT 0');
            }
            if (!in_array('preorder_note', $cols, true)) {
                $pdo->exec('ALTER TABLE products ADD COLUMN preorder_note VARCHAR(255) NULL');
            }
            $ok = true;
        } catch (Throwable $e) {
            $ok = false;
        }
        return $ok;
    }

    /** Produk pre-order di antara $ids: [product_id => estimasi ('' bila kosong)]. */
    function preorder_for(PDO $pdo, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids || !preorder_available($pdo)) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = $pdo->prepare("SELECT id, preorder_note FROM products WHERE is_preorder = 1 AND id IN ($in)");
        $st->execute($ids);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['id']] = trim((string) $r['preorder_note']);
        }
        return $out;
    }

    /** Simpan status pre-order dari form admin. */
    function preorder_save(PDO $pdo, int $productId, bool $on, string $note): void
    {
        if (!preorder_available($pdo)) {
            return;
        }
        $note = trim($note);
        $pdo->prepare('UPDATE products SET is_preorder = ?, preorder_note = ? WHERE id = ?')
            ->execute([$on ? 1 : 0, $on && $note !== '' ? mb_substr($note, 0, 255) : null, $productId]);
    }

    /** Label kecil untuk kartu produk (kosong bila bukan pre-order). */
    function preorder_badge(array $map, int $productId): string
    {
        if (!array_key_exists($productId, $map)) {
            return '';
        }
        $note = $map[$productId];
        return '<p class="t-s mt-2"><span class="font-semibold" style="color:var(--accent)">Pre-order</span>'
            . ($note !== '' ? ' <span class="text-[var(--soft)]">· ' . htmlspecialchars($note, ENT_QUOTES, 'UTF-8') . '</span>' : '')
            . '</p>';
    }
}
