<?php
if (!isset($poOn, $poNote)) { http_response_code(404); exit; } // hanya lewat include
// Bagian form "Pre-order" (dipakai product-create.php dan product-edit.php). Butuh $poOn (bool) dan $poNote (string).
?>
<div>
    <label class="mb-2 block font-medium text-gray-700 text-theme-sm dark:text-gray-300">Pre-order</label>
    <label class="flex items-center gap-3 text-gray-700 dark:text-gray-300">
        <input type="checkbox" name="is_preorder" value="1" <?= $poOn ? 'checked' : '' ?> class="h-5 w-5">
        <span>Produk ini dijual secara pre-order (barang dipesan dulu, datang kemudian)</span>
    </label>
    <input name="preorder_note" type="text" maxlength="255" placeholder="Estimasi (opsional), mis. Tiba ± 2 minggu"
        value="<?= htmlspecialchars($poNote); ?>"
        class="mt-3 w-full rounded-lg border border-gray-300 bg-transparent px-4 py-2.5 text-gray-800 outline-none focus:border-brand-500 dark:border-gray-700 dark:text-white/90">
</div>
