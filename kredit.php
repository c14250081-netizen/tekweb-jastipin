<?php
// BAGIAN: Anggota 3
// FUNGSI: daftar sumber dan lisensi foto yang dipakai di web
// ALUR: data ditulis di array $kredit → ditampilkan dengan foreach
// PENJELASAN:
// Halaman ini mencantumkan asal foto yang dipakai di web. Foto berlisensi Creative Commons boleh dipakai gratis,
// tapi sebagian besar lisensinya mewajibkan nama pembuatnya disebut. Jadi halaman ini bentuk penghargaan pada hak cipta.
// Datanya hanya daftar tetap, sehingga cukup ditulis sebagai array di PHP dan tidak perlu tabel database.
require_once 'config/koneksi.php';

// Daftar sumber foto contoh (data demo). Semua berlisensi bebas / Creative Commons.
// Lisensi CC BY & CC BY-SA mewajibkan nama pembuat dan lisensinya dicantumkan.
// tiap baris: nama foto, lokasi file, pembuat, lisensi, link sumber
$kredit = [
    ['Kit Kat Matcha', 'barang/kitkat-matcha.jpg', 'Ssu', 'CC BY-SA 4.0', 'https://commons.wikimedia.org/wiki/File:KitKat_Uji_Matcha_chocolate.jpg'],
    ['Sunscreen Anessa Perfect UV', 'barang/anessa-perfect-uv.jpg', 'Yiting', 'CC BY-SA 4.0', 'https://commons.wikimedia.org/wiki/File:Japanese_sunscreen.jpg'],
    ['Tokyo Banana Original', 'barang/tokyo-banana.jpg', '毒島みるく', 'CC0', 'https://commons.wikimedia.org/wiki/File:Tokyo_Banana_(1).jpg'],
    ['Shiroi Koibito Chocolat Blanc', 'barang/shiroi-koibito-pack.jpg', 'François Nguyen', 'CC BY 2.0', 'https://commons.wikimedia.org/wiki/File:Shiroi_Koibito_(2).jpg'],
    ['Shiseido The Collagen Drink', 'barang/shiseido-collagen.jpg', 'Mj-bird', 'CC BY-SA 3.0', 'https://commons.wikimedia.org/wiki/File:SHISEIDO,_The_Collagen_3_types.jpg'],
    ['Royce Nama Chocolate', 'barang/royce-nama-chocolate.jpg', 'Antonio733', 'CC BY-SA 4.0', 'https://commons.wikimedia.org/wiki/File:Royce_chocolate.jpg'],
    ['Album 2NE1 + Goodies', 'barang/album-2ne1.jpg', 'Bludgeoner86 (Flickr)', 'CC BY 2.0', 'https://www.flickr.com/photos/48718829@N00/8615018056'],
    ['Official Lightstick K-Pop', 'barang/lightstick-kpop.jpg', 'failing_angel (Flickr)', 'CC BY-NC-SA 2.0', 'https://www.flickr.com/photos/11561957@N06/52748227435'],
    ['Photocard Set Taeyeon', 'barang/photocard-taeyeon.jpg', 'Only Ũ (Flickr)', 'CC BY-NC-SA 2.0', 'https://www.flickr.com/photos/138594642@N05/40037145202'],
    ['Boneka Hanbok', 'barang/boneka-hanbok.jpg', 'Samuraijohnny', 'CC BY-SA 2.0', 'https://commons.wikimedia.org/wiki/File:Korean_dolls-01.jpg'],
    ['Thai Tea Mix ChaTraMue', 'barang/chatramue-thai-tea.jpg', 'Kontributor Wikimedia Commons', 'CC BY-SA 4.0', 'https://commons.wikimedia.org/w/index.php?curid=157445433'],
    ['Bantal Segitiga Thailand', 'barang/bantal-segitiga.jpg', 'Mattes', 'Public domain', 'https://commons.wikimedia.org/wiki/File:Thai_cushions_souvenir_shop.JPG'],
    ['Dried Mango Premium', 'barang/dried-mango.jpg', 'François Nguyen', 'CC BY 2.0', 'https://commons.wikimedia.org/wiki/File:Dried_mango_(1).jpg'],
    ['Ya Kun Kaya Jam', 'barang/yakun-kaya.jpg', 'Steffen Wurzel', 'CC BY-SA 3.0', 'https://commons.wikimedia.org/wiki/File:KayaSpread.JPG'],
    ['Shiroi Koibito', 'barang/shiroi-koibito.jpg', 'Fk (Japanese Wikipedia)', 'CC BY-SA 3.0', 'https://commons.wikimedia.org/wiki/File:Shiroi_koibito.jpg'],
    ['Boneka Hanbok Pengantin', 'barang/boneka-hanbok-pengantin.jpg', 'Samuraijohnny', 'CC BY-SA 2.0', 'https://commons.wikimedia.org/wiki/File:Korean_wedding_dolls-01.jpg'],
    ['TWG Tea Grand Jasmine', 'barang/twg-grand-jasmine.jpg', 'Yurercsu 023', 'CC BY-SA 4.0', 'https://commons.wikimedia.org/wiki/File:HK_1837_TWG_Tea_%E7%B6%A0%E8%8C%B6_Grand_Jasmine_Tea_in_March_2018_Lnv2_01.jpg'],
    ['Egg Roll Hong Kong', 'barang/egg-roll-hk.jpg', 'Benjwong', 'Public domain', 'https://commons.wikimedia.org/wiki/File:HKBiscuitroll.jpg'],
    ['Cover Tokyo (Shibuya)', 'trip/tokyo.jpg', 'Joli Rumi', 'CC BY-SA 4.0', 'https://commons.wikimedia.org/wiki/File:Shibuya_crossing_at_night,_Tokyo,_Japan.jpg'],
    ['Cover Seoul (Myeongdong)', 'trip/seoul.jpg', 'lumoplank', 'CC0', 'https://commons.wikimedia.org/wiki/File:Myeongdong,_Seoul_-_Myeongdong3165.jpg'],
    ['Cover Bangkok', 'trip/bangkok.jpg', 'Piyatad', 'CC BY-SA 3.0', 'https://commons.wikimedia.org/wiki/File:Chao_Phraya_River_Skyline_-_panoramio.jpg'],
    ['Cover Singapura', 'trip/singapura.jpg', '-jkb-', 'CC BY-SA 3.0', 'https://commons.wikimedia.org/wiki/File:Singapore_Skyline_Marina_Bay_Sands.jpg'],
    ['Cover Osaka (Dotonbori)', 'trip/osaka.jpg', 'Sakai Yayoi', 'CC0', 'https://commons.wikimedia.org/wiki/File:Osaka_Dotonbori_yoru.jpg'],
    ['Cover Kuala Lumpur', 'trip/kualalumpur.jpg', 'Bruce Poon', 'CC BY-SA 4.0', 'https://commons.wikimedia.org/wiki/File:Petronas_twin_towers_at_night.jpg'],
    ['Cover Hong Kong', 'trip/hongkong.jpg', 'Wilfredor', 'CC0', 'https://commons.wikimedia.org/wiki/File:Victoria_Harbour_skyscrapers.jpg'],
];

