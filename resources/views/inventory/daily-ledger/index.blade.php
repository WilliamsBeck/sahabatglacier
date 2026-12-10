@extends('layouts.app')
@section('title', 'Pencatatan Harian')

@section('content')
<div class="page-header d-flex justify-content-between align-items-center">
    <div>
        <h4 class="page-title">Pencatatan Harian</h4>
        <p class="text-muted small mb-0">Rekap pemakaian &amp; pembelian bahan per hari</p>
    </div>
    @if(request('store_id'))
    <div class="d-flex gap-2">
        @php
            $tplParams = ['store_id' => request('store_id'), 'month' => request('month', date('n')), 'year' => request('year', date('Y'))];
        @endphp
        <a href="{{ route('inventory.daily-ledger.export-template', $tplParams) }}"
           class="btn btn-outline-success">
            <i class="bi bi-file-earmark-excel me-1"></i>Download Template
        </a>
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalImportUsage">
            <i class="bi bi-upload me-1"></i>Import Excel
        </button>
    </div>
    @endif
</div>

{{-- ═══════════ MODAL IMPORT EXCEL ═══════════ --}}
@if(request('store_id'))
<div class="modal fade" id="modalImportUsage" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('inventory.daily-ledger.import-usage') }}" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="store_id" value="{{ request('store_id') }}">
            <input type="hidden" name="month"    value="{{ request('month', date('n')) }}">
            <input type="hidden" name="year"     value="{{ request('year', date('Y')) }}">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-upload me-2"></i>Import Pemakaian Harian</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info small py-2">
                        <i class="bi bi-info-circle me-1"></i>
                        <strong>Cara pakai:</strong>
                        <ol class="mb-0 mt-1 ps-3">
                            <li>Klik <strong>"Download Template"</strong> dulu untuk dapat file Excel</li>
                            <li>Buka file di Excel, isi qty pemakaian di kolom tanggal (1–31)</li>
                            <li>Simpan file, lalu upload di sini</li>
                            <li>Cell kosong = tidak ada pemakaian (data lama yang sudah ada akan dihapus)</li>
                        </ol>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Pilih File Excel <span class="text-danger">*</span></label>
                        <input type="file" name="file" class="form-control" accept=".xlsx,.xls" required>
                        <div class="form-text">Format: .xlsx atau .xls — pastikan struktur kolom sama dengan template.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-upload me-1"></i>Upload &amp; Import
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
@endif

{{-- FORM FILTER --}}
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end" id="ledgerFilterForm">
            <div class="col-md-4">
                <label class="form-label small fw-semibold mb-1">Toko</label>
                <select name="store_id" class="form-select form-select-sm" required>
                    <option value="">— Pilih Toko —</option>
                    @foreach($stores as $s)
                        <option value="{{ $s->id }}" {{ request('store_id') == $s->id ? 'selected' : '' }}>
                            {{ $s->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Bulan</label>
                <select name="month" class="form-select form-select-sm">
                    @foreach(['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'] as $i => $bln)
                        <option value="{{ $i+1 }}" {{ request('month', date('n')) == $i+1 ? 'selected' : '' }}>{{ $bln }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Tahun</label>
                <select name="year" class="form-select form-select-sm">
                    @for($y = date('Y'); $y >= date('Y')-3; $y--)
                        <option value="{{ $y }}" {{ request('year', date('Y')) == $y ? 'selected' : '' }}>{{ $y }}</option>
                    @endfor
                </select>
            </div>
            {{-- Ditampilkan lewat tombol (bukan auto-submit saat ganti filter) supaya
                 tidak memuat ulang halaman berat ini setiap kali dropdown disentuh. --}}
            {{-- Didorong ke paling kanan (ms-auto); tinggi disamakan dgn kotak isian --}}
            <div class="col-md-auto ms-md-auto">
                <button type="submit" class="btn btn-primary btn-sm px-4" style="height:36px">
                    <i class="bi bi-search me-1"></i>Tampilkan
                </button>
            </div>
        </form>
    </div>
</div>

@if($tableData === false)
    <div class="text-center py-5 text-muted">
        <i class="bi bi-calendar3 fs-1 d-block mb-2"></i>
        Pilih toko, bulan, dan tahun untuk menampilkan data.
    </div>

@elseif(count($tableData) === 0)
    <div class="alert alert-info">Tidak ada data untuk periode ini.</div>

@else
@php
    $monthNames = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];

    // Helper: base → DUS (1 desimal jika ada sisa)
    $toDus = function($base, $packaging) {
        if ($base <= 0) return '';
        if (!$packaging || !$packaging->crate_to_pack || !$packaging->pack_to_base) return '';
        $ctb = $packaging->crate_to_pack * $packaging->pack_to_base;
        if ($ctb <= 0) return '';
        $v = $base / $ctb;
        // Tetap tampilkan nilai kecil (mis. waste 1 pack dari dus besar) — pakai 2 desimal.
        return $v >= 0.005 ? round($v, 2) : '';
    };

    // Helper: base → DUS+PACK array untuk stok awal/akhir
    $toDusPack = function($base, $packaging) {
        // Tangani negatif: hitung pada nilai mutlak lalu beri tanda minus.
        $neg = $base < 0;
        $b   = abs($base);
        if (!$packaging || !$packaging->crate_to_pack || !$packaging->pack_to_base) {
            $p = (int)round($b);
            return ['dus' => 0, 'pack' => $neg ? -$p : $p, 'base' => 0.0];
        }
        $ctb  = $packaging->crate_to_pack * $packaging->pack_to_base;
        if ($ctb <= 0) {
            $p = (int)round($b);
            return ['dus' => 0, 'pack' => $neg ? -$p : $p, 'base' => 0.0];
        }
        $dus  = (int)floor($b / $ctb);
        $pack = (int)floor(($b - $dus * $ctb) / $packaging->pack_to_base);
        $rem  = $b - $dus * $ctb - $pack * $packaging->pack_to_base;
        return ['dus' => $neg ? -$dus : $dus, 'pack' => $neg ? -$pack : $pack,
                'base' => $neg ? -$rem : $rem];
    };

    $sectionLabels = [
        'zhisheng' => 'PEMBELIAN ZHISHENG',
        'supplier' => 'PEMBELIAN SUPPLIER',
        'int_in'   => 'PEMBELIAN INTERNAL',
        'int_out'  => 'PENJUALAN INTERNAL',
        'waste'    => 'WASTE',
    ];

    $sectionH1 = [
        'zhisheng' => '#1a4a6b', 'supplier' => '#1a4a6b',
        'int_in'   => '#1a4a6b', 'int_out'  => '#7b2d3a',
        'waste'    => '#6d3a00',
    ];
    $sectionH2 = [
        'zhisheng' => '#2980b9', 'supplier' => '#2980b9',
        'int_in'   => '#2980b9', 'int_out'  => '#c0392b',
        'waste'    => '#c06a00',
    ];
    $sectionCell = [
        'zhisheng' => '#e8f4fd', 'supplier' => '#e8f4fd',
        'int_in'   => '#e8f4fd', 'int_out'  => '#fde8ea',
        'waste'    => '#fff3e0',
    ];

    $saveUrl = route('inventory.daily-ledger.save-usage');
    $csrf    = csrf_token();
@endphp

{{-- JUDUL --}}
<div class="mb-2 d-flex justify-content-between align-items-center">
    <div class="text-muted small">
        Toko: <strong>{{ $store->name }}</strong> &nbsp;|&nbsp;
        Periode: <strong>{{ $monthNames[$month] }} {{ $year }}</strong>
        @if($prevOpname)
            &nbsp;|&nbsp;
            <span class="badge bg-success">
                <i class="bi bi-clipboard-check me-1"></i>
                Stok awal dari SO {{ \Carbon\Carbon::create($prevOpname->period_year, $prevOpname->period_month, 1)->isoFormat('MMMM Y') }}
            </span>
        @else
            &nbsp;|&nbsp;
            <span class="badge bg-secondary">
                <i class="bi bi-exclamation-triangle me-1"></i>
                Tidak ada opname akhir bulan lalu
            </span>
        @endif
    </div>
    <div class="d-flex gap-2 align-items-center">
        <span class="text-muted small d-none d-md-inline" title="Klik-tahan lalu seret untuk memilih banyak sel, tekan Delete untuk mengosongkan. Esc untuk batal.">
            <i class="bi bi-grid-3x3-gap me-1"></i>Seret pilih blok · Delete = hapus
        </span>
        <span id="saveStatus" class="text-muted small"></span>
        <button id="btnToggleReorder" type="button" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-arrows-move me-1"></i> Atur Urutan
        </button>
        <button id="btnResetOrder" type="button" class="btn btn-outline-secondary btn-sm" title="Reset ke urutan default (kategori)">
            <i class="bi bi-arrow-counterclockwise"></i>
        </button>
    </div>
</div>

{{-- Banner lock / grace period / extension --}}
@if($approvedExtension)
<div class="alert alert-success py-2 small mb-2 d-flex align-items-center gap-2">
    <i class="bi bi-unlock-fill"></i>
    <span>
        Perpanjangan edit <strong>disetujui</strong> — data <strong>{{ $monthNames[$month] }} {{ $year }}</strong>
        dapat diedit hingga <strong>{{ $approvedExtension->new_lock_until->isoFormat('D MMMM Y') }}</strong>.
    </span>
</div>
@elseif($isLocked)
    @if($editRequest && $editRequest->isPending())
    <div class="alert alert-info py-2 small mb-2 d-flex align-items-center gap-2">
        <i class="bi bi-hourglass-split"></i>
        <span>
            Data <strong>{{ $monthNames[$month] }} {{ $year }}</strong> terkunci.
            Request perpanjangan <strong>sedang menunggu persetujuan</strong> Super Admin
            (+{{ $editRequest->extra_days }} hari diminta).
        </span>
    </div>
    @elseif($editRequest && $editRequest->isRejected())
    <div class="alert alert-danger py-2 small mb-2 d-flex justify-content-between align-items-center">
        <span>
            <i class="bi bi-lock-fill me-1"></i>
            Data <strong>{{ $monthNames[$month] }} {{ $year }}</strong> terkunci.
            Request sebelumnya <strong>ditolak</strong>
            @if($editRequest->admin_notes) — "{{ $editRequest->admin_notes }}"@endif.
        </span>
        <button class="btn btn-outline-danger btn-sm ms-3 flex-shrink-0"
                data-bs-toggle="modal" data-bs-target="#modalRequestEdit">
            <i class="bi bi-send me-1"></i>Request Lagi
        </button>
    </div>
    @else
    <div class="alert alert-secondary py-2 small mb-2 d-flex justify-content-between align-items-center">
        <span>
            <i class="bi bi-lock-fill me-1"></i>
            Data <strong>{{ $monthNames[$month] }} {{ $year }}</strong> sudah <strong>terkunci</strong>
            (batas edit {{ $lastEditDay->isoFormat('D MMMM Y') }}).
            Ada kebutuhan mendesak?
        </span>
        <button class="btn btn-outline-secondary btn-sm ms-3 flex-shrink-0"
                data-bs-toggle="modal" data-bs-target="#modalRequestEdit">
            <i class="bi bi-send me-1"></i>Request Perpanjangan
        </button>
    </div>
    @endif
@endif

{{-- Modal Request Perpanjangan Edit --}}
@if($isLocked && (!$editRequest || $editRequest->isRejected()))
<div class="modal fade" id="modalRequestEdit" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('inventory.daily-ledger.request-extension') }}">
            @csrf
            <input type="hidden" name="store_id" value="{{ $storeId }}">
            <input type="hidden" name="month"    value="{{ $month }}">
            <input type="hidden" name="year"     value="{{ $year }}">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-send me-1"></i>Request Perpanjangan Edit
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-light py-2 small mb-3">
                        Data <strong>{{ $monthNames[$month] }} {{ $year }}</strong> — Toko <strong>{{ $store->name }}</strong>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">
                            Tambahan hari yang diminta <span class="text-danger">*</span>
                        </label>
                        <div class="input-group input-group-sm">
                            <input type="number" name="extra_days" class="form-control"
                                   min="1" max="30" placeholder="mis. 3" required>
                            <span class="input-group-text">hari</span>
                        </div>
                        <div class="form-text">Maksimal 30 hari tambahan.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">
                            Alasan / Keperluan <span class="text-danger">*</span>
                        </label>
                        <textarea name="reason" class="form-control form-control-sm" rows="3"
                            placeholder="Jelaskan kebutuhan edit data ini..." required maxlength="500"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="bi bi-send me-1"></i>Kirim Request
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
@endif

