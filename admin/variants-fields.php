<?php
if (!isset($variantRows)) { http_response_code(404); exit; } // hanya lewat include
// Bagian form "Model & Harga" (dipakai product-create.php dan product-edit.php).
// Butuh $variantRows = [[label, harga modal|null], ...] (minimal satu baris, boleh kosong).
$vInput = 'rounded-lg border border-gray-300 bg-transparent px-4 py-2.5 text-gray-800 outline-none focus:border-brand-500 dark:border-gray-700 dark:text-white/90';
?>
<div id="variantBox">
    <label class="mb-2 block font-medium text-gray-700 text-theme-sm dark:text-gray-300">Model &amp; Harga</label>
    <p class="mb-3 text-theme-sm text-gray-500 dark:text-gray-400">
        Satu baris per model (ukuran atau warna), masing-masing dengan harganya sendiri. Isi <strong>harga modal</strong>;
        profit % dari pengaturan perusahaan ditambahkan otomatis di situs. Kosongkan harga bila belum ada.
    </p>
    <div id="variantRows" style="display:grid;gap:12px">
        <?php foreach ($variantRows as $vr): ?>
            <div class="variant-row" style="display:flex;gap:12px;align-items:center">
                <input name="variant_label[]" type="text" placeholder='Model, mis. 43"'
                    value="<?= htmlspecialchars((string) $vr[0]); ?>"
                    class="<?= $vInput ?>" style="flex:1;min-width:0">
                <input name="variant_price[]" type="number" step="0.01" min="0" placeholder="Harga modal (Rp)"
                    value="<?= $vr[1] !== null ? htmlspecialchars(number_format((float) $vr[1], 2, '.', '')) : ''; ?>"
                    class="<?= $vInput ?>" style="width:210px;flex:none">
                <button type="button" class="variant-del rounded-lg border border-gray-300 px-3 py-2.5 text-gray-600 dark:border-gray-700 dark:text-gray-300"
                    title="Hapus baris" aria-label="Hapus baris">&times;</button>
            </div>
        <?php endforeach; ?>
    </div>
    <button type="button" id="variantAdd"
        class="mt-3 inline-flex items-center gap-2 rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">
        + Tambah model
    </button>
</div>
<script>
    (function() {
        var box = document.getElementById('variantRows');
        document.getElementById('variantAdd').addEventListener('click', function() {
            var row = box.querySelector('.variant-row').cloneNode(true);
            row.querySelectorAll('input').forEach(function(i) { i.value = ''; });
            box.appendChild(row);
            row.querySelector('input').focus();
        });
        box.addEventListener('click', function(e) {
            var btn = e.target.closest('.variant-del');
            if (!btn) return;
            var row = btn.closest('.variant-row');
            if (box.querySelectorAll('.variant-row').length > 1) {
                row.remove();
            } else {
                row.querySelectorAll('input').forEach(function(i) { i.value = ''; });
            }
        });
    })();
</script>
