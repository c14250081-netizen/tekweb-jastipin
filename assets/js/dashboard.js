// BAGIAN: Anggota 4
// ALUR: $.ajax ke api/dashboard.php → gambar kartu, grafik, dan daftar tugas
// PENJELASAN:
// File ini mengisi dashboard admin dan jastiper. Datanya diminta ke api/dashboard.php, lalu digambar menjadi kartu, grafik batang, dan daftar tugas.
// Grafiknya dibuat dengan kotak HTML yang tingginya diatur lewat CSS, jadi tidak memakai library grafik tambahan.
// Tombol refresh memanggil fungsi yang sama, jadi angkanya bisa diperbarui tanpa memuat ulang halaman.
// =========================================================
// assets/js/dashboard.js — memuat data dashboard via AJAX ($.ajax)
// Dipakai oleh admin/dashboard.php dan jastiper/dashboard.php
// =========================================================
// Urutannya: minta data, cek status 200, gambar kartu, daftar tugas, grafik, lalu komposisi status order.
function muatDashboard() {
    $.ajax({
        url: BASE_URL + 'api/dashboard.php',
        type: 'GET',
        dataType: 'json',
        success: function (res) {
            if (res.status !== 200) { toast(res.message, 'error'); return; }
            var d = res.data;

            // Kartu statistik utama
            var html = '';
            // satu kotak per kartu. Angka aslinya disimpan di atribut data, dipakai oleh animasiAngka()
            $.each(d.kartu, function (i, k) {
                html += '<div class="stat fade-in' + (i === 0 ? ' bg-slate-800 border-slate-800 text-slate-50' : '') + '">'
                    + '<p class="eyebrow' + (i === 0 ? ' !text-slate-300' : '') + '">' + esc(k.label) + '</p>'
                    + '<p class="mt-3 text-2xl font-semibold tracking-tight angka" data-nilai="' + k.nilai + '" data-uang="' + (k.uang ? 1 : 0) + '">0</p></div>';
            });
            $('#kartu-stat').html(html);
            animasiAngka();

            // Statistik kecil (admin)
            if (d.mini) {
                html = '';
                $.each(d.mini, function (i, m) {
                    html += '<div class="text-center"><p class="text-2xl font-bold">' + m.nilai + '</p><p class="text-xs text-slate-500">' + esc(m.label) + '</p></div>';
                });
                $('#mini-stat').html(html).closest('.card').removeClass('hidden');
            }

            // Daftar tugas
            html = '';
            $.each(d.tugas, function (i, t) {
                html += '<a href="' + BASE_URL + t.url + '" class="flex items-center justify-between px-3 py-3 border-t border-slate-100 first:border-t-0 hover:bg-slate-50 transition-colors">'
                    + '<span class="text-sm ' + (t.nilai ? 'text-slate-800' : 'text-slate-500') + '">' + esc(t.label) + '</span>'
                    + '<span class="text-sm tabular-nums ' + (t.nilai ? 'font-semibold text-orange-600' : 'text-slate-400') + '">' + t.nilai + '</span></a>';
            });
            $('#daftar-tugas').html(html);

            // Grafik batang sederhana (CSS)
            // nilai terbesar = 100%, batang lain dihitung terhadap nilai itu
            var maks = Math.max.apply(null, d.grafik.data.map(function (g) { return g.nilai; })) || 1;
            html = '';
            $.each(d.grafik.data, function (i, g) {
                var tinggi = Math.max(4, Math.round(g.nilai / maks * 100));
                html += '<div class="flex-1 flex flex-col items-center gap-2 group">'
                    + '<span class="text-[10px] text-slate-500 opacity-0 group-hover:opacity-100 transition">' + rupiah(g.nilai) + '</span>'
                    + '<div class="w-full max-w-[44px] h-40 flex items-end"><div class="batang w-full rounded-t-sm bg-brand-300 group-hover:bg-brand-500 transition-all duration-700" style="height:0%" data-h="' + tinggi + '%"></div></div>'
                    + '<span class="text-xs text-slate-500">' + g.label + '</span></div>';
            });
            $('#judul-grafik').text(d.grafik.judul);
            $('#grafik').html(html);
            setTimeout(function () { $('.batang').each(function () { $(this).css('height', $(this).data('h')); }); }, 50);

            // Komposisi status order
            html = '';
            var total = 0;
            $.each(d.status, function (i, s) { total += parseInt(s.jml); });
            $.each(d.status, function (i, s) {
                html += '<div class="flex items-center gap-3"><span class="w-36 shrink-0"><span class="px-2 py-0.5 rounded text-[11px] font-medium border ' + s.kelas + '">' + esc(s.label) + '</span></span>'
                    + '<div class="flex-1 h-1.5 bg-slate-100 overflow-hidden"><div class="h-full bg-brand-500" style="width:' + Math.round(s.jml / total * 100) + '%"></div></div>'
                    + '<span class="w-8 text-right text-sm font-semibold">' + s.jml + '</span></div>';
            });
            $('#status-order').html(html || '<p class="text-sm text-slate-400">Belum ada order.</p>');
            renderIkon();
            $('#waktu-muat').text('Diperbarui ' + new Date().toLocaleTimeString('id-ID'));
        },
        error: function () { toast('Gagal memuat dashboard.', 'error'); }
    });
}

// angka naik dari 0 sampai nilai sebenarnya
function animasiAngka() {
    $('.angka').each(function () {
        var $el = $(this), target = parseFloat($el.data('nilai')), uang = $el.data('uang') == 1;
        $({ n: 0 }).animate({ n: target }, {
            duration: 700,
            step: function (now) { $el.text(uang ? rupiah(now) : Math.round(now)); },
            complete: function () { $el.text(uang ? rupiah(target) : target); }
        });
    });
}

$(function () {
    muatDashboard();
    $('#btn-refresh').on('click', muatDashboard);
});
