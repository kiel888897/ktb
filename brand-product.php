<?php
require 'admin/config/database.php';
require_once __DIR__ . '/image-helper.php';
require_once __DIR__ . '/variants.php';

/*
|--------------------------------------------------------------------------
| FILTER INPUT
|--------------------------------------------------------------------------
*/
$brand_slug = $_GET['brand'] ?? '';

/*
|--------------------------------------------------------------------------
| GET ALL BRANDS
|--------------------------------------------------------------------------
*/
$brands = $pdo->query("SELECT id, slug, name, description, logo FROM brands ORDER BY name")
    ->fetchAll(PDO::FETCH_ASSOC);

$brand_id = 0;
$current_brand = null;

/*
|--------------------------------------------------------------------------
| GET SELECTED BRAND
|--------------------------------------------------------------------------
*/
if ($brand_slug !== '') {
    $stmt = $pdo->prepare("SELECT id, slug, name, description, logo FROM brands WHERE slug = ?");
    $stmt->execute([$brand_slug]);
    $current_brand = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($current_brand) {
        $brand_id = $current_brand['id'];
    } else {
        include __DIR__ . '/404.php';
        exit;
    }
}

/*
|--------------------------------------------------------------------------
| DEFAULT TO FIRST BRAND
|--------------------------------------------------------------------------
*/
if (!$current_brand && !empty($brands)) {
    $current_brand = $brands[0];
    $brand_id = $current_brand['id'];
}

/*
|--------------------------------------------------------------------------
| GET PRODUCTS
|--------------------------------------------------------------------------
*/
$sql = "
    SELECT
        p.id,
        p.name,
        p.slug,
        p.tagline,
        p.model,
        p.price,
        b.name AS brand_name,
        c.name AS category_name,
        s.name AS subcategory_name,
        (
            SELECT pi.image
            FROM product_images pi
            WHERE pi.product_id = p.id
            ORDER BY pi.is_main DESC, pi.sort_order ASC
            LIMIT 1
        ) AS image
    FROM products p
    JOIN brands b ON b.id = p.brand_id
    JOIN categories c ON c.id = p.category_id
    JOIN subcategories s ON s.id = p.subcategory_id
    WHERE p.is_active = 1
      AND p.brand_id = ?
    ORDER BY p.sort_order ASC, p.id DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute([$brand_id]);
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);
$cardVariants = variants_for($pdo, array_column($products, 'id'));
$cardPreorder = preorder_for($pdo, array_column($products, 'id'));

$site = 'https://www.kusumatrisnabali.com';
$brandName = nice_brand($current_brand['name'] ?? '');
// Merek service center resmi tetap diindeks walau belum punya produk di katalog
$isPartner = false;
try {
    $ps = $pdo->prepare("SELECT COUNT(*) FROM partners WHERE is_active = 1 AND LOWER(name) = LOWER(?)");
    $ps->execute([$brandName]);
    $isPartner = (int) $ps->fetchColumn() > 0;
} catch (Throwable $t) {
    $isPartner = false;
}
$serviceOnly = $isPartner && !$products;

