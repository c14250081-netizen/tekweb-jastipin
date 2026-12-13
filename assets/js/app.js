// BAGIAN: Anggota 3
// ALUR: dimuat di semua halaman lewat includes/footer.php
// PENJELASAN:
// File ini berisi JavaScript yang dipakai semua halaman: format rupiah, pesan kecil di pojok (toast), angka keranjang,
// mode gelap, menu di HP, konfirmasi sebelum hapus, filter tabel, tab, dan preview gambar sebelum di-upload.
// Sebagian besar memakai jQuery, yaitu library yang membuat JavaScript lebih pendek. Tanda $('#id') berarti ambil elemen dengan id itu.
// Filter tabel dikerjakan di browser, jadi hasilnya langsung muncul tanpa bertanya ke server dan tanpa reload halaman.
// =========================================================
// assets/js/app.js — JavaScript & jQuery yang dipakai bersama
// =========================================================

// Format angka ke Rupiah (JavaScript murni)
// Versi JavaScript dari rupiah() di PHP, dipakai saat total berubah langsung di layar tanpa memuat ulang halaman.
function rupiah(angka) {
    // regex di bawah menyisipkan titik setiap 3 angka: 150000 → 150.000
    angka = Math.round(Number(angka) || 0);
    return (angka < 0 ? '-' : '') + 'Rp' + Math.abs(angka).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

// Escape teks sebelum disisipkan ke HTML
// versi JavaScript dari e() di PHP: mencegah XSS saat data dimasukkan ke HTML
function esc(teks) {
    return $('<div>').text(teks == null ? '' : String(teks)).html();
}

// Notifikasi toast
// .text(pesan) dipakai, bukan .html(), supaya isi pesan selalu dianggap tulisan biasa.
function toast(pesan, tipe) {
    tipe = tipe || 'success';
    var $t = $('<div class="toast toast-' + tipe + '"></div>').text(pesan);
    $('#toast-wrap').append($t);
    // toast hilang sendiri setelah 3,5 detik
    setTimeout(function () { $t.fadeOut(300, function () { $(this).remove(); }); }, 3500);
}

// Update badge jumlah keranjang di navbar
function setBadgeKeranjang(jumlah) {
    var $b = $('#badge-keranjang');
    // angka 0 → badge disembunyikan
    $b.text(jumlah).toggleClass('hidden', !jumlah);
}

function renderIkon() {
    if (window.lucide) lucide.createIcons();
}

// $(function(){...}) = jalankan setelah halaman selesai dimuat
$(function () {
    renderIkon();

    // Dark mode: tambah/hapus class "dark" di <html>, simpan pilihan di localStorage
    // localStorage = penyimpanan kecil di browser yang tidak hilang saat browser ditutup, jadi pilihan tema diingat.
    $('#btn-tema').on('click', function () {
        // toggle() memasang / melepas class "dark", lalu pilihannya diingat di localStorage browser
        var gelap = document.documentElement.classList.toggle('dark');
        try { localStorage.setItem('tema', gelap ? 'gelap' : 'terang'); } catch (e) {}
    });

    // Toast dari PHP (flash) hilang otomatis
    setTimeout(function () { $('#toast-wrap .toast').fadeOut(400); }, 4000);

    // Dropdown user
    $('#btn-user').on('click', function (e) {
        e.stopPropagation();
        $('#menu-user').toggleClass('hidden');
    });
    $(document).on('click', function () { $('#menu-user').addClass('hidden'); });

    // Menu mobile (publik)
    $('#btn-nav-mobile').on('click', function () { $('#nav-mobile').slideToggle(150); });

    // Sidebar mobile (dashboard)
    $('#btn-sidebar, #sidebar-overlay').on('click', function () {
        $('#sidebar').toggleClass('-translate-x-full');
        $('#sidebar-overlay').toggleClass('hidden');
    });

    // Konfirmasi sebelum hapus / batal (wajib confirm())
    // form cukup diberi atribut data-confirm="...". Kalau user klik Batal, form tidak terkirim
    // return false membatalkan pengiriman form. Jadi tombol hapus di semua halaman otomatis punya konfirmasi, cukup lewat satu atribut.
    $(document).on('submit', 'form[data-confirm]', function () {
        return confirm($(this).data('confirm'));
    });

    // ---- Filter & pencarian tabel dengan jQuery ----
    // <input data-cari="#idTabel">  → cari teks di semua kolom
    // <select data-saring="#idTabel" data-kolom="status"> → filter berdasarkan data-status pada <tr>
    // Cara kerjanya: baca kata yang diketik dan pilihan dropdown, periksa tiap baris tabel, lalu tampilkan hanya yang cocok dengan semuanya.
    function saringTabel(tabel) {
        var $tabel = $(tabel);
        var kata = ($('[data-cari="' + tabel + '"]').val() || '').toLowerCase();
        var filter = {};
        $('[data-saring="' + tabel + '"]').each(function () {
            if ($(this).val()) filter[$(this).data('kolom')] = $(this).val();
        });
        // cek setiap baris tabel: tampilkan yang cocok, sembunyikan yang tidak (tanpa ke server)
        var tampil = 0;
        $tabel.find('tbody tr[data-baris]').each(function () {
            var $tr = $(this), cocok = $tr.text().toLowerCase().indexOf(kata) > -1;
            $.each(filter, function (kolom, nilai) {
                if (String($tr.data(kolom)) !== String(nilai)) cocok = false;
            });
            $tr.toggle(cocok);
            if (cocok) tampil++;
        });
        $tabel.find('tr.baris-kosong').toggle(tampil === 0);
    }
    $(document).on('keyup input', '[data-cari]', function () { saringTabel($(this).data('cari')); });
    $(document).on('change', '[data-saring]', function () { saringTabel($(this).data('saring')); });

    // Klik tab = semua panel disembunyikan, lalu panel yang dipilih ditampilkan. Tab terakhir diingat, jadi setelah refresh tetap di tab itu.
    // ---- Tab sederhana ----
    $(document).on('click', '[data-tab]', function () {
        var grup = $(this).data('grup') || 'tab';
        $('[data-grup="' + grup + '"]').removeClass('tab-aktif');
        $(this).addClass('tab-aktif');
        $('.' + grup + '-panel').addClass('hidden');
        $('#' + $(this).data('tab')).removeClass('hidden');
        try { localStorage.setItem('tab_' + grup + location.pathname + location.search, $(this).data('tab')); } catch (e) {}
    });
    $('[data-grup]').first().each(function () {
        var grup = $(this).data('grup'), simpan = null;
        try { simpan = localStorage.getItem('tab_' + grup + location.pathname + location.search); } catch (e) {}
        if (location.hash && $('[data-tab="' + location.hash.substring(1) + '"]').length) simpan = location.hash.substring(1);
        if (simpan && $('[data-tab="' + simpan + '"]').length) $('[data-tab="' + simpan + '"]').trigger('click');
    });

    // Preview gambar sebelum upload
    $(document).on('change', 'input[type=file][data-preview]', function () {
        var target = $(this).data('preview'), file = this.files && this.files[0];
        if (!file) return;
        var reader = new FileReader();
        // FileReader membaca gambar di browser, jadi preview muncul sebelum file di-upload
        reader.onload = function (ev) { $(target).attr('src', ev.target.result).removeClass('hidden'); };
        reader.readAsDataURL(file);
    });
});
