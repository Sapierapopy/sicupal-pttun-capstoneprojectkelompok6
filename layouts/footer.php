<?php
/**
 * SICUPAL - layouts/footer.php
 * Menutup struktur yang dibuka di layouts/header.php dan memuat JS sidebar (burger mobile).
 */
?>
            <?php echo watermark_html('footer-watermark'); ?>
        </div><!-- /.sicupal-content -->
    </div><!-- /.sicupal-main -->
</div><!-- /.sicupal-wrapper -->

<script>
(function () {
    function elSidebar() { return document.querySelector('.sicupal-sidebar'); }
    function elOverlay() { return document.getElementById('sicupalOverlay'); }

    window.sicupalBukaSidebar = function () {
        var s = elSidebar(), o = elOverlay();
        if (s) { s.classList.add('sicupal-sidebar-terbuka'); }
        if (o) { o.classList.add('sicupal-overlay-aktif'); }
        document.body.style.overflow = 'hidden';
    };

    window.sicupalTutupSidebar = function () {
        var s = elSidebar(), o = elOverlay();
        if (s) { s.classList.remove('sicupal-sidebar-terbuka'); }
        if (o) { o.classList.remove('sicupal-overlay-aktif'); }
        document.body.style.overflow = '';
    };

    // Tutup saat menu dipilih, tekan Esc, atau layar dilebarkan ke desktop
    var s = elSidebar();
    if (s) {
        var links = s.querySelectorAll('a');
        for (var i = 0; i < links.length; i++) {
            links[i].addEventListener('click', window.sicupalTutupSidebar);
        }
    }
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' || e.keyCode === 27) { window.sicupalTutupSidebar(); }
    });
    window.addEventListener('resize', function () {
        if (window.innerWidth > 768) { window.sicupalTutupSidebar(); }
    });
})();
</script>
<!-- Kalender DD/MM/YYYY untuk semua input tanggal (flatpickr, disimpan lokal di assets/vendor) -->
<script>window.SICUPAL_LIBUR_KALENDER = <?php echo json_encode(libur_kalender_js()); ?>;</script>
<script src="<?php echo e(aset_url('assets/vendor/flatpickr/flatpickr.min.js')); ?>"></script>
<script src="<?php echo e(aset_url('assets/vendor/flatpickr/id.js')); ?>"></script>
<script src="<?php echo e(aset_url('assets/js/tanggal.js')); ?>"></script>
</body>
</html>