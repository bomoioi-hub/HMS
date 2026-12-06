@extends('layouts.hms')

@section('title', 'Tarif PBJT')
@section('heading', 'Tarif PBJT · '.$region)

@section('content')
    <div class="grid gap-6 xl:grid-cols-3">
        <section class="xl:col-span-2 rounded-2xl bg-white border border-slate-200 p-5">
            <h2 class="font-semibold text-[#14304F] mb-3">Tarif Aktif Hari Ini</h2>
            <p class="text-xs text-slate-500 mb-3">Tarif hanya boleh diisi berdasarkan peraturan daerah yang berlaku. Sistem tidak menyimpan persentase pajak bawaan.</p>
            <table class="w-full text-sm">
                <thead class="text-left text-xs uppercase text-slate-500">
                    <tr><th class="py-2">Kategori</th><th>Rentang batas</th><th>Tarif aktif</th></tr>
                </thead>
                <tbody>
                    @foreach ($categories as $row)
                        <tr class="border-t border-slate-100">
                            <td class="py-2">{{ $row['category']->name }}</td>
                            <td>{{ $row['category']->band_min_percent }}% – {{ $row['category']->band_max_percent }}%</td>
                            <td>
                                @if ($row['active'])
                                    <span class="font-medium">{{ $row['active']->rate_percent }}%</span>
                                    <span class="block text-xs text-slate-500">{{ $row['active']->legal_reference }}</span>
                                @else
                                    <span class="text-rose-700">Belum dikonfigurasi</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <h3 class="font-semibold text-[#14304F] mt-6 mb-2">Riwayat Tarif</h3>
            @forelse ($history as $rate)
                <p class="text-xs border-t border-slate-100 py-1">
                    {{ $rate->category->name }} · {{ $rate->rate_percent }}% · {{ $rate->effective_from->format('d-m-Y') }} s.d. {{ $rate->effective_to?->format('d-m-Y') ?? 'sekarang' }} · {{ $rate->legal_reference }} · oleh {{ $rate->creator?->name }}
                </p>
            @empty
                <p class="text-sm text-slate-500">Belum ada tarif yang dicatat.</p>
            @endforelse
        </section>

        @can('tax.configure')
            <section class="rounded-2xl bg-white border border-slate-200 p-5">
                <h2 class="font-semibold text-[#14304F] mb-3">Tambah Tarif</h2>
                <form method="POST" action="{{ route('tax.store') }}" class="space-y-3 text-sm">
                    @csrf
                    <select name="tax_category_id" required class="w-full rounded-lg border-slate-300">
                        @foreach ($categories as $row)
                            <option value="{{ $row['category']->id }}">{{ $row['category']->name }}</option>
                        @endforeach
                    </select>
                    <input name="rate_percent" type="number" step="0.01" min="0" max="100" required placeholder="Tarif (%)" class="w-full rounded-lg border-slate-300">
                    <label class="block text-xs">Berlaku mulai<input name="effective_from" type="date" required class="mt-1 w-full rounded-lg border-slate-300"></label>
                    <label class="block text-xs">Berlaku sampai (kosongkan jika tanpa batas)<input name="effective_to" type="date" class="mt-1 w-full rounded-lg border-slate-300"></label>
                    <input name="legal_reference" required maxlength="255" placeholder="Dasar hukum, mis. nomor dan tahun Perda" class="w-full rounded-lg border-slate-300">
                    <button class="w-full rounded-lg bg-[#14304F] py-2 text-white">Simpan Tarif</button>
                </form>
            </section>
        @endcan
    </div>
@endsection
