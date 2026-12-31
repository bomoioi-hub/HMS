@extends('layouts.hms')

@section('title', 'Reservasi Baru')
@section('heading', 'Reservasi Baru')

@section('content')
    {{-- Langkah 1: pilih tanggal untuk melihat ketersediaan. --}}
    <form method="GET" class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-5">
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Check-in</span>
            <input type="date" name="check_in_date" value="{{ $checkIn }}" required class="mt-1 rounded-lg border-slate-300 text-sm">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Check-out</span>
            <input type="date" name="check_out_date" value="{{ $checkOut }}" required class="mt-1 rounded-lg border-slate-300 text-sm">
        </label>
        <button class="rounded-lg bg-slate-700 px-4 py-2 text-sm text-white hover:bg-slate-800">Cek Ketersediaan</button>
    </form>

    @if ($availabilityByType)
        <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
            @foreach ($availabilityByType as $row)
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <p class="text-xs text-slate-500">{{ $row['type']->name }}</p>
                    <p class="text-xl font-medium text-slate-800">{{ $row['available'] }} <span class="text-xs font-normal text-slate-500">kamar kosong</span></p>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Langkah 2: isi data reservasi. --}}
    <form method="POST" action="{{ route('reservations.store') }}" class="grid grid-cols-1 md:grid-cols-2 gap-4 rounded-xl border border-slate-200 bg-white p-6">
        @csrf
        <label class="block md:col-span-2">
            <span class="text-sm font-medium text-slate-700">Tamu</span>
            <select name="guest_id" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                <option value="">— pilih tamu —</option>
                @foreach ($guests as $g)
                    <option value="{{ $g->id }}" @selected(old('guest_id') == $g->id)>{{ $g->full_name }}</option>
                @endforeach
            </select>
            <a href="{{ route('guests.create') }}" class="mt-1 inline-block text-xs text-[#14304F] underline">Tambah tamu baru</a>
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Tipe kamar</span>
            <select name="room_type_id" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                <option value="">— otomatis dari kamar terpilih —</option>
                @foreach ($roomTypes as $t)
                    <option value="{{ $t->id }}" @selected(old('room_type_id') == $t->id)>{{ $t->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Kamar tertentu <span class="text-xs text-slate-500">(opsional)</span></span>
            <select name="room_id" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                <option value="">— sistem memilih kamar kosong —</option>
                @foreach ($rooms as $room)
                    <option value="{{ $room->id }}" @selected(old('room_id') == $room->id)>{{ $room->number }}</option>
                @endforeach
            </select>
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Check-in</span>
            <input type="date" name="check_in_date" value="{{ old('check_in_date', $checkIn) }}" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Check-out</span>
            <input type="date" name="check_out_date" value="{{ old('check_out_date', $checkOut) }}" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Dewasa</span>
            <input type="number" name="adults" min="1" max="10" value="{{ old('adults', 1) }}" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Anak</span>
            <input type="number" name="children" min="0" max="10" value="{{ old('children', 0) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Sumber</span>
            <select name="source" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                @foreach (['direct' => 'Langsung', 'walk_in' => 'Walk-in', 'phone' => 'Telepon', 'ota' => 'OTA', 'corporate' => 'Korporat'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('source') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Perusahaan atau agen <span class="text-xs text-slate-500">(opsional, untuk tagihan city ledger)</span></span>
            <select name="company_id" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                <option value="">— tamu membayar sendiri —</option>
                @foreach ($companies as $company)
                    <option value="{{ $company->id }}" @selected(old('company_id') == $company->id)>{{ $company->name }}</option>
                @endforeach
            </select>
        </label>
        @can('rates.manage')
            <label class="block">
                <span class="text-sm font-medium text-slate-700">Diskon kamar (%) <span class="text-xs text-slate-500">(maksimal 50, hanya Hotel Manager)</span></span>
                <input type="number" step="0.01" min="0" max="50" name="discount_percent" value="{{ old('discount_percent') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
            </label>
        @endcan
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Tarif per malam (Rp) <span class="text-xs text-slate-500">(kosong = tarif dari kalender tarif; mengubah tarif hanya oleh Hotel Manager)</span></span>
            <input type="number" step="1000" min="0" name="rate_per_night" value="{{ old('rate_per_night') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Deposit (Rp)</span>
            <input type="number" step="1000" min="0" name="deposit_amount" value="{{ old('deposit_amount', 0) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Kode grup (opsional)</span>
            <input type="text" name="group_code" maxlength="30" value="{{ old('group_code') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm uppercase" placeholder="contoh: PERNIKAHAN-2027">
        </label>
        <label class="block md:col-span-2">
            <span class="text-sm font-medium text-slate-700">Catatan</span>
            <textarea name="notes" rows="2" class="mt-1 w-full rounded-lg border-slate-300 text-sm">{{ old('notes') }}</textarea>
        </label>
        <div class="md:col-span-2 flex justify-end">
            <button class="rounded-lg bg-[#14304F] px-5 py-2 text-sm text-white hover:bg-[#1d4170]">Simpan Reservasi</button>
        </div>
    </form>
@endsection