{{-- Diisi oleh antrian simpan (script di bawah): angka yang belum sampai ke server --}}
<div id="dlBelumTersimpan" class="alert alert-danger py-2 small mb-2 d-none align-items-center justify-content-between gap-2">
    <span><i class="bi bi-wifi-off me-1"></i><span class="isi"></span></span>
    <button type="button" id="btnKirimUlang" class="btn btn-danger btn-sm flex-shrink-0">
        <i class="bi bi-arrow-repeat me-1"></i>Kirim ulang sekarang
    </button>
</div>
<div id="dlCadangan" class="alert alert-warning py-2 small mb-2 d-none">
    <div class="fw-semibold mb-1">
        <i class="bi bi-exclamation-triangle me-1"></i>Ada angka dari sesi sebelumnya yang belum sempat tersimpan ke server
        (mis. koneksi putus lalu halaman di-refresh):
    </div>
    <ul class="isi mb-2 ps-3"></ul>
    <button type="button" id="btnCadanganKirim" class="btn btn-warning btn-sm"><i class="bi bi-cloud-upload me-1"></i>Simpan angka-angka ini</button>
    <button type="button" id="btnCadanganBuang" class="btn btn-outline-secondary btn-sm">Buang</button>
</div>

<div class="card">
    <div class="card-body p-0">
        {{-- dl-scroll: tabel di-scroll di dalam kotak setinggi layar supaya header
             (judul seksi + tanggal) bisa membeku di atas — lihat CSS & script di bawah. --}}
        <div class="table-responsive dl-scroll">
            <table class="table table-bordered mb-0 daily-ledger-table" data-store="{{ $storeId }}">
                <thead>
                    {{-- ROW 1: section group headers --}}
                    <tr class="text-center" style="font-size:0.68rem;font-weight:700">
                        <th rowspan="2" class="align-middle sticky-col" style="min-width:150px;background:#1a3a5c;color:#fff">NAMA BAHAN</th>
                        <th colspan="2" style="background:#1a6b3c;color:#fff">STOK AWAL</th>
                        <th colspan="{{ $daysInMonth + 1 }}" style="background:#c0392b;color:#fff">PEMAKAIAN HARIAN (PACK)</th>
                        <th colspan="2" style="background:#1a6b3c;color:#fff"
                            title="Dus dihitung dengan konversi standar (kemasan pertama bahan). Untuk rincian per kemasan fisik, lihat halaman Saldo Stok.">
                            STOK AKHIR <i class="bi bi-info-circle" style="font-size:.7rem;opacity:.7"></i>
                        </th>
                        {{-- PI In-transit: penjualan internal dari toko lain yang sudah MILIK
                             toko ini tapi belum tiba. Sengaja kolom sendiri: STOK AWAL & STOK
                             AKHIR hanya memuat stok fisik yang benar-benar ada di toko.
                             Kolom hanya tampil bila memang ada barang di jalan periode ini. --}}
                        @php $adaTransit = !empty(array_filter($transitByPkg, fn($v) => $v > 0.001)); @endphp
                        @if($adaTransit)
                        <th rowspan="2" class="align-middle" style="background:#b9770e;color:#fff;min-width:64px"
                            title="Penjualan internal dari toko lain yang sudah milik toko ini, tapi belum tiba. Tidak ikut dihitung di Stok Awal/Akhir.">
                            PI<br>IN-TRANSIT <i class="bi bi-truck" style="font-size:.7rem;opacity:.8"></i>
                        </th>
                        @endif
                        @foreach($sectionLabels as $key => $label)
                            @if(count($activeDays[$key]) > 0)
                                <th colspan="{{ count($activeDays[$key]) }}" class="dl-sec-head"
                                    style="background:{{ $sectionH1[$key] }};color:#fff">
                                    {{ $label }} (DUS)
                                </th>
                            @endif
                        @endforeach
                    </tr>
                    {{-- ROW 2: sub-headers --}}
                    <tr class="text-center" style="font-size:0.63rem;font-weight:600">
                        <th style="background:#27ae60;color:#fff;width:46px">DUS</th>
                        <th style="background:#27ae60;color:#fff;width:46px">PACK</th>
                        @for($d = 1; $d <= $daysInMonth; $d++)
                        @php
                            $isConfirmed = isset($confirmedDates[$d]);
                            $dateStr     = sprintf('%04d-%02d-%02d', $year, $month, $d);
                        @endphp
                        <th class="{{ $isLocked ? '' : 'confirm-date-th' }}"
                            data-date="{{ $dateStr }}"
                            data-store="{{ $storeId }}"
                            data-confirmed="{{ $isConfirmed ? '1' : '0' }}"
                            style="background:{{ $isConfirmed ? '#1a7a3c' : '#e74c3c' }};color:#fff;min-width:30px;{{ $isLocked ? 'cursor:not-allowed;opacity:0.75' : 'cursor:pointer' }};user-select:none"
                            title="{{ $isLocked ? 'Data terkunci' : ($isConfirmed ? 'Sudah dikonfirmasi — klik untuk batalkan' : 'Klik untuk konfirmasi tgl '.$d) }}">
                            {{ $d }}
                            <div class="confirm-icon" style="font-size:0.55rem;line-height:1.2">{{ $isConfirmed ? '✓' : '·' }}</div>
                        </th>
                        @endfor
                        <th style="background:#922b21;color:#fff">TOT</th>
                        <th style="background:#27ae60;color:#fff;width:46px">DUS</th>
                        <th style="background:#27ae60;color:#fff;width:46px">PACK</th>
                        @foreach($sectionLabels as $key => $label)
                            @foreach($activeDays[$key] as $d)
                                <th class="dl-sec-col" style="background:{{ $sectionH2[$key] }};color:#fff">{{ $d }}</th>
                            @endforeach
                        @endforeach
                    </tr>
                </thead>
                {{-- Satu tbody berisi semua baris: tiap baris (bahan × kemasan) bisa
                     diatur urutannya sendiri, tidak lagi terikat per-bahan. --}}
                <tbody class="dl-body" style="font-size:0.7rem">
                    @foreach($tableRows as $trow)
                        @php
                            $ingId   = $trow['ing_id'];
                            $pkgId   = $trow['pkg_id'];
                            $ing     = $ingredients[$ingId];
                            $pkg     = $trow['packaging'];
                            $isFirst = $trow['is_first'];
                            $row     = $tableData[$ingId];
                            $ptb     = $pkg ? (float)$pkg->pack_to_base : 1;
                            $ctb     = $pkg ? (float)($pkg->crate_to_pack * $pkg->pack_to_base) : 0;
                            $multiPkg = $ing->packagings->count() > 1;
                            // Bahan yang dipasok >1 supplier: tampilkan nama supplier di SEMUA
                            // kemasannya (bukan hanya yang isinya kembar) supaya konsisten & jelas
                            // baris mana milik supplier mana.
                            $ambiguousPkg = $pkg && $multiPkg
                                && $ing->packagings->pluck('supplier_id')->unique()->count() > 1;

                            // Total pemakaian baris ini (pack)
                            $totalPack = collect($trow['days'])->sum('pemakaian');

                            // pkgKey: kunci packaging untuk lookup di tableData
                            $pkgKey = $pkgId ? (string)$pkgId : 'null';

                            // Stok Awal PER KEMASAN (tiap baris punya stok awalnya sendiri).
                            // Bila cocok dgn rincian opname (belum ada pergerakan), tampilkan
                            // apa adanya — gram/pcs longgar tidak dipromosikan jadi pack.
                            $opening = $toDusPack($trow['opening_base'], $pkg);
                            // totalInBase = net mutasi masuk-keluar bulan ini (semua pkg, hanya utk fallback closing bulan lalu)
                            $totalInBase = $isFirst
                                ? collect($row['days'])->sum(fn($d) =>
                                    array_sum($d['zhisheng']) + array_sum($d['supplier']) + array_sum($d['int_in'])
                                    - array_sum($d['int_out']))
                                : 0;

                            // ── Stok akhir per KEMASAN (boleh MINUS, pemakaian tdk pengaruhi kemasan lain) ──
                            $usageBase = $totalPack * $ptb;
                            $closingKey = $pkgId ?? 0;
                            if (isset($closingBreakdown[$ingId][$closingKey])) {
                                // Bulan berjalan atau sudah ada opname end_month: pakai snapshot
                                $closingBase = (float) $closingBreakdown[$ingId][$closingKey];
                                $availBase   = $closingBase + $usageBase; // utk recompute live di JS
                            } else {
                                // Bulan lain: alur bulanan per kemasan (opening hanya di baris pertama)
                                $inPkg = 0.0; $outPkg = 0.0; $wastePkg = 0.0;
                                foreach ($row['days'] as $dd) {
                                    $inPkg    += ($dd['zhisheng'][$pkgKey] ?? 0) + ($dd['supplier'][$pkgKey] ?? 0) + ($dd['int_in'][$pkgKey] ?? 0);
                                    $outPkg   += ($dd['int_out'][$pkgKey] ?? 0);
                                    $wastePkg += ($dd['waste'][$pkgKey] ?? 0);
                                }
                                $availBase   = (float)$trow['opening_base'] + $inPkg - $outPkg - $wastePkg;
                                $closingBase = $availBase - $usageBase;
                            }
                            $closing = $toDusPack($closingBase, $pkg);
                        @endphp

                        <tr data-opening="{{ $trow['opening_base'] }}"
                            data-avail="{{ $availBase }}"
                            data-ptb="{{ $ptb }}"
                            data-ctb="{{ $ctb }}"
                            data-ing="{{ $ingId }}"
                            data-pkg="{{ $pkgId ?? '' }}"
                            data-unit="{{ $ing->unit_base }}"
                            data-is-first="{{ $isFirst ? '1' : '0' }}">

                            {{-- Nama Bahan / Kemasan --}}
                            <td class="sticky-col" style="background:#fff;font-size:0.7rem">
                                {{-- Gagang drag di SETIAP baris: tiap kemasan bisa diatur sendiri --}}
                                <span class="drag-handle d-none me-1" style="cursor:grab;color:#999" title="Geser untuk atur urutan">
                                    <i class="bi bi-grip-vertical"></i>
                                </span>
                                <span class="fw-semibold">{{ $ing->name }}</span>
                                @unless($ing->is_active)
                                    {{-- Bahan nonaktif hanya tampil selama masih ada stok/kegiatan di toko ini --}}
                                    <span class="badge bg-secondary" style="font-size:.55rem"
                                          title="Bahan sudah dinonaktifkan. Tampil karena di toko ini masih ada stok atau transaksi bulan ini — hilang otomatis setelah stoknya habis.">Nonaktif</span>
                                @endunless
                                @if($pkg && $multiPkg && $pkg->crate_to_pack)
                                    <span class="text-muted" style="font-size:0.62rem">{{ '@'.$pkg->crate_to_pack }} pack</span>
                                @endif
                                @if($ambiguousPkg)
                                    <span class="badge align-middle ms-1"
                                          style="background:#e0f2fe;color:#0369a1;font-size:0.58rem;padding:2px 5px;font-weight:600"
                                          title="Supplier kemasan ini">
                                        <i class="bi bi-truck" style="font-size:0.55rem"></i>
                                        {{ $pkg->supplier->name ?? 'Tanpa supplier' }}
                                    </span>
                                @endif
                            </td>

                            {{-- Stok Awal per kemasan --}}
                            <td class="text-center" style="background:#eafaf1">{!! $opening['dus'] ?: '<span class="text-muted opacity-50 small">-</span>' !!}</td>
                            <td class="text-center" style="background:#eafaf1">{!! $opening['pack'] ?: '<span class="text-muted opacity-50 small">-</span>' !!}</td>

                            {{-- Pemakaian per hari — EDITABLE (lazy: input dibuat saat sel difokus) --}}
                            @for($d = 1; $d <= $daysInMonth; $d++)
                                @php $val = $trow['days'][$d]['pemakaian']; @endphp
                                <td class="td-usage-cell{{ $val > 0 ? ' has-val' : '' }}"
                                    tabindex="{{ $isLocked ? '-1' : '0' }}"
                                    data-date="{{ sprintf('%04d-%02d-%02d', $year, $month, $d) }}"
                                    data-val="{{ $val > 0 ? (int)$val : '' }}">{{ $val > 0 ? (int)$val : '' }}</td>
                            @endfor

                            {{-- Total pemakaian baris ini --}}
                            <td class="text-center fw-bold td-total" style="background:#fad7d7">
                                {{ $totalPack > 0 ? (int)$totalPack : '' }}
                            </td>

                            {{-- Stok Akhir: per kemasan bila stok awal per-kemasan (bulan berjalan
                                 atau ada opname bulan lalu); hanya baris pertama bila pakai carry-over. --}}
                            @if($isCurrentMonth || $prevOpname || $isFirst)
                                <td class="text-center td-closing-dus" style="background:#eafaf1">{!! $closing['dus'] ?: '<span class="text-muted opacity-50 small">-</span>' !!}</td>
                                <td class="text-center td-closing-pack" style="background:#eafaf1">{!! $closing['pack'] ?: '<span class="text-muted opacity-50 small">-</span>' !!}</td>
                            @else
                                <td style="background:#f8f9fa"></td>
                                <td style="background:#f8f9fa"></td>
                            @endif

                            {{-- PI In-transit (informasi saja, tidak masuk stok akhir).
                                 Satuannya DUS, sama seperti kolom pembelian/penjualan —
                                 jadi pakai $toDus, bukan rincian dus+pack. --}}
                            @if($adaTransit)
                            @php
                                $transitBase = (float) ($transitByPkg[$ingId . '-' . ($pkgId ?: 0)] ?? 0);
                                $transitDus  = $toDus($transitBase, $pkg);
                            @endphp
                            <td class="text-center" style="background:#fdf3e3;font-size:.68rem">
                                @if($transitDus !== '')
                                    <span class="fw-semibold" style="color:#8a5c05">{{ $transitDus }}</span>
                                @else
                                    <span class="text-muted opacity-50">-</span>
                                @endif
                            </td>
                            @endif

                            {{-- Pembelian/Penjualan sparse — per baris packaging --}}
                            @foreach($sectionLabels as $key => $label)
                                @foreach($activeDays[$key] as $d)
                                    @php $v = $toDus($row['days'][$d][$key][$pkgKey] ?? 0, $pkg); @endphp
                                    <td class="text-center dl-sec-col" style="{{ $v ? 'background:'.$sectionCell[$key] : '' }}">{{ $v }}</td>
                                @endforeach
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- Border separator antar ingredient group --}}
<style>
    .daily-ledger-table.reorder-mode tbody.dl-body > tr { cursor: grab; }
    .daily-ledger-table.reorder-mode tbody.dl-body > tr:hover { background: #fff8e1; }
    .daily-ledger-table.reorder-mode .drag-handle { display: inline-block !important; }
    .sortable-ghost { opacity: 0.4; }
</style>
@endif
@endsection

@push('styles')
<style>
.daily-ledger-table th, .daily-ledger-table td {
    padding: 2px 4px !important;
    white-space: nowrap;
    border-color: #ccc !important;
    vertical-align: middle;
}
.daily-ledger-table .sticky-col {
    position: sticky;
    left: 0;
    z-index: 2;
    border-right: 2px solid #666 !important;
}
/* Header membeku. Kotak scroll-nya setinggi layar (dikurangi topbar) karena
   .table-responsive memakai overflow-x — sticky top hanya bekerja terhadap kotak
   scroll terdekat, bukan terhadap halaman. Baris ke-2 (tanggal) menempel di bawah
   baris ke-1; tingginya (--dl-h1) diukur oleh script. */
.dl-scroll {
    /* 72px = jarak di bawah tabel (padding kartu & halaman ±50px) + sedikit napas:
       saat halaman di-scroll mentok bawah, kotak ini tetap utuh di bawah topbar,
       jadi header-nya tidak ikut tertutup topbar. */
    max-height: calc(100vh - var(--topbar-height, 56px) - 72px);
    overflow: auto;
}
.daily-ledger-table thead th {
    position: sticky;
    top: 0;
    z-index: 3;
}
.daily-ledger-table thead tr:nth-child(2) th { top: var(--dl-h1, 0px); }
/* Pojok kiri-atas (NAMA BAHAN) menempel ke atas DAN ke kiri — paling depan */
.daily-ledger-table thead .sticky-col { z-index: 5; }
/* Kolom seksi (Pembelian/Penjualan/Waste): lebarnya dikunci seragam.
   Tanpa ini lebar kolom ditarik oleh judul seksi di atasnya — seksi berjudul
   panjang tapi berkolom sedikit (mis. "WASTE (DUS)" dgn 1 tanggal) jadi melebar,
   sementara seksi berkolom banyak jadi sempit. */
.daily-ledger-table .dl-sec-col {
    width: 88px;
    min-width: 88px;
    max-width: 88px;
    text-align: center;
}
/* Judul seksi TIDAK boleh mendorong lebar kolom di bawahnya.
   Aturan umum tabel ini memakai white-space:nowrap — itu memaksa judul panjang
   (mis. "PEMBELIAN ZHISHENG (DUS)") jadi satu baris, sehingga kolom di bawahnya
   ikut melebar. Di sini dibolehkan membungkus (wrap) supaya lebar kolom tetap 88px. */
.daily-ledger-table .dl-sec-head {
    white-space: normal !important;
    word-break: break-word;
    font-size: 0.58rem;
    line-height: 1.15;
    padding: 2px 3px !important;
}
/* Sel pemakaian (lazy): tampil sebagai teks, jadi input saat difokus */
.daily-ledger-table .td-usage-cell {
    text-align: center;
    cursor: text;
    padding: 2px 1px !important;
    min-width: 30px;
}
.daily-ledger-table .td-usage-cell.has-val { background: #fdecea; }
.daily-ledger-table .td-usage-cell:focus { outline: 2px solid #3498db; background: #ebf5fb; }
/* Seleksi blok ala Excel */
.daily-ledger-table .td-usage-cell.dl-selected { background: #cfe8ff !important; box-shadow: inset 0 0 0 1px #2980b9; }
/* Angka yang BELUM sampai ke server (koneksi putus) — lihat antrian simpan di script */
.daily-ledger-table .td-usage-cell.dl-gagal { background: #fff3cd !important; box-shadow: inset 0 0 0 2px #dc3545; color: #dc3545; font-weight: 700; }
body.dl-noselect, body.dl-noselect * { -webkit-user-select: none !important; user-select: none !important; }
.usage-input {
    width: 100%;
    border: none;
    background: transparent;
    text-align: center;
    font-size: 0.7rem;
    padding: 0;
    -moz-appearance: textfield;
}
.usage-input:focus { outline: none; }
/* Overstock alert */
.input-overstock {
    background: #f8d7da !important;
    outline: 2px solid #dc3545 !important;
}
.overstock-alert {
    background: #fff3cd;
    border: 1px solid #ffc107;
    border-radius: 4px;
    padding: 4px 8px;
    font-size: 0.72rem;
    color: #856404;
}
.confirm-date-th:hover { opacity: 0.85; }
@media print {
    .page-header, .card:first-of-type { display: none !important; }
    .table-responsive { overflow: visible !important; }
    .dl-scroll { max-height: none !important; }
    .daily-ledger-table thead th { position: static !important; }
    .daily-ledger-table { font-size: 7pt !important; }
    .sticky-col { position: static !important; }
    .usage-input { border: none !important; }
}
</style>
@endpush

@push('scripts')
<script>
var saveUrl       = '{{ route("inventory.daily-ledger.save-usage") }}';
var bulkDeleteUrl = '{{ route("inventory.daily-ledger.bulk-delete-usage") }}';
var confirmUrl    = '{{ route("inventory.daily-ledger.confirm-date") }}';
var csrfToken  = '{{ csrf_token() }}';

// ── Antrian simpan pemakaian ──────────────────────────────────────────────
// Tiap sel (bahan × kemasan × tanggal) punya SATU entri antrian sampai angkanya
// benar-benar diterima server. Pengiriman ditunda 500 ms supaya tidak menembak
// server tiap ketikan.
//
// Dulu fetch yang gagal (koneksi putus, server timeout) hanya menulis "⚠ Gagal
// simpan" sekilas — langsung tertimpa "Tersimpan ✓" sel berikutnya — sementara sel
// tetap menampilkan angkanya dan Konfirmasi tanggal tetap jalan. Setelah refresh,
// angkanya hilang tanpa jejak. Sekarang:
//   - gagal sementara → dikirim ULANG otomatis (aman: server menyimpan angka
//     mutlak, bukan selisih, jadi terkirim dua kali hasilnya sama);
//   - tetap gagal → sel ditandai merah + banner, dan Konfirmasi tanggal ditolak;
//   - setiap angka juga dicadangkan di localStorage sampai tersimpan, jadi kalau
//     halaman sempat di-refresh, angkanya ditawarkan untuk dikirim lagi.
var antrian         = {};      // key sel -> entri (lihat postUsage)
var JEDA_ULANG      = [1000, 2000, 4000, 8000, 15000];  // ms antar kirim ulang; habis → ditandai gagal
var BATAS_WAKTU     = 20000;   // ms; permintaan yang menggantung lebih lama dianggap gagal
var penungguSelesai = [];      // resolver milik flushSimpanTertunda()
var sesiHabisDiberitahu = false;
var CADANGAN        = 'glacier_dl_belum_tersimpan';

function bacaCadangan() {
    try { return JSON.parse(localStorage.getItem(CADANGAN) || '{}') || {}; } catch (e) { return {}; }
}
function ubahCadangan(fn) {
    try { var d = bacaCadangan(); fn(d); localStorage.setItem(CADANGAN, JSON.stringify(d)); } catch (e) {}
}

function jumlahAntrian(filter) {
    return Object.keys(antrian).filter(function (k) { return !filter || filter(antrian[k]); }).length;
}

window.addEventListener('beforeunload', function (e) {
    if (jumlahAntrian() > 0) { e.preventDefault(); e.returnValue = ''; return ''; }
});

// Dipanggil tiap kali status antrian berubah: perbarui banner, dan lepaskan
// penunggu flushSimpanTertunda() bila tidak ada lagi yang sedang/akan dikirim.
function cekSelesai() {
    var nGagal = jumlahAntrian(function (s) { return s.gagal; });
    var box = document.getElementById('dlBelumTersimpan');
    if (box) {
        box.classList.toggle('d-none', nGagal === 0);
        box.classList.toggle('d-flex', nGagal > 0);
        if (nGagal > 0) {
            box.querySelector('.isi').innerHTML = '<strong>' + nGagal + ' angka BELUM tersimpan</strong> ke server'
                + ' (sel bertanda merah) — koneksi bermasalah. Jangan refresh/tutup halaman dulu;'
                + ' sistem mencoba lagi otomatis begitu koneksi kembali.';
        }
    }
    if (jumlahAntrian(function (s) { return s.busy || s.timer; }) === 0) {
        var r = penungguSelesai; penungguSelesai = [];
        r.forEach(function (f) { f(); });
    }
}

function kirimUlangGagal() {
    Object.keys(antrian).forEach(function (k) {
        var s = antrian[k];
        if (s.gagal && !s.busy) { s.coba = 0; jalankanSimpan(k); }
    });
}
window.addEventListener('online', kirimUlangGagal);
document.getElementById('btnKirimUlang')?.addEventListener('click', kirimUlangGagal);

/**
 * Paksa semua angka yang masih menunggu (jeda 500 ms, jeda kirim ulang, atau
 * sudah ditandai gagal) untuk dikirim SEKARANG, lalu tunggu sampai semuanya
 * tuntas — tersimpan, atau gagal lagi.
 *
 * Dipakai sebelum Konfirmasi tanggal: konfirmasi harus berjalan di atas data
 * yang sudah lengkap di server, bukan yang baru ada di layar.
 */
function flushSimpanTertunda() {
    Object.keys(antrian).forEach(function (k) {
        var s = antrian[k];
        if (!s.busy && (s.timer || s.gagal)) { s.coba = 0; jalankanSimpan(k); }
    });
    return new Promise(function (resolve) { penungguSelesai.push(resolve); cekSelesai(); });
}

// Kirim angka TERBARU satu sel ke server. Satu sel tidak pernah punya dua
// permintaan berjalan bersamaan, jadi angka lama tidak bisa menimpa angka baru.
function jalankanSimpan(key) {
    var s = antrian[key];
    if (!s || s.busy) return;
    clearTimeout(s.timer); s.timer = null;
    s.busy = true; s.gagal = false;
    s.td.classList.remove('dl-gagal');

    var ver      = s.ver;
    var terkirim = s.data.qty_pack;
    var status   = document.getElementById('saveStatus');
    status.style.color = '';
    status.textContent = 'Menyimpan...';

    var ctrl  = window.AbortController ? new AbortController() : null;
    var batas = setTimeout(function () { if (ctrl) ctrl.abort(); }, BATAS_WAKTU);

    fetch(saveUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
        body: JSON.stringify(s.data),
        signal: ctrl ? ctrl.signal : undefined
    })
    .then(function (r) {
        // Jawaban bukan JSON (halaman error hosting, 419 sesi habis, dll.) tetap ditangani di bawah.
        return r.json().then(function (d) { return { status: r.status, ok: r.ok, data: d }; },
                             function ()  { return { status: r.status, ok: false, data: null }; });
    }, function () { return { status: 0, ok: false, data: null }; })   // koneksi putus / timeout
    .then(function (res) {
        clearTimeout(batas);
        s.busy = false;

        if (res.ok && !(res.data && res.data.error)) {
            s.nilaiServer = terkirim > 0 ? String(terkirim) : '';
            s.coba = 0;
            if (s.ver !== ver) { jalankanSimpan(key); return; }   // ada ketikan baru selama terkirim
            delete antrian[key];
            ubahCadangan(function (d) { delete d[s.cadKey]; });
            var nFix = ((res.data && res.data.fixed) || []).length;
            status.textContent = nFix > 0 ? 'Tersimpan ✓ · ' + nFix + ' transfer disegarkan otomatis' : 'Tersimpan ✓';
            setTimeout(function () { if (status.textContent.indexOf('Tersimpan') === 0) status.textContent = ''; }, nFix > 0 ? 4000 : 1500);
            laporTransferTerkunci(res.data && res.data.locked);
            cekSelesai();
            return;
        }

        // Ditolak server secara pasti (periode terkunci, validasi, akses) → kirim ulang
        // percuma. Kembalikan sel ke angka yang ada di server.
        if (res.status === 422 || res.status === 403 || res.status === 404) {
            delete antrian[key];
            ubahCadangan(function (d) { delete d[s.cadKey]; });
            var td = s.td, prev = s.nilaiServer;
            td.dataset.val = prev;
            td.classList.toggle('has-val', (parseFloat(prev) || 0) > 0);
            var live = td.querySelector('input');
            if (live) live.value = prev; else td.textContent = prev;
            updateRowSummary(td.closest('tr'));
            status.textContent = '⚠ ' + ((res.data && (res.data.error || res.data.message)) || 'Ditolak server');
            cekSelesai();
            return;
        }

        // Sementara (koneksi putus, timeout, server sibuk 5xx, kunci stok 409) → ulang
        // otomatis. 419 = sesi login habis: diulang pun tetap gagal sampai login ulang.
        if (res.status !== 419 && s.coba < JEDA_ULANG.length) {
            status.textContent = '⚠ Koneksi bermasalah — mencoba lagi...';
            s.timer = setTimeout(function () { s.timer = null; jalankanSimpan(key); }, JEDA_ULANG[s.coba++]);
            cekSelesai();
            return;
        }

        s.gagal = true;
        s.td.classList.add('dl-gagal');
        status.style.color = '#dc3545';
        status.textContent = '⚠ Ada angka belum tersimpan';
        if (res.status === 419 && !sesiHabisDiberitahu && window.uiAlert) {
            sesiHabisDiberitahu = true;
            window.uiAlert('Sesi login Anda sudah habis, jadi angka yang baru diketik tidak bisa disimpan.\n\n'
                + 'Angka-angka itu SUDAH dicadangkan di browser ini. Buka tab baru, login lagi, lalu refresh halaman ini — '
                + 'sistem akan menawarkan untuk menyimpannya.', { type: 'warning', title: 'Sesi habis' });
        }
        cekSelesai();
    });
}

// Transfer yang terdampak tapi TIDAK bisa disegarkan otomatis (periode terkunci).
// Ditampilkan lewat uiAlert — bukan toast singkat — supaya tidak terlewat. Dipakai
// bareng oleh simpan sel, hapus massal, dan toggle konfirmasi tanggal.
function laporTransferTerkunci(locked) {
    if (!locked || !locked.length || !window.uiAlert) return;
    window.uiAlert(
        'Harga transfer berikut TIDAK ikut disegarkan otomatis karena periodenya sudah terkunci:\n' +
        locked.join('\n') +
        '\n\nPeriksa manual bila perlu (Batalkan Konfirmasi → Konfirmasi ulang di halaman Mutasi).',
        { type: 'warning', title: 'Beberapa transfer perlu dicek manual' }
    );
}

// ── Lazy input: sel pemakaian tampil sebagai teks; <input> dibuat hanya saat difokus.
//    Ini memangkas ribuan input dari DOM → load jauh lebih cepat & scroll tidak nge-lag.
var ledgerTable = document.querySelector('.daily-ledger-table');
if (ledgerTable) {
    var ledgerStore = ledgerTable.dataset.store;

    function makeEditable(td) {
        if (td.querySelector('input')) return;
        var val   = td.dataset.val || '';
        var input = document.createElement('input');
        input.type         = 'text';
        input.className    = 'usage-input';
        input.value        = val;
        input.autocomplete = 'off';
        input.setAttribute('inputmode', 'numeric');
        td.textContent = '';
        td.appendChild(input);
        input.focus();
        input.select();
    }

    // FOCUS sel → jadikan input
    ledgerTable.addEventListener('focusin', function(e) {
        var el = e.target;
        if (el.classList.contains('usage-input')) return;
        var td = el.closest('.td-usage-cell');
        if (!td || td.getAttribute('tabindex') === '-1') return;
        makeEditable(td);
    });

    // INPUT: buang karakter non-angka, update stok akhir realtime
    ledgerTable.addEventListener('input', function(e) {
        var el = e.target;
        if (!el.classList.contains('usage-input')) return;
        var clean = el.value.replace(/[^0-9]/g, '');
        if (el.value !== clean) el.value = clean;
        updateRowSummary(el.closest('tr'));
    });

    // CHANGE (value berubah saat blur/enter): simpan ke server
    ledgerTable.addEventListener('change', function(e) {
        var el = e.target;
        if (!el.classList.contains('usage-input')) return;
        saveUsage(el);
    });

    // BLUR: kembalikan sel jadi teks biasa + recompute ringkasan baris
    ledgerTable.addEventListener('focusout', function(e) {
        var el = e.target;
        if (!el.classList.contains('usage-input')) return;
        var td = el.closest('.td-usage-cell');
        if (!td) return;
        var tr   = td.closest('tr');
        var v    = (el.value || '').replace(/[^0-9]/g, '');
        var show = (parseFloat(v) || 0) > 0 ? v : '';
        td.dataset.val = show;
        td.classList.toggle('has-val', show !== '');
        td.textContent = show;
        updateRowSummary(tr); // pastikan TOT & stok akhir selalu sinkron saat keluar sel
    });

    // NAVIGASI ala Excel: Enter/panah pindah sel (bukan mengubah angka).
    //   ↑/↓ & Enter → baris atas/bawah pada kolom tanggal yang sama
    //   ←/→        → tanggal sebelum/berikutnya pada baris yang sama
    //                (hanya pindah bila kursor sudah di ujung teks, biar tetap bisa edit)
    ledgerTable.addEventListener('keydown', function(e) {
        var el = e.target;
        if (!el.classList.contains('usage-input')) return;
        var key = e.key;
        if (key !== 'Enter' && key !== 'ArrowUp' && key !== 'ArrowDown'
            && key !== 'ArrowLeft' && key !== 'ArrowRight') return;

        var td = el.closest('.td-usage-cell');
        if (!td) return;

        // Kiri/kanan: biarkan kursor bergerak dulu selama belum di ujung teks
        var caret = (typeof el.selectionStart === 'number') ? el.selectionStart : 0;
        if (key === 'ArrowLeft'  && caret > 0) return;
        if (key === 'ArrowRight' && caret < (el.value || '').length) return;

        var list, idx, step;
        if (key === 'Enter' || key === 'ArrowDown' || key === 'ArrowUp') {
            list = Array.from(ledgerTable.querySelectorAll('.td-usage-cell[data-date="' + td.dataset.date + '"]'));
            step = (key === 'ArrowUp') ? -1 : 1;
        } else {
            list = Array.from(td.closest('tr').querySelectorAll('.td-usage-cell'));
            step = (key === 'ArrowLeft') ? -1 : 1;
        }
        idx = list.indexOf(td);

        // Cari sel berikutnya yang bisa diedit (lewati yang terkunci)
        var target = null;
        for (var i = idx + step; i >= 0 && i < list.length; i += step) {
            if (list[i].getAttribute('tabindex') !== '-1') { target = list[i]; break; }
        }

        e.preventDefault();                 // cegah scroll & perubahan nilai bawaan
        if (target) target.focus();         // blur sel kini → focusin sel tujuan → jadi input
    });

    // KEMASAN wajib ikut jadi kunci. Dulu kuncinya hanya bahan+tanggal, sehingga
    // untuk bahan ber-kemasan lebih dari satu (Single Fine Straw s/d Big Bag),
    // mengisi baris kemasan kedua menimpa simpanan baris pertama.
    function kunciSel(td) {
        var tr = td.closest('tr');
        return tr.dataset.ing + '|' + (tr.dataset.pkg || '0') + '|' + td.dataset.date;
    }

    // Masukkan angka satu sel ke antrian simpan. Dipakai edit tunggal (via saveUsage),
    // hapus massal (sel yang masih antre), dan pemulihan cadangan.
    function postUsage(td, qtyPack) {
        var tr    = td.closest('tr');
        var date  = td.dataset.date;
        var ingId = tr.dataset.ing;
        var pkg   = tr.dataset.pkg || null;
        var key   = kunciSel(td);

        var s = antrian[key];
        if (!s) {
            s = antrian[key] = {
                td: td, ver: 0, timer: null, busy: false, coba: 0, gagal: false,
                nilaiServer: td.dataset.val || '',      // angka yang (diketahui) ada di server
                cadKey: ledgerStore + '|' + key
            };
        }
        td.dataset.val = qtyPack > 0 ? String(qtyPack) : '';
        td.classList.toggle('has-val', qtyPack > 0);
        td.classList.remove('dl-gagal');
        s.td = td; s.ver++; s.coba = 0; s.gagal = false;
        s.data = { store_id: ledgerStore, ingredient_id: ingId, packaging_id: pkg, date: date, qty_pack: qtyPack };

        // Cadangan di browser — bertahan walau halaman di-refresh sebelum tersimpan.
        var namaEl = tr.querySelector('.sticky-col .fw-semibold');
        ubahCadangan(function (d) {
            d[s.cadKey] = { store_id: ledgerStore, ingredient_id: ingId, packaging_id: pkg, date: date,
                            qty_pack: qtyPack, nama: namaEl ? namaEl.textContent.trim() : '', t: Date.now() };
        });

        document.getElementById('saveStatus').textContent = 'Menyimpan...';
        // Sedang terkirim? Tidak perlu timer: selesai kirim, angka terbaru otomatis menyusul.
        if (!s.busy) {
            clearTimeout(s.timer);
            s.timer = setTimeout(function () { s.timer = null; jalankanSimpan(key); }, 500);
        }
        cekSelesai();
    }

    function saveUsage(input) {
        postUsage(input.closest('.td-usage-cell'), parseFloat(input.value) || 0);
    }

    // ── Seleksi blok ala Excel + hapus massal ─────────────────────────────
    // Seret (klik-tahan) untuk memilih blok sel, tekan Delete/Backspace untuk
    // mengosongkan semuanya sekaligus. Esc untuk batal seleksi.
    var selCells = new Set();
    var selAnchor = null, mouseDownCell = null, isDragging = false, rowCache = null;

    function usageRows() {
        if (!rowCache) rowCache = Array.from(ledgerTable.querySelectorAll('tr'))
            .filter(function(tr){ return tr.querySelector('.td-usage-cell'); });
        return rowCache;
    }
    function cellPos(td) {
        var tr = td.closest('tr');
        return { r: usageRows().indexOf(tr),
                 c: Array.from(tr.querySelectorAll('.td-usage-cell')).indexOf(td) };
    }
    function clearSelection() {
        selCells.forEach(function(td){ td.classList.remove('dl-selected'); });
        selCells.clear();
    }
    function selectRange(anchor, target) {
        clearSelection();
        var a = cellPos(anchor), b = cellPos(target);
        var r1 = Math.min(a.r, b.r), r2 = Math.max(a.r, b.r);
        var c1 = Math.min(a.c, b.c), c2 = Math.max(a.c, b.c);
        var rws = usageRows();
        for (var r = r1; r <= r2; r++) {
            var cells = Array.from(rws[r].querySelectorAll('.td-usage-cell'));
            for (var c = c1; c <= c2; c++) {
                var td = cells[c];
                if (td && td.getAttribute('tabindex') !== '-1') { td.classList.add('dl-selected'); selCells.add(td); }
            }
        }
    }

    ledgerTable.addEventListener('mousedown', function(e) {
        if (e.button !== 0) return;
        var td = e.target.closest('.td-usage-cell');
        if (!td || td.getAttribute('tabindex') === '-1') return;
        mouseDownCell = td;
        isDragging = false;
    });
    ledgerTable.addEventListener('mouseover', function(e) {
        if (!mouseDownCell) return;
        var td = e.target.closest('.td-usage-cell');
        if (!td || (!isDragging && td === mouseDownCell)) return;
        if (!isDragging) {
            isDragging = true;
            selAnchor  = mouseDownCell;
            document.body.classList.add('dl-noselect');
            var inp = mouseDownCell.querySelector('input');
            if (inp) inp.blur();                                  // batalkan mode edit sel awal
            var s = window.getSelection && window.getSelection(); if (s) s.removeAllRanges();
        }
        selectRange(selAnchor, td);
    });
    document.addEventListener('mouseup', function() {
        if (mouseDownCell && !isDragging) clearSelection();       // klik tunggal → edit biasa
        mouseDownCell = null; isDragging = false;
        document.body.classList.remove('dl-noselect');
    });

    document.addEventListener('keydown', function(e) {
        if (selCells.size === 0) return;
        if (e.key === 'Escape') { clearSelection(); return; }
        if (e.key !== 'Delete' && e.key !== 'Backspace') return;
        var ae = document.activeElement;
        if (ae && ae.classList && ae.classList.contains('usage-input')) return; // biarkan edit sel tunggal
        e.preventDefault();

        // Kosongkan tampilan segera (optimistis) + kumpulkan sel berisi yang perlu dihapus di server
        var payload = [], affectedRows = new Set();
        Array.from(selCells).forEach(function(td) {
            var tr  = td.closest('tr');
            affectedRows.add(tr);
            // Sel yang angkanya masih antre/belum tersimpan ikut lewat antrian, supaya
            // simpanan lama yang tertunda tidak menimpa penghapusan ini belakangan.
            if (antrian[kunciSel(td)]) { postUsage(td, 0); td.textContent = ''; return; }
            var had = (parseFloat(td.dataset.val) || 0) > 0;
            td.textContent = ''; td.dataset.val = ''; td.classList.remove('has-val');
            if (had) payload.push({ ingredient_id: tr.dataset.ing, packaging_id: tr.dataset.pkg || null, date: td.dataset.date });
        });
        affectedRows.forEach(function(tr){ updateRowSummary(tr); });
        if (payload.length === 0) return;

        // SATU request hapus-massal → 1 transaksi + recalc FIFO sekali per bahan (anti race)
        var status = document.getElementById('saveStatus');
        status.textContent = 'Menghapus...';
        fetch(bulkDeleteUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
            body: JSON.stringify({ store_id: ledgerStore, cells: payload })
        })
        .then(function(r) { return r.json().then(function(d){ return { ok: r.ok, data: d }; }); })
        .then(function(res) {
            if (!res.ok) { status.textContent = '⚠ Gagal hapus'; window.location.reload(); return; }
            if (res.data && res.data.errors && res.data.errors.length) {
                status.textContent = '⚠ Sebagian terkunci'; window.location.reload(); return; // resync
            }
            var nFix = ((res.data && res.data.fixed) || []).length;
            status.textContent = nFix > 0
                ? 'Terhapus ✓ · ' + nFix + ' transfer disegarkan otomatis'
                : 'Terhapus ✓';
            setTimeout(function() { status.textContent = ''; }, nFix > 0 ? 4000 : 1500);
            laporTransferTerkunci(res.data && res.data.locked);
        })
        .catch(function() { status.textContent = '⚠ Gagal hapus'; window.location.reload(); });
    });

    // ── Pulihkan cadangan: angka yang diketik di sesi sebelumnya tapi tidak pernah
    //    sampai ke server (koneksi putus lalu halaman di-refresh / ditutup).
    //    TIDAK dikirim otomatis — bisa saja sudah diisi ulang dari perangkat lain —
    //    jadi ditampilkan dulu dan user yang memutuskan.
    (function pulihkanCadangan() {
        var box = document.getElementById('dlCadangan');
        if (!box) return;
        var semua = bacaCadangan(), cocok = [], SEMINGGU = 7 * 24 * 3600 * 1000;
        Object.keys(semua).forEach(function (k) {
            var c = semua[k];
            if (!c || Date.now() - (c.t || 0) > SEMINGGU) { ubahCadangan(function (d) { delete d[k]; }); return; }
            if (String(c.store_id) !== String(ledgerStore)) return;          // toko lain
            var tr = ledgerTable.querySelector('tr[data-ing="' + c.ingredient_id + '"][data-pkg="' + (c.packaging_id || '') + '"]');
            var td = tr && tr.querySelector('.td-usage-cell[data-date="' + c.date + '"]');
            if (!td) return;                                                  // bulan lain — tunggu dibuka
            var diServer = parseFloat(td.dataset.val) || 0;
            if (diServer === (parseFloat(c.qty_pack) || 0)) {                 // ternyata sudah sampai
                ubahCadangan(function (d) { delete d[k]; }); return;
            }
            cocok.push({ k: k, c: c, td: td, diServer: diServer });
        });
        if (!cocok.length) return;

        var ul = box.querySelector('.isi');
        cocok.forEach(function (x) {
            var li = document.createElement('li');
            li.textContent = 'Tgl ' + parseInt(x.c.date.split('-')[2], 10) + ' · ' + (x.c.nama || 'bahan #' + x.c.ingredient_id)
                + ': ' + (parseFloat(x.c.qty_pack) || 0) + ' pack (di server sekarang: ' + (x.diServer || 'kosong') + ')';
            ul.appendChild(li);
        });
        box.classList.remove('d-none');

        document.getElementById('btnCadanganKirim').addEventListener('click', function () {
            cocok.forEach(function (x) {
                var q = parseFloat(x.c.qty_pack) || 0;
                postUsage(x.td, q);
                x.td.textContent = q > 0 ? String(q) : '';
                updateRowSummary(x.td.closest('tr'));
            });
            box.classList.add('d-none');
        });
        document.getElementById('btnCadanganBuang').addEventListener('click', function () {
            ubahCadangan(function (d) { cocok.forEach(function (x) { delete d[x.k]; }); });
            box.classList.add('d-none');
        });
    })();
}

// ── Update TOT + Stok Akhir ──────────────────────
// Jumlahkan dari data-val tiap sel (sel yang sedang diedit pakai nilai input live).
function updateRowSummary(tr) {
    if (!tr) return;
    var cells     = tr.querySelectorAll('.td-usage-cell');
    var totalPack = 0;
    cells.forEach(function(td) {
        var inp = td.querySelector('input');
        var v   = inp ? inp.value : td.dataset.val;
        totalPack += parseFloat(v) || 0;
    });

    // Update TOT
    var tdTot = tr.querySelector('.td-total');
    if (tdTot) tdTot.textContent = totalPack > 0 ? Math.round(totalPack) : '';

    // Update stok akhir (boleh negatif jika pemakaian > stok)
    var availBase   = parseFloat(tr.dataset.avail) || 0;
    var ptb         = parseFloat(tr.dataset.ptb)   || 1;
    var ctb         = parseFloat(tr.dataset.ctb)   || 0;
    var closingBase = availBase - (totalPack * ptb);
    var dp          = toDusPack(closingBase, ctb, ptb);

    var DASH   = '<span class="text-muted opacity-50 small">-</span>';
    var tdDus  = tr.querySelector('.td-closing-dus');
    var tdPack = tr.querySelector('.td-closing-pack');
    if (tdDus)  tdDus.innerHTML  = dp.dus  ? dp.dus  : DASH;
    if (tdPack) tdPack.innerHTML = dp.pack ? dp.pack : DASH;
}

function toDusPack(base, ctb, ptb) {
    // Tangani nilai negatif: hitung pada nilai mutlak lalu beri tanda minus.
    var neg = base < 0;
    var b   = Math.abs(base);
    if (!ctb || !ptb) {
        var p = Math.round(b);
        return { dus: 0, pack: neg ? -p : p, base: 0 };
    }
    var dus  = Math.floor(b / ctb);
    var pack = Math.floor((b - dus * ctb) / ptb);
    var rem  = b - dus * ctb - pack * ptb;
    return { dus: neg ? -dus : dus, pack: neg ? -pack : pack, base: neg ? -rem : rem };
}

document.querySelectorAll('.confirm-date-th').forEach(function(th) {
    th.addEventListener('click', function() {
        var el      = this;
        var date    = el.dataset.date;
        var storeId = el.dataset.store;
        var st      = document.getElementById('saveStatus');

        // Selama diproses, klik berikutnya diabaikan. Konfirmasi bisa makan beberapa
        // detik (hitung ulang stok); dulu operator mengklik berkali-kali dan permintaan
        // ganda itu bertabrakan di server (1062 / deadlock) — atau klik kedua malah
        // membatalkan konfirmasi yang baru jadi.
        if (el.dataset.busy === '1') return;
        el.dataset.busy = '1';
        el.style.opacity = '0.5';
        el.style.cursor  = 'wait';
        var lepas = function () { el.dataset.busy = ''; el.style.opacity = ''; el.style.cursor = 'pointer'; };
        // Maksud user sesuai yang TERLIHAT saat mengklik — server tidak membalikkannya
        // kalau ternyata permintaan lain sudah menjalankannya duluan.
        var aksi = el.dataset.confirmed === '1' ? 'batal' : 'konfirmasi';

        st.style.color = '';
        st.textContent = jumlahAntrian() > 0 ? 'Menyimpan dulu sebelum konfirmasi...' : 'Memproses tgl ' + parseInt(date.split('-')[2], 10) + '...';

        // Tunggu semua angka yang baru diketik benar-benar tersimpan. Tanpa ini,
        // menekan konfirmasi dalam jeda 500 ms membuat server menghitung stok
        // tanpa angka terakhir — persis gejala "stok sistem beda dgn pencatatan".
        flushSimpanTertunda().then(function () {
        // Masih ada angka yang gagal terkirim → JANGAN konfirmasi: tanggalnya akan
        // tercentang padahal sebagian pemakaiannya tidak pernah sampai ke server.
        var nGagal = jumlahAntrian(function (s) { return s.gagal; });
        if (nGagal > 0) {
            st.style.color = '#dc3545';
            st.textContent = '⚠ Konfirmasi dibatalkan — ' + nGagal + ' angka belum tersimpan';
            if (window.uiAlert) window.uiAlert(
                nGagal + ' angka (sel bertanda merah) belum berhasil tersimpan ke server karena koneksi bermasalah.\n\n'
                + 'Tunggu koneksi stabil, klik "Kirim ulang sekarang", lalu konfirmasi lagi.',
                { type: 'warning', title: 'Konfirmasi dibatalkan' });
            return;
        }
        return fetch(confirmUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            },
            body: JSON.stringify({ store_id: storeId, date: date, aksi: aksi })
        })
        .then(function(r) {
            // Jawaban bukan JSON (mis. halaman error 500 hosting) tetap dilaporkan, bukan diam.
            return r.json().then(function(data) { return { ok: r.ok, data: data }; },
                                function()     { return { ok: false, data: { error: 'Server error (' + r.status + ') — coba lagi atau muat ulang halaman' } }; });
        })
        .then(function(res) {
            var st  = document.getElementById('saveStatus');
            var day = parseInt(date.split('-')[2]);

            if (!res.ok) {
                // Tampilkan pesan error dari server (mis. urutan belum benar)
                st.style.color  = '#dc3545';
                // 'message' = jawaban sesi habis (419) — lihat bootstrap/app.php
                st.textContent  = '⚠ ' + (res.data.error || res.data.message || 'Tidak bisa dikonfirmasi');
                setTimeout(function() { st.textContent = ''; st.style.color = ''; }, 5000);
                return;
            }

            var confirmed = res.data.status === 'confirmed';
            el.dataset.confirmed = confirmed ? '1' : '0';
            el.style.background  = confirmed ? '#1a7a3c' : '#e74c3c';
            el.title = confirmed
                ? 'Sudah dikonfirmasi — klik untuk batalkan'
                : 'Klik untuk konfirmasi tgl ' + day;
            el.querySelector('.confirm-icon').textContent = confirmed ? '✓' : '·';

            var msg = confirmed ? 'Tgl ' + day + ' dikonfirmasi ✓' : 'Konfirmasi tgl ' + day + ' dibatalkan';
            var fixed = (res.data.fixed || []).length;
            if (fixed > 0) {
                msg += ' · ' + fixed + ' transfer disegarkan otomatis';
            }
            st.style.color  = confirmed ? '#198754' : '#6c757d';
            st.textContent  = msg;
            setTimeout(function() { st.textContent = ''; st.style.color = ''; }, fixed > 0 ? 4000 : 2000);

            laporTransferTerkunci(res.data.locked);
        })
        .catch(function() {
            // Konfirmasi bisa saja sudah diproses server walau jawabannya tidak sampai.
            document.getElementById('saveStatus').textContent = '⚠ Gagal terhubung ke server — refresh halaman untuk melihat status tanggal';
        });
        }).then(lepas, lepas);
    });
});

// Header tabel membeku saat di-scroll: baris ke-2 (tanggal) menempel tepat di bawah
// baris ke-1, jadi tingginya baris ke-1 diukur (bisa 1–3 baris teks karena judul
// seksi boleh membungkus). Tinggi seluruh header juga dipakai sebagai scroll-padding
// supaya sel yang difokus (panah atas/Enter) tidak tertutup header.
(function () {
    var t = document.querySelector('.daily-ledger-table');
    if (!t || !t.tHead || !t.tHead.rows[0]) return;
    var box = t.closest('.dl-scroll');
    function ukur() {
        t.style.setProperty('--dl-h1', t.tHead.rows[0].getBoundingClientRect().height + 'px');
        if (box) {
            box.style.scrollPaddingTop = t.tHead.getBoundingClientRect().height + 'px';
            var kiri = t.querySelector('thead .sticky-col');
            if (kiri) box.style.scrollPaddingLeft = kiri.getBoundingClientRect().width + 'px';
        }
    }
    ukur();
    window.addEventListener('resize', ukur);
    if (window.ResizeObserver) new ResizeObserver(ukur).observe(t.tHead);
})();
</script>

{{-- Reorder bahan baku (per user) — SortableJS di-load lazy hanya saat dipakai --}}
<script>
(function() {
    const table     = document.querySelector('.daily-ledger-table');
    const btnToggle = document.getElementById('btnToggleReorder');
    const btnReset  = document.getElementById('btnResetOrder');
    const status    = document.getElementById('saveStatus');
    if (!table || !btnToggle) return;

    const csrf       = '{{ csrf_token() }}';
    const saveUrl    = '{{ route("inventory.daily-ledger.save-order") }}';
    const resetUrl   = '{{ route("inventory.daily-ledger.reset-order") }}';
    let sortable     = null;
    let reorderMode  = false;
    let sortableLoaded = false;

    function loadSortable(cb) {
        if (typeof Sortable !== 'undefined') { cb(); return; }
        if (sortableLoaded) { var t = setInterval(function(){ if(typeof Sortable!=='undefined'){clearInterval(t);cb();} },50); return; }
        sortableLoaded = true;
        var s = document.createElement('script');
        s.src = 'https://cdn.jsdelivr.net/npm/sortablejs@1.15.3/Sortable.min.js';
        s.onload = cb;
        document.head.appendChild(s);
    }

    btnToggle.addEventListener('click', function() {
        reorderMode = !reorderMode;
        if (reorderMode) {
            loadSortable(function() {
                table.classList.add('reorder-mode');
                btnToggle.classList.remove('btn-outline-primary');
                btnToggle.classList.add('btn-primary');
                btnToggle.innerHTML = '<i class="bi bi-check-lg me-1"></i> Selesai';
                sortable = Sortable.create(table.querySelector('tbody.dl-body'), {
                    draggable: 'tr',
                    handle: '.drag-handle',
                    animation: 150,
                    ghostClass: 'sortable-ghost',
                    onEnd: saveOrder,
                });
            });
        } else {
            table.classList.remove('reorder-mode');
            btnToggle.classList.remove('btn-primary');
            btnToggle.classList.add('btn-outline-primary');
            btnToggle.innerHTML = '<i class="bi bi-arrows-move me-1"></i> Atur Urutan';
            if (sortable) { sortable.destroy(); sortable = null; }
        }
    });

    function saveOrder() {
        // Urutan disimpan per BARIS (bahan × kemasan) dan melekat ke TOKO
        const rows = Array.from(table.querySelectorAll('tbody.dl-body > tr'))
                          .map(tr => ({
                              ingredient_id: parseInt(tr.dataset.ing, 10),
                              packaging_id:  parseInt(tr.dataset.pkg, 10) || 0,
                          }));
        status.textContent = 'Menyimpan urutan…';
        fetch(saveUrl, {
            method: 'POST',
            headers: {'Content-Type':'application/json','X-CSRF-TOKEN':csrf,'Accept':'application/json'},
            body: JSON.stringify({ store_id: table.dataset.store, rows: rows }),
        })
        .then(r => r.json())
        .then(() => { status.textContent = '✓ Urutan tersimpan'; setTimeout(() => status.textContent = '', 1500); })
        .catch(() => { status.textContent = '⚠ Gagal simpan urutan'; });
    }

    btnReset.addEventListener('click', async function() {
        if (!(await uiConfirm('Reset urutan ke default (kategori → nama)?', { type: 'warning', confirmText: 'Ya, reset' }))) return;
        fetch(resetUrl, {
            method: 'POST',
            headers: {'Content-Type':'application/json','X-CSRF-TOKEN':csrf,'Accept':'application/json'},
            body: JSON.stringify({ store_id: table.dataset.store }),
        })
        .then(r => r.json())
        .then(() => { location.reload(); })
        .catch(() => { status.textContent = '⚠ Gagal reset'; });
    });
})();
</script>
@endpush
