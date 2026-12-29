@extends('layouts.hms')

@section('title', 'Dashboard')
@section('heading', 'Dashboard · '.$date->translatedFormat('d-m-Y'))

@section('content')
    @php
        $card = 'rounded-xl bg-white border border-slate-200 p-5';
        $label = 'text-xs uppercase tracking-wide text-slate-500';
        $value = 'mt-2 text-2xl font-medium text-slate-800';
        $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
    @endphp

    <section>
        <h2 class="mb-3 text-sm font-semibold text-slate-600">Status Kamar ({{ $rooms['total'] }} kamar)</h2>
        <div class="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-8 gap-3">
            @foreach ([
                ['Kamar Tersedia', $rooms['available']],
                ['Terisi', $rooms['occupied']],
                ['Dipesan', $rooms['reserved']],
                ['Kosong Kotor', $rooms['vacant_dirty']],
                ['Sedang Dibersihkan', $rooms['cleaning']],
                ['Rusak', $rooms['out_of_order']],
                ['Tidak Dipakai', $rooms['out_of_service']],
                ['Tingkat Hunian', $occupancy_rate.'%'],
            ] as [$name, $num])
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <p class="text-xs text-slate-500">{{ $name }}</p>
                    <p class="mt-1 text-xl font-medium text-slate-800">{{ $num }}</p>
                </div>
            @endforeach
        </div>
    </section>

    <section class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="{{ $card }}">
            <p class="{{ $label }}">Arrival Hari Ini</p>
            <p class="{{ $value }}">{{ $arrivals }}</p>
            <p class="mt-1 text-xs text-slate-500">Reservasi terkonfirmasi dengan tanggal masuk hari ini</p>
        </div>
        <div class="{{ $card }}">
            <p class="{{ $label }}">Departure Hari Ini</p>
            <p class="{{ $value }}">{{ $departures }}</p>
            <p class="mt-1 text-xs text-slate-500">Tamu in-house dengan tanggal keluar hari ini</p>
        </div>
        <div class="{{ $card }}">
            <p class="{{ $label }}">Tamu Saat Ini</p>
            <p class="{{ $value }}">{{ $current_guests }}</p>
            <p class="mt-1 text-xs text-slate-500">Reservasi berstatus sudah check-in</p>
        </div>
        <div class="{{ $card }}">
            <p class="{{ $label }}">Pendapatan Kamar Malam Ini</p>
            <p class="{{ $value }}">{{ $rp($room_revenue_tonight) }}</p>
            <p class="mt-1 text-xs text-slate-500">Dari tarif reservasi tamu in-house</p>
        </div>
        <div class="{{ $card }}">
            <p class="{{ $label }}">ADR</p>
            <p class="{{ $value }}">{{ $rp($adr) }}</p>
            <p class="mt-1 text-xs text-slate-500">Rata-rata tarif kamar tamu in-house</p>
        </div>
        <div class="{{ $card }}">
            <p class="{{ $label }}">RevPAR</p>
            <p class="{{ $value }}">{{ $rp($revpar) }}</p>
            <p class="mt-1 text-xs text-slate-500">Pendapatan kamar dibagi kamar tersedia jual</p>
        </div>
        <div class="{{ $card }}">
            <p class="{{ $label }}">Tagihan Belum Lunas</p>
            <p class="{{ $value }}">{{ $rp($outstanding) }}</p>
            <p class="mt-1 text-xs text-slate-500">Total saldo positif pada folio yang masih terbuka</p>
        </div>
        <div class="{{ $card }}">
            <p class="{{ $label }}">Pendapatan Restoran Hari Ini</p>
            <p class="{{ $value }}">{{ $rp($restaurant_revenue_today) }}</p>
            <p class="mt-1 text-xs text-slate-500">Bulan ini {{ $rp($restaurant_revenue_month) }}, tanpa service charge dan PBJT</p>
        </div>
        <div class="{{ $card }}">
            <p class="{{ $label }}">RFID</p>
            <p class="mt-2 text-sm text-slate-700">Aktif: <span class="font-semibold">{{ $rfid['active_cards'] }}</span></p>
            <p class="text-sm text-slate-700">Menunggu verifikasi: <span class="font-semibold">{{ $rfid['pending_cards'] }}</span></p>
            <p class="text-sm text-slate-700">Gagal dienkode hari ini: <span class="font-semibold">{{ $rfid['failed_issuances_today'] }}</span></p>
        </div>
    </section>

    <section class="grid grid-cols-1 xl:grid-cols-3 gap-4">
        <div class="{{ $card }} xl:col-span-2">
            <h2 class="text-sm font-semibold text-slate-700 mb-3">Aktivitas Terbaru (jejak audit)</h2>
            @forelse ($recent_activity as $log)
                <div class="flex justify-between border-b border-slate-100 py-2 text-sm last:border-0">
                    <span class="text-slate-700">{{ $log->action }}</span>
                    <span class="text-slate-400">{{ $log->created_at->timezone('Asia/Jakarta')->format('d-m-Y H:i') }}</span>
                </div>
            @empty
                <p class="text-sm text-slate-500">Belum ada aktivitas tercatat.</p>
            @endforelse
        </div>
        <div class="{{ $card }}">
            <h2 class="text-sm font-semibold text-slate-700 mb-3">Peringatan Operasional</h2>
            <ul class="space-y-2 text-sm text-slate-700">
                @if ($rooms['out_of_order'] > 0)
                    <li>{{ $rooms['out_of_order'] }} kamar dalam status Rusak.</li>
                @endif
                @if ($devices['offline'] > 0)
                    <li>{{ $devices['offline'] }} perangkat offline.</li>
                @endif
                @if ($rfid['pending_cards'] > 0)
                    <li>{{ $rfid['pending_cards'] }} kartu menunggu verifikasi manual.</li>
                @endif
                @if ($devices['simulation'] > 0)
                    <li>{{ $devices['simulation'] }} perangkat berjalan dalam mode [SIMULASI].</li>
                @endif
                @if ($rooms['out_of_order'] === 0 && $devices['offline'] === 0 && $rfid['pending_cards'] === 0)
                    <li class="text-slate-500">Tidak ada peringatan aktif.</li>
                @endif
            </ul>
        </div>
    </section>
@endsection
