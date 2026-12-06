@extends('layouts.hms')

@section('title', 'Kalender Tarif')
@section('heading', 'Kalender Tarif Musiman')

@section('content')
    <div class="grid gap-6 xl:grid-cols-3">
        <section class="xl:col-span-2 rounded-2xl bg-white border border-slate-200 p-5">
            <h2 class="font-semibold text-[#14304F] mb-3">Periode Tarif</h2>
            <p class="text-xs text-slate-500 mb-3">Malam yang tidak termasuk periode mana pun memakai tarif dasar tipe kamar. Tarif reservasi yang sudah dibuat tidak berubah jika periode diubah kemudian.</p>
            <table class="w-full text-sm">
                <thead class="text-left text-xs uppercase text-slate-500">
                    <tr><th class="py-2">Tipe kamar</th><th>Periode</th><th>Nama</th><th class="text-right">Tarif / malam</th><th>Dibuat oleh</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($periods as $period)
                        <tr class="border-t border-slate-100">
                            <td class="py-2">{{ $period->roomType->name }}</td>
                            <td>{{ $period->start_date->format('d-m-Y') }} s.d. {{ $period->end_date->format('d-m-Y') }}</td>
                            <td>{{ $period->name }}</td>
                            <td class="text-right">Rp {{ number_format((float) $period->rate_per_night, 0, ',', '.') }}</td>
                            <td class="text-xs text-slate-500">{{ $period->creator?->name }}</td>
                            <td class="text-right text-xs whitespace-nowrap">
                                <details>
                                    <summary class="cursor-pointer text-[#14304F] underline">Ubah</summary>
                                    <form method="POST" action="{{ route('rates.update', $period) }}" class="mt-2 space-y-2 text-left w-56 ml-auto">
                                        @csrf
                                        @method('PUT')
                                        <input name="name" required maxlength="100" value="{{ $period->name }}" class="w-full rounded-lg border-slate-300 text-xs">
                                        <input name="start_date" type="date" required value="{{ $period->start_date->toDateString() }}" class="w-full rounded-lg border-slate-300 text-xs">
                                        <input name="end_date" type="date" required value="{{ $period->end_date->toDateString() }}" class="w-full rounded-lg border-slate-300 text-xs">
                                        <input name="rate_per_night" type="number" step="0.01" min="0.01" required value="{{ (float) $period->rate_per_night }}" class="w-full rounded-lg border-slate-300 text-xs">
                                        <button class="w-full rounded-lg bg-[#14304F] py-1 text-white">Simpan Perubahan</button>
                                    </form>
                                </details>
                                <form method="POST" action="{{ route('rates.destroy', $period) }}" class="mt-1" onsubmit="return confirm('Hapus periode ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="text-rose-700 underline">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-3 text-slate-500">Belum ada periode tarif musiman.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <section class="rounded-2xl bg-white border border-slate-200 p-5">
            <h2 class="font-semibold text-[#14304F] mb-3">Tambah Periode</h2>
            <form method="POST" action="{{ route('rates.store') }}" class="space-y-3 text-sm">
                @csrf
                <select name="room_type_id" required class="w-full rounded-lg border-slate-300">
                    @foreach ($roomTypes as $roomType)
                        <option value="{{ $roomType->id }}">{{ $roomType->name }} (dasar Rp {{ number_format((float) $roomType->base_rate, 0, ',', '.') }})</option>
                    @endforeach
                </select>
                <input name="name" required maxlength="100" placeholder="Nama periode, mis. Libur Akhir Tahun" value="{{ old('name') }}" class="w-full rounded-lg border-slate-300">
                <label class="block text-xs">Tanggal awal malam<input name="start_date" type="date" required value="{{ old('start_date') }}" class="mt-1 w-full rounded-lg border-slate-300"></label>
                <label class="block text-xs">Tanggal akhir malam (termasuk)<input name="end_date" type="date" required value="{{ old('end_date') }}" class="mt-1 w-full rounded-lg border-slate-300"></label>
                <input name="rate_per_night" type="number" step="0.01" min="0.01" required placeholder="Tarif per malam (Rp)" value="{{ old('rate_per_night') }}" class="w-full rounded-lg border-slate-300">
                <button class="w-full rounded-lg bg-[#14304F] py-2 text-white">Simpan Periode</button>
            </form>
        </section>
    </div>
@endsection
