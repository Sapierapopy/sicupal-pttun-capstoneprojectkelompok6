/**
 * SICUPAL - assets/js/tanggal.js
 *
 * Semua <input type="date"> diganti kalender flatpickr supaya SELALU tampil
 * DD/MM/YYYY (input tanggal bawaan browser mengikuti bahasa browser, mis.
 * MM/DD/YYYY di Chrome berbahasa Inggris). Nilai yang dikirim ke server tetap
 * YYYY-MM-DD, jadi kode PHP tidak berubah.
 *
 * Di kalender: Sabtu/Minggu berwarna merah muda, hari libur nasional/cuti
 * bersama (dari menu Kelola Hari Libur) berwarna merah + keterangan saat disorot.
 */
(function () {
    // Gaya warna kalender ditanam di sini (tidak bergantung style.css yang bisa tertahan cache)
    function pasangGaya() {
        if (document.getElementById('sicupal-gaya-kalender')) { return; }
        var css =
            '.flatpickr-day.sicupal-akhir-pekan{color:#d93025 !important;}' +
            '.flatpickr-day.sicupal-hari-libur{color:#fff !important;background:#e05252 !important;border-color:#e05252 !important;}' +
            '.flatpickr-day.sicupal-hari-libur:hover{background:#c53d3d !important;border-color:#c53d3d !important;}' +
            '.flatpickr-day.sicupal-akhir-pekan.prevMonthDay,.flatpickr-day.sicupal-akhir-pekan.nextMonthDay,' +
            '.flatpickr-day.sicupal-hari-libur.prevMonthDay,.flatpickr-day.sicupal-hari-libur.nextMonthDay,' +
            '.flatpickr-day.flatpickr-disabled.sicupal-akhir-pekan,.flatpickr-day.flatpickr-disabled.sicupal-hari-libur{opacity:.4;}' +
            '.flatpickr-day.selected,.flatpickr-day.selected:hover{background:#0d2757 !important;border-color:#0d2757 !important;color:#fff !important;}' +
            '.flatpickr-input[readonly]{background-color:#fff;cursor:pointer;}' +
            '.sicupal-ket-kalender{display:flex;gap:12px;padding:6px 10px 8px;font-size:11.5px;color:#5b6b85;border-top:1px solid #eef1f6;}' +
            '.sicupal-ket-kalender i{display:inline-block;width:10px;height:10px;border-radius:50%;margin-right:4px;vertical-align:-1px;}';
        var st = document.createElement('style');
        st.id = 'sicupal-gaya-kalender';
        st.appendChild(document.createTextNode(css));
        document.head.appendChild(st);
    }

    function init() {
        if (!window.flatpickr) { return; }
        pasangGaya();
        if (flatpickr.l10ns && flatpickr.l10ns.id) { flatpickr.localize(flatpickr.l10ns.id); }
        var libur = window.SICUPAL_LIBUR_KALENDER || {};
        var daftar = document.querySelectorAll('input[type="date"]');

        Array.prototype.forEach.call(daftar, function (el) {
            if (el._flatpickr) { return; }
            var fp = flatpickr(el, {
                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: 'd/m/Y',
                allowInput: true,
                disableMobile: true,
                minDate: el.getAttribute('min') || null,
                maxDate: el.getAttribute('max') || null,
                onReady: function (sel, str, inst) {
                    var ket = document.createElement('div');
                    ket.className = 'sicupal-ket-kalender';
                    ket.innerHTML = '<span><i style="background:#e05252"></i>Hari libur / cuti bersama</span><span><b style="color:#d93025">12</b> Sabtu/Minggu</span>';
                    inst.calendarContainer.appendChild(ket);
                },
                onDayCreate: function (dObj, dStr, inst, dayElem) {
                    var d = dayElem.dateObj;
                    var iso = inst.formatDate(d, 'Y-m-d');
                    if (libur[iso]) {
                        dayElem.className += ' sicupal-hari-libur';
                        dayElem.title = libur[iso];
                    } else if (d.getDay() === 0 || d.getDay() === 6) {
                        dayElem.className += ' sicupal-akhir-pekan';
                    }
                }
                // flatpickr sendiri memicu event 'change' & 'input' pada input asli,
                // jadi handler onchange bawaan halaman tetap jalan.
            });
            if (fp.altInput) {
                fp.altInput.placeholder = 'DD/MM/YYYY';
                fp.altInput.required = el.required;
                fp.altInput.disabled = el.disabled;
                if (el.id) { fp.altInput.setAttribute('aria-label', el.id.replace(/_/g, ' ')); }
            }
            // Halaman yang mengubah atribut min/max lewat JS (mis. Cuti Sakit boleh mundur)
            if (window.MutationObserver) {
                new MutationObserver(function () {
                    fp.set('minDate', el.getAttribute('min') || null);
                    fp.set('maxDate', el.getAttribute('max') || null);
                    if (fp.altInput) { fp.altInput.required = el.required; fp.altInput.disabled = el.disabled; }
                }).observe(el, { attributes: true, attributeFilter: ['min', 'max', 'required', 'disabled'] });
            }
        });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