// Teks dan FAQ per merek, disusun hanya dari data katalog dan fakta layanan yang sudah ada di situs
$brandSubcats = array_values(array_unique(array_filter(array_map(fn($p) => trim((string) $p['subcategory_name']), $products))));
$brandModels = array_slice(array_values(array_unique(array_map(fn($p) => trim((string) $p['name']), $products))), 0, 6);
$joinId = function (array $items): string {
    $items = array_values($items);
    if (count($items) <= 1) {
        return (string) ($items[0] ?? '');
    }
    return implode(', ', array_slice($items, 0, -1)) . ' dan ' . end($items);
};
$storeAddress = 'Jl. By Pass Dr. Ir. Soekarno, Banjar Tegal Belodan, Dauh Peken, Tabanan, Bali 82113';
$storeHours = 'Senin sampai Sabtu, pukul 09.00 sampai 17.00 WITA';
$brandAbout = [];
$brandFaqs = [];
// Asal merek (fakta umum, hanya untuk merek yang pasti); menjawab kueri seperti "coocaa produk mana"
$brandOrigins = [
    'tcl' => 'Tiongkok. Perusahaan induknya, TCL, berkantor pusat di Huizhou, Guangdong',
    'iffalcon' => 'Tiongkok. iFFALCON adalah merek TV di bawah grup TCL',
    'hisense' => 'Tiongkok, dengan kantor pusat di Qingdao',
    'coocaa' => 'Tiongkok. Coocaa adalah merek TV pintar yang lahir di Shenzhen dan bernaung di bawah Skyworth Group',
    'changhong' => 'Tiongkok, dari perusahaan Sichuan Changhong di Mianyang',
    'sharp' => 'Jepang. Sharp Corporation didirikan di Osaka dan kini berkantor pusat di Sakai',
    'polytron' => 'Indonesia, dari PT Hartono Istana Teknologi di Kudus, Jawa Tengah',
    'midea' => 'Tiongkok, dengan kantor pusat di Foshan, Guangdong',
    'gree' => 'Tiongkok, dengan kantor pusat di Zhuhai, Guangdong',
    'philips-tv' => 'Belanda. TV Philips dikembangkan dan dipasarkan oleh TP Vision dengan lisensi merek Philips',
    'infinix' => 'Hong Kong, dan merupakan bagian dari Transsion Holdings',
    'lg' => 'Korea Selatan, dari LG Electronics yang berkantor pusat di Seoul',
    'beko' => 'Turki',
    'ariston' => 'Italia',
];
$brandOrigin = $current_brand ? ($brandOrigins[$current_brand['slug']] ?? '') : '';
if ($current_brand && $brandOrigin !== '') {
    $brandAbout[] = $brandName . ' adalah merek asal ' . $brandOrigin . '.';
    $brandFaqs[] = [$brandName . ' produk mana?',
        $brandName . ' adalah merek asal ' . $brandOrigin . '.'
        . ($products ? ' Di Bali, produk ' . $brandName . ' resmi tersedia di Kusuma Trisna Bali, Tabanan.'
            : ($isPartner ? ' Di Bali, Kusuma Trisna Bali di Tabanan adalah service center resmi ' . $brandName . '.' : ''))];
}
if ($current_brand) {
    if ($products) {
        $subcatText = mb_strtolower($joinId($brandSubcats), 'UTF-8');
        $brandAbout[] = 'Di katalog Kusuma Trisna Bali ada ' . count($products) . ' produk ' . $brandName
            . ($subcatText !== '' ? ' untuk kategori ' . $subcatText : '') . '. '
            . 'Model yang tersedia antara lain ' . $joinId($brandModels) . '.';
        $brandAbout[] = 'Stok bisa berubah, jadi tanyakan ketersediaan dan harga lewat WhatsApp 0877-7992-8897 atau datang langsung ke toko kami di Tabanan.';
        $brandFaqs[] = ['Di mana membeli produk ' . $brandName . ' resmi di Tabanan, Bali?',
            'Di Kusuma Trisna Bali, ' . $storeAddress . '. Toko buka ' . $storeHours . '. Stok dan harga bisa ditanyakan lewat WhatsApp 0877-7992-8897.'];
        $brandFaqs[] = ['Produk ' . $brandName . ' apa saja yang tersedia?',
            'Saat ini ada ' . count($products) . ' produk ' . $brandName . ($subcatText !== '' ? ' (' . $subcatText . ')' : '')
            . ', antara lain ' . $joinId($brandModels) . '. Daftar lengkapnya ada di halaman ini.'];
    }
    if ($isPartner) {
        $brandAbout[] = 'Kami ' . ($products ? 'juga ' : '') . 'service center resmi ' . $brandName . '. Barang diperiksa di lokasi Anda; bila masih garansi, barang kami bawa dan suku cadang diajukan ke ' . $brandName . '. Penjemputan gratis di seluruh Bali, atau bawa langsung ke toko.';
        $brandFaqs[] = ['Apakah Kusuma Trisna Bali service center resmi ' . $brandName . '?',
            'Ya. Kami service center resmi ' . $brandName . ' di Tabanan dan melayani penjemputan gratis di seluruh Bali. Hubungi bagian service di 0812-3830-0513 atau WhatsApp 0877-7992-8897.'];
        $brandFaqs[] = ['Bagaimana service ' . $brandName . ' yang masih garansi?',
            'Tim kami mengecek kerusakan di lokasi. Jika masih masuk garansi, barang kami bawa ke kantor, suku cadang diajukan ke ' . $brandName . ', lalu diganti. Progresnya bisa dipantau dengan kode service.'];
        $brandFaqs[] = ['Bagaimana service ' . $brandName . ' yang tidak bergaransi?',
            'Biaya perbaikan kami sampaikan saat pengecekan di lokasi. Jika cocok, barang kami bawa dan perbaiki. Jika tidak cocok, barang tidak dibawa dan tidak ada biaya.'];
    }
}
// Kueri yang muncul di GSC berbentuk "{merek} bali", jadi "{merek} Bali" diletakkan di depan judul.
$page_title = $serviceOnly
    ? "Service Center Resmi {$brandName} Bali di Tabanan | Kusuma Trisna Bali"
    : ($current_brand
    ? ($isPartner
        ? "{$brandName} Bali: Jual & Service Center Resmi | Kusuma Trisna Bali"
        : "{$brandName} Bali: Jual Produk Resmi di Tabanan | Kusuma Trisna Bali")
    : "Brand Produk | Kusuma Trisna Bali");
