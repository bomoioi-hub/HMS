@extends('layouts.hms')

@section('title', 'Ubah '.$reservation->code)
@section('heading', 'Ubah Menginap · '.$reservation->code)

@section('content')
    @php
        $isConfirmed = $reservation->status === \App\Models\Reservation::CONFIRMED;
        $isInHouse = $reservation->status === \App\Models\Reservation::CHECKED_IN;
    @endphp

    <section class="rounded-xl border border-slate-200 bg-white p-5 text-sm text-slate-600">
        <p class="text-lg font-medium text-slate-800">{{ $reservation->guest->full_name }}</p>
        <p>Kamar {{ $reservation->room?->number ?? '—' }} ({{ $reservation->roomType->name }}) · {{ $reservation->check_in_date->format('d-m-Y') }} s.d. {{ $reservation->check_out_date->format('d-m-Y') }} · {{ $reservation->nights() }} malam</p>
        <p>Rp {{ number_format((float) $reservation->rate_per_night, 0, ',', '.') }} per malam · {{ $reservation->statusLabel() }}</p>
        <a href="{{ route('folio.show', $reservation) }}" class="text-[#14304F] underline">Buka folio</a>
    </section>

    @if ($isConfirmed || $isInHouse)
        <section class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @if ($isConfirmed)
                <form method="POST" action="{{ route('reservations.reschedule', $reservation) }}" class="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
                    @csrf
                    @method('PUT')
                    <h2 class="text-sm font-semibold text-slate-700">Ubah Tanggal</h2>
                    <label class="block text-sm text-slate-700">Check-in
                        <input type="date" name="check_in_date" value="{{ old('check_in_date', $reservation->check_in_date->toDateString()) }}" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    </label>
                    <label class="block text-sm text-slate-700">Check-out
                        <input type="date" name="check_out_date" value="{{ old('check_out_date', $reservation->check_out_date->toDateString()) }}" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    </label>
                    <button class="rounded-lg bg-[#14304F] px-4 py-2 text-sm text-white hover:bg-[#1d4170]">Simpan Tanggal</button>
                </form>
            @elsecan('frontoffice.checkin')
                <form method="POST" action="{{ route('reservations.extend', $reservation) }}" class="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
                    @csrf
                    <h2 class="text-sm font-semibold text-slate-700">Perpanjang Menginap</h2>
                    <label class="block text-sm text-slate-700">Check-out baru
                        <input type="date" name="check_out_date" min="{{ $reservation->check_out_date->copy()->addDay()->toDateString() }}" value="{{ old('check_out_date') }}" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    </label>
                    <p class="text-xs text-slate-500">Sewa malam tambahan, service charge, dan PBJT langsung dibebankan ke folio.</p>
                    <button class="rounded-lg bg-[#14304F] px-4 py-2 text-sm text-white hover:bg-[#1d4170]">Perpanjang</button>
                </form>
            @endif

            @if ($isConfirmed || auth()->user()->can('frontoffice.checkin'))
                <form method="POST" action="{{ route('reservations.move', $reservation) }}" class="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
                    @csrf
                    <h2 class="text-sm font-semibold text-slate-700">Pindah Kamar</h2>
                    <label class="block text-sm text-slate-700">Kamar tujuan
                        <select name="room_id" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            <option value="">— pilih kamar —</option>
                            @foreach ($rooms as $room)
                                <option value="{{ $room->id }}" @selected(old('room_id') == $room->id)>{{ $room->number }} · {{ $room->roomType->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <input name="reason" required maxlength="200" value="{{ old('reason') }}" placeholder="Alasan pindah" class="w-full rounded-lg border-slate-300 text-sm">
                    <p class="text-xs text-slate-500">
                        Tarif per malam tidak berubah.
                        {{ $isInHouse ? 'Hanya kamar yang siap huni yang ditampilkan.' : '' }}
                        @cannot('rates.manage') Pindah ke tipe lain memerlukan Hotel Manager. @endcannot
                    </p>
                    <button class="rounded-lg bg-[#14304F] px-4 py-2 text-sm text-white hover:bg-[#1d4170]">Pindahkan</button>
                </form>
            @endif
        </section>
    @else
        <p class="text-sm text-slate-500">Reservasi ini sudah tidak aktif, sehingga tidak dapat diubah.</p>
    @endif
@endsection
