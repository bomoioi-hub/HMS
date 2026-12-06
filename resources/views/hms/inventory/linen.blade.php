@extends('layouts.hms')

@section('title', 'Kebutuhan Linen')
@section('heading', 'Kebutuhan Linen per Tipe Kamar')

@section('content')
    <div class="grid gap-6 xl:grid-cols-3">
        <section class="xl:col-span-2 rounded-2xl bg-white border border-slate-200 p-5">
            <h2 class="font-semibold text-[#14304F] mb-3">Kebutuhan per Pembersihan</h2>
            <p class="text-xs text-slate-500 mb-3">Jumlah ini dikeluarkan dari persediaan setiap kali staf mencatat linen pada tugas pembersihan kamar bertipe tersebut.</p>
            @forelse ($roomTypes as $type)
                <div class="mb-4 rounded-xl border border-slate-100 p-3">
                    <p class="font-semibold text-slate-800">{{ $type->name }}</p>
                    @if ($type->supplies->isEmpty())
                        <p class="mt-1 text-xs text-amber-700">Belum ada kebutuhan. Pencatatan linen pada kamar tipe ini akan ditolak.</p>
                    @else
                        <table class="mt-2 w-full text-sm">
                            <thead class="text-left text-xs uppercase text-slate-500">
                                <tr><th class="py-1">Barang</th><th class="text-right">Jumlah</th><th></th></tr>
                            </thead>
                            <tbody>
                                @foreach ($type->supplies as $supply)
                                    <tr class="border-t border-slate-100">
                                        <td class="py-1">{{ $supply->item->name }} <span class="text-xs text-slate-500">({{ $supply->item->unit }})</span></td>
                                        <td class="text-right">{{ rtrim(rtrim(number_format((float) $supply->quantity_per_clean, 3, ',', '.'), '0'), ',') }}</td>
                                        <td class="text-right">
                                            @can('inventory.manage')
                                                <form method="POST" action="{{ route('inventory.linen.destroy', $supply) }}" class="inline">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="text-xs text-rose-700 underline">Hapus</button>
                                                </form>
                                            @endcan
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            @empty
                <p class="text-sm text-slate-500">Belum ada tipe kamar aktif.</p>
            @endforelse
        </section>

        @can('inventory.manage')
            <section class="rounded-2xl bg-white border border-slate-200 p-5 h-fit">
                <h2 class="font-semibold text-[#14304F] mb-3">Tetapkan Kebutuhan</h2>
                <p class="text-xs text-slate-500 mb-3">Jika barang sudah ada untuk tipe kamar tersebut, jumlahnya diganti dengan nilai baru.</p>
                <form method="POST" action="{{ route('inventory.linen.store') }}" class="space-y-3">
                    @csrf
                    <label class="block">
                        <span class="text-sm font-medium text-slate-700">Tipe kamar</span>
                        <select name="room_type_id" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            @foreach ($roomTypes as $type)
                                <option value="{{ $type->id }}" @selected(old('room_type_id') == $type->id)>{{ $type->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block">
                        <span class="text-sm font-medium text-slate-700">Barang</span>
                        <select name="inventory_item_id" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            @foreach ($items as $item)
                                <option value="{{ $item->id }}" @selected(old('inventory_item_id') == $item->id)>{{ $item->name }} ({{ $item->unit }})</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block">
                        <span class="text-sm font-medium text-slate-700">Jumlah per pembersihan</span>
                        <input type="number" step="0.001" min="0.001" name="quantity_per_clean" required value="{{ old('quantity_per_clean') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    </label>
                    <button class="w-full rounded-lg bg-[#14304F] px-4 py-2 text-sm text-white hover:bg-[#1d4170]">Simpan Kebutuhan</button>
                </form>
            </section>
        @endcan
    </div>
@endsection