$judul = 'Kredit Foto';
include 'includes/header.php';
?>
<section class="max-w-5xl mx-auto px-4 py-12">
    <p class="eyebrow">Atribusi</p>
    <h1 class="mt-2 text-3xl font-semibold tracking-tight">Kredit foto</h1>
    <p class="mt-2 text-slate-600 max-w-2xl">Foto barang dan kota pada data demo diambil dari Wikimedia Commons dan Flickr dengan lisensi Creative Commons atau domain publik. Terima kasih kepada para fotografernya. Foto yang diupload jastiper sendiri tidak termasuk daftar ini.</p>

    <div class="mt-8 card overflow-hidden">
        <div class="scroll-x">
            <table class="tabel">
                <thead><tr><th>Foto</th><th>Dipakai untuk</th><th>Pembuat</th><th>Lisensi</th><th>Sumber</th></tr></thead>
                <tbody>
                    <?php // satu baris tabel per foto ?>
                    <?php foreach ($kredit as [$label, $file, $pembuat, $lisensi, $sumber]): ?>
                        <tr>
                            <td><img src="<?= e(foto_url($file)) ?>" alt="<?= e($label) ?>" class="w-16 h-12 object-cover rounded" loading="lazy"></td>
                            <td class="font-medium"><?= e($label) ?></td>
                            <td><?= e($pembuat) ?></td>
                            <td class="whitespace-nowrap"><?= e($lisensi) ?></td>
                            <td><a href="<?= e($sumber) ?>" target="_blank" rel="noopener" class="text-brand-600 underline underline-offset-2">Lihat</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <h2 class="mt-12 text-xl font-semibold tracking-tight">Foto beranda (dari tim)</h2>
    <p class="mt-1 text-sm text-slate-600 max-w-2xl">Foto kolase di bagian atas beranda dan foto haul jastip disediakan oleh tim JastipIn sebagai contoh barang titipan.</p>
    <div class="mt-4 flex flex-wrap gap-3">
        <?php foreach ([
            ['hero/snack-jepang.webp', 'Snack Jepang', ''], ['hero/lightstick-kpop.webp', 'Lightstick & photocard', ''],
            ['hero/boneka-sanrio.webp', 'Boneka Sanrio', ''], ['hero/alat-tulis-korea.webp', 'Alat tulis Korea', ''],
            ['hero/skincare-korea.webp', 'Skincare Korea', ''], ['hero/fashion-bangkok.webp', 'Fashion Bangkok', ''],
            ['hero/fashion-korea.webp', 'Fashion Korea', 'Foto: @kkhawpudd (Lemon8)'],
            ['haul/haul-bangkok.webp', 'Haul Bangkok', ''], ['haul/haul-jepang.webp', 'Haul Jepang', ''], ['hero/paket-dikirim.webp', 'Paket dikirim', ''],
        ] as [$file, $label, $kredit_foto]): ?>
            <figure class="w-28">
                <img src="<?= e(foto_url($file)) ?>" alt="<?= e($label) ?>" class="w-28 h-20 object-cover rounded" loading="lazy">
                <figcaption class="mt-1 text-xs text-slate-600"><?= e($label) ?><?php if ($kredit_foto): ?><br><span class="text-slate-500"><?= e($kredit_foto) ?></span><?php endif; ?></figcaption>
            </figure>
        <?php endforeach; ?>
    </div>
</section>
<?php include 'includes/footer.php'; ?>
