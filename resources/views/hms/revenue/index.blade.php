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
            <p class="text-xs text-slate-500">{{ $metrics['rooms'] }} kamar selama {{ $metrics['days'] }} hari</p>
        </div>
    </div>

    <div class="mt-6 grid gap-4 md:grid-cols-2">
        <div class="rounded-2xl bg-white border border-slate-200 p-5">
            <p class="text-xs uppercase text-slate-500">Pendapatan makanan dan minuman (akun 4102)</p>
            <p class="mt-1 text-2xl font-semibold text-[#14304F]">Rp {{ $fbDisplay }}</p>
            <p class="text-xs text-slate-500">Dibaca dari jurnal pada rentang tanggal ini, tanpa PBJT dan service charge.</p>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200 p-5">
            <p class="text-xs uppercase text-slate-500">Total pendapatan kamar dan F&amp;B</p>
            <p class="mt-1 text-2xl font-semibold text-[#14304F]">Rp {{ $totalDisplay }}</p>
            <p class="text-xs text-slate-500">Pendapatan kamar dari reservasi ditambah pendapatan F&amp;B dari jurnal.</p>
        </div>
    </div>

    <div class="mt-6 rounded-2xl bg-white border border-slate-200 p-5 text-sm text-slate-600 space-y-2">
        <p>Okupansi adalah malam terjual dibagi malam kamar tersedia. ADR adalah pendapatan kamar dibagi malam terjual, dan RevPAR adalah pendapatan kamar dibagi malam kamar tersedia.</p>
        <p>Hanya reservasi yang sudah check-in atau check-out yang dihitung. Tamu yang masih menginap hanya dihitung sampai malam ini. Kepulangan lebih awal mengurangi malam terjual, sedangkan kepulangan lebih lambat tidak menambah malam. Pendapatan kamar memakai tarif yang tersimpan di reservasi, termasuk diskon yang sudah diterapkan.</p>
        <p>Kamar tersedia dihitung dari riwayat status. Hari ketika kamar berstatus Rusak (Out of Order) atau Tidak Dipakai (Out of Service) pada awal hari tidak dihitung sebagai malam tersedia. Riwayat dimulai dari perubahan status pertama yang tercatat di sistem. Kamar tanpa riwayat dianggap memakai status saat ini sepanjang rentang. Service charge dan PBJT tidak termasuk dalam pendapatan.</p>
    </div>
@endsection
