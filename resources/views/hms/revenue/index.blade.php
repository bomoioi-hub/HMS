@extends('layouts.hms')

@section('title', 'Laporan Revenue')
@section('heading', 'Laporan Revenue Kamar')

@section('content')
    <form method="GET" action="{{ route('revenue.index') }}" class="flex flex-wrap items-end gap-3 mb-6 text-sm">
        <label class="block">Dari<input name="start" type="date" value="{{ $start->toDateString() }}" class="mt-1 rounded-lg border-slate-300"></label>
        <label class="block">Sampai (termasuk)<input name="end" type="date" value="{{ $end->toDateString() }}" class="mt-1 rounded-lg border-slate-300"></label>
        <button class="rounded-lg bg-[#14304F] px-4 py-2 text-white">Tampilkan</button>
    </form>

    <div class="grid gap-4 md:grid-cols-3">
        <div class="rounded-2xl bg-white border border-slate-200 p-5">
            <p class="text-xs uppercase text-slate-500">Okupansi</p>
            <p class="mt-1 text-2xl font-semibold text-[#14304F]">{{ number_format($metrics['occupancy_percent'], 2, ',', '.') }}%</p>
            <p class="text-xs text-slate-500">{{ $metrics['nights_sold'] }} malam terjual dari {{ $metrics['available_room_nights'] }} malam kamar tersedia</p>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200 p-5">
            <p class="text-xs uppercase text-slate-500">ADR (rata-rata tarif kamar terjual)</p>
            <p class="mt-1 text-2xl font-semibold text-[#14304F]">Rp {{ $adrDisplay }}</p>
            <p class="text-xs text-slate-500">Pendapatan kamar Rp {{ $revenueDisplay }}</p>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200 p-5">
            <p class="text-xs uppercase text-slate-500">RevPAR (pendapatan per kamar tersedia)</p>
            <p class="mt-1 text-2xl font-semibold text-[#14304F]">Rp {{ $revparDisplay }}</p>
            <p class="text-xs text-slate-500">{{ $metrics['rooms'] }} kamar aktif selama {{ $metrics['days'] }} hari</p>
        </div>
    </div>

    <div class="mt-6 rounded-2xl bg-white border border-slate-200 p-5 text-sm text-slate-600 space-y-2">
        <p>Okupansi adalah malam terjual dibagi malam kamar tersedia. ADR adalah pendapatan kamar dibagi malam terjual, dan RevPAR adalah pendapatan kamar dibagi malam kamar tersedia.</p>
        <p>Hanya reservasi yang sudah check-in atau check-out yang dihitung. Tamu yang masih menginap hanya dihitung sampai malam ini. Pendapatan memakai tarif yang tersimpan di reservasi, termasuk diskon yang sudah diterapkan. Pendapatan restoran dan layanan lain tidak termasuk.</p>
        <p>Jumlah kamar tersedia memakai kamar aktif saat ini, sehingga perubahan status kamar di masa lalu belum tercermin. Reservasi check-out dihitung sesuai tanggal yang tercatat, sehingga kepulangan lebih awal belum dikurangkan.</p>
    </div>
@endsection
