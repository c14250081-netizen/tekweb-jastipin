<?php
// BAGIAN: Anggota 3
// ALUR: menutup layout → memuat app.js → mencetak script khusus halaman ($script_halaman)
// PENJELASAN:
// File ini menutup halaman yang dibuka oleh header.php: bagian bawah web, file JavaScript, lalu penutup tag HTML.
// JavaScript sengaja ditaruh paling bawah supaya isi halaman tampil dulu dan elemennya sudah ada saat JavaScript mencarinya.
// Halaman yang punya JavaScript sendiri menyimpannya di variabel $script_halaman, lalu file ini yang mencetaknya setelah app.js.
// Halaman login tidak memakai bagian bawah web, caranya dengan mengisi $tanpa_footer = true.
// =========================================================
// includes/footer.php — penutup layout + script
// =========================================================
?>
<?php if (($layout ?? 'publik') === 'dashboard'): ?>
    </main>
</div>
<?php else: ?>
</main>
<?php if (empty($tanpa_footer)): ?>
<footer class="mt-24 bg-slate-800 text-slate-100">
    <div class="max-w-6xl mx-auto px-4 pt-16 pb-8">
        <div class="grid gap-10 md:grid-cols-[1.6fr_1fr_1fr]">
            <div>
                <p class="font-serif text-5xl leading-none">jastip<span class="text-brand-300">in</span><span class="text-green-300">.</span></p>
                <p class="mt-4 font-serif italic text-2xl text-brand-300">Your Needs, Our Care.</p>
                <p class="mt-2 text-slate-300 max-w-sm leading-relaxed">Jasa titip dengan rekening bersama. Harga pasti sejak checkout, dana ditahan sampai barang diterima.</p>
            </div>
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-400 mb-4">Jelajah</p>
                <ul class="space-y-2 text-sm">
                    <li><a href="<?= url('index.php') ?>" class="hover:text-green-300">Trip Open PO</a></li>
                    <li><a href="<?= url('lacak.php') ?>" class="hover:text-green-300">Lacak Order</a></li>
                    <li><a href="<?= url('tentang.php') ?>" class="hover:text-green-300">Cara Kerja</a></li>
                    <li><a href="<?= url('register.php?role=jastiper') ?>" class="hover:text-green-300">Jadi Jastiper</a></li>
                    <li><a href="<?= url('kredit.php') ?>" class="hover:text-green-300">Kredit Foto</a></li>
                </ul>
            </div>
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-400 mb-4">Rekening bersama</p>
                <p class="font-serif text-2xl"><?= REK_PLATFORM_BANK ?> <?= REK_PLATFORM_NO ?></p>
                <p class="mt-1 text-sm text-slate-300"><?= REK_PLATFORM_NAMA ?></p>
            </div>
        </div>
        <div class="mt-14 pt-6 border-t border-slate-700 flex flex-col sm:flex-row justify-between gap-2 text-xs text-slate-400">
            <p>© <?= date('Y') ?> JastipIn · Proyek Teknologi Web</p>
            <p>Rekening bersama di proyek ini adalah simulasi.</p>
        </div>
    </div>
</footer>
<?php endif; ?>
<?php endif; ?>

<?php // app.js dimuat dulu, baru script khusus halaman, karena script halaman memakai fungsi dari app.js ?>
<script src="<?= url('assets/js/app.js') . '?v=' . filemtime(ROOT_PATH . '/assets/js/app.js') ?>"></script>
<?php if (!empty($script_halaman)) echo $script_halaman; ?>
</body>
</html>
