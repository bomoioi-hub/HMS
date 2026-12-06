@extends('layouts.hms')

@section('title', 'Terbitkan Kartu')
@section('heading', 'Terbitkan Kartu RFID')

@section('content')
    @if ($encoders->isEmpty())
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Belum ada encoder RFID aktif. Tambahkan perangkat pada menu Perangkat Keras terlebih dahulu.
        </div>
    @endif

    <form method="POST" action="{{ route('rfid.store') }}" class="grid grid-cols-1 md:grid-cols-2 gap-4 rounded-2xl border border-slate-200 bg-white p-6">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">

        <label class="block md:col-span-2">
            <span class="text-sm font-medium text-slate-700">Reservasi</span>
            <select name="reservation_id" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                <option value="">— pilih reservasi aktif —</option>
                @foreach ($reservations as $r)
                    <option value="{{ $r->id }}" @selected(old('reservation_id') == $r->id)>
                        {{ $r->code }} · {{ $r->guest->full_name }} · Kamar {{ $r->room->number }} · {{ $r->check_in_date->format('d-m-Y') }} s.d. {{ $r->check_out_date->format('d-m-Y') }}
                    </option>
                @endforeach
            </select>
        </label>

        <label class="block md:col-span-2">
            <span class="text-sm font-medium text-slate-700">Encoder</span>
            <select name="device_id" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                @foreach ($encoders as $device)
                    <option value="{{ $device->id }}" @selected(old('device_id') == $device->id)>
                        {{ $device->name }} — {{ $device->isSimulation() ? '[SIMULASI]' : 'Perangkat live' }}
                    </option>
                @endforeach
            </select>
        </label>

        <label class="flex items-center gap-2 text-sm text-slate-700 md:col-span-2">
            <input type="checkbox" name="simulate_failure" value="1" class="rounded border-slate-300">
            Uji jalur kegagalan (hanya untuk encoder [SIMULASI])
        </label>

        <div class="md:col-span-2 rounded-xl bg-slate-50 p-4 text-xs text-slate-600">
            Masa berlaku kartu mengikuti jam check-in dan check-out standar hotel. Jika encoder gagal menulis, kartu tidak dicatat sebagai berhasil.
            Jika halaman tidak merespons, jangan kirim ulang formulir. Periksa riwayat penerbitan terlebih dahulu.
        </div>

        <div class="md:col-span-2 flex justify-end">
            <button class="rounded-lg bg-[#14304F] px-5 py-2 text-sm text-white hover:bg-[#1d4170] disabled:opacity-40" @disabled($encoders->isEmpty())>Terbitkan</button>
        </div>
    </form>
@endsection
