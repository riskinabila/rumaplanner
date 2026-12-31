// Kalender "Cek Ketersediaan" - Ruma Planner
// Pakai: <div class="kal" data-url="...kalender-data.php" data-target="#idInputTanggal"></div>
// data-target (opsional): input date yang diisi saat tanggal diklik.
(function () {
    const NAMA_BULAN = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    const NAMA_HARI  = ['MIN','SEN','SEL','RAB','KAM','JUM','SAB'];

    const pad = n => String(n).padStart(2, '0');
    const fmt = (y, m, d) => y + '-' + pad(m + 1) + '-' + pad(d);

    function init(el) {
        const url    = el.dataset.url;
        const target = el.dataset.target ? document.querySelector(el.dataset.target) : null;
        const now    = new Date();
        let y = now.getFullYear(), m = now.getMonth();
        let data = { status: {}, minDate: fmt(y, m, now.getDate()) };
        let dipilih = target && target.value ? target.value : '';

        async function muat() {
            try {
                const r = await fetch(url + '?bulan=' + y + '-' + pad(m + 1));
                data = await r.json();
            } catch (e) { data.status = {}; }
            gambar();
        }

        function gambar() {
            const hariPertama = new Date(y, m, 1).getDay();
            const jmlHari     = new Date(y, m + 1, 0).getDate();
            let html = '<div class="kal-head"><button type="button" class="kal-nav" data-aksi="prev" aria-label="Bulan sebelumnya">&lsaquo;</button>'
                     + '<div class="kal-judul">' + NAMA_BULAN[m] + ' ' + y + '</div>'
                     + '<button type="button" class="kal-nav" data-aksi="next" aria-label="Bulan berikutnya">&rsaquo;</button></div>'
                     + '<div class="kal-grid">';
            NAMA_HARI.forEach(h => html += '<div class="kal-hari">' + h + '</div>');
            for (let i = 0; i < hariPertama; i++) html += '<div></div>';
            for (let d = 1; d <= jmlHari; d++) {
                const tgl = fmt(y, m, d);
                const st  = data.status[tgl] || 'ok';
                const lewat = tgl < data.minDate;
                let cls = 'kal-tgl';
                if (lewat) cls += ' kal-lewat';
                else if (st === 'full') cls += ' kal-full';
                else if (st === 'pending') cls += ' kal-pending';
                else cls += ' kal-ok';
                if (tgl === dipilih && !lewat && st !== 'full') cls += ' kal-dipilih';
                const bisa = !lewat && st !== 'full';
                html += '<button type="button" class="' + cls + '" data-tgl="' + tgl + '"' + (bisa ? '' : ' disabled') + '>' + d + '</button>';
            }
            html += '</div>'
                  + '<div class="kal-legend"><span><i class="kal-dot kal-ok"></i>Tersedia</span>'
                  + '<span><i class="kal-dot kal-full"></i>Full Booked</span>'
                  + '<span><i class="kal-dot kal-pending"></i>Pending</span>'
                  + (target ? '<span><i class="kal-dot kal-dipilih"></i>Dipilih</span>' : '') + '</div>';
            el.innerHTML = html;
        }

        el.addEventListener('click', e => {
            const nav = e.target.closest('[data-aksi]');
            if (nav) {
                m += nav.dataset.aksi === 'next' ? 1 : -1;
                if (m > 11) { m = 0; y++; } else if (m < 0) { m = 11; y--; }
                muat();
                return;
            }
            const btn = e.target.closest('.kal-tgl');
            if (btn && !btn.disabled && target) {
                dipilih = btn.dataset.tgl;
                target.value = dipilih;
                target.dispatchEvent(new Event('change', { bubbles: true }));
                gambar();
            }
        });

        // Kalau input tanggal diubah manual, kalender ikut menandai
        if (target) target.addEventListener('change', () => {
            if (target.value !== dipilih) { dipilih = target.value; gambar(); }
        });

        muat();
    }

    document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('.kal').forEach(init));
})();