$canonical = $current_brand
    ? $site . '/brand-product.php?brand=' . rawurlencode($current_brand['slug'])
    : $site . '/brand-product.php';
$brandDesc = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($current_brand['description'] ?? ''))));
$metaDesc = mb_strimwidth(
    $serviceOnly
        ? "Service center resmi {$brandName} di Tabanan, Bali. Penjemputan gratis di seluruh Bali, atau bawa langsung ke toko Kusuma Trisna Bali."
        : ($current_brand
        ? ($isPartner
            ? "{$brandName} di Bali: jual produk resmi dan service center resmi {$brandName} di Tabanan, penjemputan gratis seluruh Bali. "
            : "Jual {$brandName} resmi di Kusuma Trisna Bali, toko elektronik di Tabanan, Bali. ")
            . ($brandDesc !== '' ? $brandDesc : ($brandSubcats ? 'Tersedia ' . mb_strtolower($joinId($brandSubcats), 'UTF-8') . '. ' : '') . 'Tanya stok via WhatsApp.')
        : 'Brand elektronik resmi yang didistribusikan Kusuma Trisna Bali di Tabanan, Bali.'),
    0, 160, '…', 'UTF-8'
);
$ogLogo = brand_logo($current_brand['logo'] ?? '');
$ogImage = $ogLogo
    ? $site . '/admin/uploads/brands/' . rawurlencode(basename($ogLogo))
    : $site . '/assets/products-og.jpg';
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <?php include 'tag-google.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title); ?></title>
    <meta name="description" content="<?= htmlspecialchars($metaDesc); ?>">
    <meta name="robots" content="<?= ($products || $isPartner) ? 'index, follow, max-image-preview:large' : 'noindex, follow' ?>">
    <link rel="canonical" href="<?= htmlspecialchars($canonical); ?>">

    <link rel="icon" href="/assets/favicon.ico">
    <link rel="icon" type="image/png" sizes="32x32" href="/assets/favicon-32.png">
    <link rel="apple-touch-icon" href="/assets/apple-touch-icon.png">
    <meta name="theme-color" content="#c1121f">

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Kusuma Trisna Bali">
    <meta property="og:locale" content="id_ID">
    <meta property="og:title" content="<?= htmlspecialchars($page_title); ?>">
    <meta property="og:description" content="<?= htmlspecialchars($metaDesc); ?>">
    <meta property="og:url" content="<?= htmlspecialchars($canonical); ?>">
    <meta property="og:image" content="<?= htmlspecialchars($ogImage); ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= htmlspecialchars($page_title); ?>">
    <meta name="twitter:description" content="<?= htmlspecialchars($metaDesc); ?>">
    <meta name="twitter:image" content="<?= htmlspecialchars($ogImage); ?>">

    <?php
    include 'schema-store.php';
    $itemList = [];
    foreach (array_values($products) as $n => $p) {
        $itemList[] = [
            '@type' => 'ListItem',
            'position' => $n + 1,
            'url' => $site . '/detail-product.php?slug=' . rawurlencode($p['slug']),
            'name' => $p['name'],
        ];
    }
    jsonld([
        '@context' => 'https://schema.org',
        '@type' => 'CollectionPage',
        'name' => $page_title,
        'url' => $canonical,
        'description' => $metaDesc,
        'isPartOf' => ['@id' => $site . '/#website'],
        'about' => $current_brand ? ['@type' => 'Brand', 'name' => $brandName] : null,
        'provider' => ['@id' => $site . '/#store'],
        'mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => count($itemList), 'itemListElement' => $itemList],
    ]);
    jsonld(breadcrumb_ld(array_filter([
        ['Beranda', $site . '/'],
        ['Produk', $site . '/products.php'],
        $current_brand ? [$brandName, $canonical] : null,
    ])));
    if ($brandFaqs) {
        jsonld([
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn($f) => [
                '@type' => 'Question',
                'name' => $f[0],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]],
            ], $brandFaqs),
        ]);
    }
    ?>

    <script>document.documentElement.classList.add('js');</script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'"><noscript><link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"></noscript>
    <link rel="stylesheet" href="assets/tailwind.css?v=<?= filemtime(__DIR__ . '/assets/tailwind.css'); ?>">
