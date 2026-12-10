{{-- Header tabel Stok Opname membeku saat di-scroll (dipakai show & create/edit).
     Sama dgn Pencatatan Harian: .table-responsive memakai overflow-x, jadi sticky top
     hanya bekerja terhadap kotak scroll terdekat — kotaknya dibuat setinggi layar.
     Baris header ke-2 (Dus/Pack/Pcs) menempel di bawah baris ke-1; tingginya (--so-h1)
     diukur oleh script. --}}
@push('styles')
<style>
.so-scroll {
    /* 72px = padding kartu & halaman di bawah tabel + sedikit napas, supaya saat
       halaman mentok bawah header tidak tertutup topbar */
    max-height: calc(100vh - var(--topbar-height, 56px) - 72px);
    overflow: auto;
}
/* border-collapse: collapse membuat garis sel milik tabel (tidak ikut menempel),
   sehingga teks baris yang di-scroll tembus di sela garis header */
.so-table { border-collapse: separate; border-spacing: 0; }
.so-table thead th { position: sticky; top: 0; z-index: 3; }
.so-table thead tr:nth-child(2) th { top: var(--so-h1, 0px); }
@media print {
    .so-scroll { max-height: none !important; overflow: visible !important; }
    .so-table thead th { position: static !important; }
}
</style>
@endpush

@push('scripts')
<script>
(function () {
    document.querySelectorAll('.so-table').forEach(function (t) {
        if (!t.tHead || !t.tHead.rows[0]) return;
        var box = t.closest('.so-scroll');
        function ukur() {
            t.style.setProperty('--so-h1', t.tHead.rows[0].getBoundingClientRect().height + 'px');
            if (!box) return;
            box.style.scrollPaddingTop = t.tHead.getBoundingClientRect().height + 'px';
            // Tinggi kotak = layar − topbar − isi halaman DI BAWAH tabel (catatan, tombol
            // simpan, dst). Dengan begitu saat halaman mentok bawah, kotak masih utuh di
            // bawah topbar & header-nya tidak tertutup.
            var r = box.getBoundingClientRect();
            var bawah = document.documentElement.scrollHeight - (r.bottom + window.scrollY);
            var topbar = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--topbar-height')) || 56;
            box.style.maxHeight = Math.max(300, window.innerHeight - topbar - bawah - 8) + 'px';
        }
        ukur();
        window.addEventListener('resize', ukur);
        if (window.ResizeObserver) new ResizeObserver(ukur).observe(t.tHead);
    });
})();
</script>
@endpush