</head>
<?php
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$niceName = function ($n) {
    $n = trim((string) $n);
    return strlen($n) <= 3 ? strtoupper($n) : preg_replace('/\bTv\b/', 'TV', ucwords(strtolower($n), " -"));
};
$arrow = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
$brandNice = $niceName($brandName);
$brandLogo = brand_logo($current_brand['logo'] ?? '') ?? 'assets/img/logo.png';
$waUrl = 'https://wa.me/6287779928897?text=' . rawurlencode('Halo Kusuma Trisna Bali, saya ingin bertanya tentang ' . ($serviceOnly ? 'service ' : 'produk ') . $brandNice . '.');
?>

<body id="top" class="home font-['IBM_Plex_Sans'] antialiased">
    <?php $hbCurrent = 'produk'; include 'header-board.php'; ?>

    <main id="main-content" class="max-w-7xl mx-auto px-4 sm:px-6">

        <nav aria-label="Breadcrumb" class="pt-6 lg:pt-10 t-s text-[var(--soft)]">
            <a href="/" class="hover:text-[var(--ink)]">Beranda</a> /
            <a href="products.php" class="hover:text-[var(--ink)]">Produk</a> /
            <span class="text-[var(--ink)]" aria-current="page"><?= $e($brandNice) ?></span>
        </nav>

        <!-- Merek -->
        <section class="mt-6 grid lg:grid-cols-12 gap-[var(--gap)]">
            <div class="tile lg:col-span-4 aspect-[3/2] lg:aspect-auto lg:min-h-[260px] flex items-center justify-center !p-8">
                <img src="<?= $e(thumb_src($brandLogo, 480)) ?>" alt="Logo <?= $e($brandNice) ?>" class="blend max-h-28 max-w-full object-contain">
            </div>
            <div class="tile lg:col-span-8 flex flex-col justify-between gap-6 lg:!p-10">
                <div>
                    <h1 class="t-h"><?= $serviceOnly ? 'Service center resmi ' . $e($brandNice) : 'Produk ' . $e($brandNice) . ' resmi' ?></h1>
                    <div class="t-s mt-4 max-w-2xl">
                        <?php if ($serviceOnly): ?>
                            Kami service center resmi <?= $e($brandNice) ?> di Tabanan. Penjemputan gratis di seluruh Bali, atau bawa langsung ke toko.
                        <?php elseif (!empty($current_brand['description'])): ?>
                            <?= nl2br($current_brand['description']) ?>
                        <?php else: ?>
                            Produk <?= $e($brandNice) ?> original yang kami salurkan untuk toko dan rumah tangga di Tabanan dan sekitarnya.
                        <?php endif; ?>
                    </div>
                </div>
                <div class="flex flex-wrap gap-[var(--gap)] items-center">
                    <a href="<?= $e($waUrl) ?>" target="_blank" rel="noopener" class="btn"><?= $serviceOnly ? 'Tanya service ' : 'Tanya produk ' ?><?= $e($brandNice) ?></a>
                    <?php if ($isPartner): ?>
                        <a href="services.php" class="px-4 py-3 rounded-[var(--r)] bg-[var(--deep)] text-white font-semibold hover:bg-[#5c0000] transition-colors"><?= $serviceOnly ? 'Lihat alur service' : 'Service center resmi ' . $e($brandNice) ?></a>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <!-- Produk merek -->
        <section class="mt-16 lg:mt-24">
            <div class="flex flex-wrap items-end justify-between gap-4 mb-8">
                <h2 class="t-h"><?= $products ? count($products) . ' produk ' : 'Produk ' ?><?= $e($brandNice) ?></h2>
                <a href="products.php?brand=<?= urlencode($current_brand['slug'] ?? '') ?>" class="link-arrow hover:text-[var(--accent)]">Cari &amp; filter <?= $arrow ?></a>
            </div>
            <?php if (empty($products)): ?>
                <div class="tile py-14 text-center">
                    <p class="t-m">Belum ada produk <?= $e($brandNice) ?> di katalog online</p>
                    <p class="t-s mt-2">Tanyakan langsung, kami bantu cek ketersediaannya.</p>
                    <a href="<?= $e($waUrl) ?>" target="_blank" rel="noopener" class="btn mt-6">Chat WhatsApp</a>
                </div>
            <?php else: ?>
                <ul class="board !grid-cols-2 lg:!grid-cols-3" data-reveal>
                    <?php foreach ($products as $p):
                        $imgPath = !empty($p['image']) ? 'admin/uploads/products/' . $p['image'] : 'assets/img/product-placeholder.webp'; ?>
                        <li>
                            <a href="detail-product.php?slug=<?= urlencode($p['slug']) ?>" class="tile group flex flex-col h-full !p-4 lg:!p-6">
                                <div class="aspect-square flex items-center justify-center p-1 lg:p-3">
                                    <img src="<?= $e(thumb_src($imgPath, 480)) ?>" alt="<?= $e($p['name'] . ' - ' . $brandNice) ?>" loading="lazy" decoding="async"
                                        class="blend max-h-full max-w-full object-contain transition-transform duration-500 group-hover:scale-105">
                                </div>
                                <div class="mt-3 flex-1">
                                    <h3 class="t-m group-hover:text-[var(--accent)] transition-colors"><?= $e($p['name']) ?></h3>
                                    <p class="t-s text-[var(--soft)] mt-1"><?= $e($p['subcategory_name']) ?></p>
                                    <?= price_badge(variant_rows($pdo, $cardVariants[(int) $p['id']] ?? [], $p['price'])) ?>
                                    <?= preorder_badge($cardPreorder, (int) $p['id']) ?>
                                </div>
                                <span class="link-arrow mt-4 t-s">Lihat detail <?= $arrow ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <?php if ($brandAbout || $brandFaqs): ?>
        <!-- Tentang merek dan tanya jawab -->
        <section class="mt-24 lg:mt-32 grid lg:grid-cols-12 gap-10 lg:gap-[var(--gap)]">
            <div class="lg:col-span-5">
                <h2 class="t-h"><?= $e($brandNice) ?> di Kusuma Trisna Bali</h2>
                <?php foreach ($brandAbout as $para): ?>
                    <p class="t-s mt-4 max-w-xl"><?= $e($para) ?></p>
                <?php endforeach; ?>
            </div>
            <?php if ($brandFaqs): ?>
                <div class="lg:col-span-7">
                    <h2 class="t-m">Tanya jawab <?= $e($brandNice) ?></h2>
                    <div class="mt-4 space-y-[var(--gap)]">
                        <?php foreach ($brandFaqs as $i => $f): ?>
                            <details class="bar" <?= $i === 0 ? 'open' : '' ?>>
                                <summary class="!py-3">
                                    <span class="font-semibold"><?= $e($f[0]) ?></span>
                                    <svg class="plus shrink-0" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
                                        <path d="M12 5v14M5 12h14" />
                                    </svg>
                                </summary>
                                <p class="t-s px-[18px] pb-5 max-w-2xl"><?= $e($f[1]) ?></p>
                            </details>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </section>
        <?php endif; ?>

        <!-- Merek lain -->
        <section class="mt-24 lg:mt-32 mb-24 lg:mb-32">
            <h2 class="t-h"><?= count($brands) ?> merek resmi</h2>
            <ul class="mt-8 grid grid-cols-3 sm:grid-cols-4 lg:grid-cols-7 gap-[var(--gap)]">
                <?php foreach ($brands as $b): $on = (int) $b['id'] === (int) $brand_id; ?>
                    <li>
                        <a href="brand-product.php?brand=<?= urlencode($b['slug']) ?>" <?= $on ? 'aria-current="page"' : '' ?>
                            class="tile !p-3 flex items-center justify-center aspect-[3/2] transition-colors <?= $on ? '!bg-[var(--tile-2)] outline outline-2 outline-[var(--ink)] -outline-offset-2' : 'hover:bg-[var(--tile-2)]' ?>"
                            title="Produk <?= $e($niceName($b['name'])) ?>">
                            <?php if ($logoPath = brand_logo($b['logo'])): ?>
                                <img src="<?= $e(thumb_src($logoPath, 240)) ?>" alt="<?= $e($niceName($b['name'])) ?>" loading="lazy" decoding="async" class="blend max-h-full max-w-full object-contain">
                            <?php else: ?>
                                <span class="t-s font-semibold text-center"><?= $e($niceName($b['name'])) ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    </main>

    <?php include 'footer-board.php'; ?>

    <script src="assets/main.js?v=<?= filemtime(__DIR__ . '/assets/main.js'); ?>"></script>
</body>

</html>
