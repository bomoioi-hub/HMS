@extends('layouts.hms')

@section('title', 'Persediaan')
@section('heading', 'Persediaan Barang')

@section('content')
    <div class="mb-4 flex justify-end">
        <a href="{{ route('inventory.linen.index') }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm hover:bg-slate-50">Kebutuhan linen per tipe kamar</a>
    </div>
    @if ($lowStockItems->isNotEmpty())
        <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            <p class="font-medium">Stok menipis: {{ $lowStockItems->count() }} barang sudah sama dengan atau di bawah stok minimum.</p>
            <ul class="mt-1 list-disc pl-5">
                @foreach ($lowStockItems as $lowItem)
                    <li>{{ $lowItem->name }} ({{ $lowItem->code }}): saldo {{ number_format((float) $lowItem->on_hand, 3, ',', '.') }} {{ $lowItem->unit }}, minimum {{ number_format((float) $lowItem->minimum_quantity, 3, ',', '.') }} {{ $lowItem->unit }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid gap-6 xl:grid-cols-3">
        <section class="xl:col-span-2 rounded-xl bg-white border border-slate-200 p-5">
            <h2 class="font-medium text-slate-800 mb-3">Saldo Persediaan</h2>
            <table class="w-full text-sm">
                <thead class="text-left text-xs uppercase text-slate-500">
                    <tr><th class="py-2">Kode</th><th>Barang</th><th class="text-right">Saldo</th><th class="text-right">Biaya rata-rata (Rp)</th><th class="text-right">Nilai (Rp)</th></tr>
                </thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr class="border-t border-slate-100 align-top">
                            <td class="py-2">{{ $item->code }}</td>
                            <td>
                                <a href="{{ route('inventory.show', $item) }}" class="text-[#14304F] underline">{{ $item->name }}</a>
                                @unless ($item->is_active)
                                    <span class="ms-1 text-xs text-slate-500">(nonaktif)</span>
                                @endunless
                                @if ($item->isLowStock())
                                    <span class="ms-1 text-xs text-amber-700">(stok menipis)</span>
                                @endif
                            </td>
                            <td class="text-right">{{ number_format((float) $item->on_hand, 3, ',', '.') }} {{ $item->unit }}</td>
                            <td class="text-right">{{ \App\Services\Accounting\Money::display($item->averageCost()) }}</td>
                            <td class="text-right">{{ \App\Services\Accounting\Money::display($item->stock_value) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-4 text-slate-500">Belum ada barang persediaan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        @can('inventory.manage')
            <section class="rounded-xl bg-white border border-slate-200 p-5">
                <h2 class="font-medium text-slate-800 mb-3">Tambah Barang</h2>
                <form method="POST" action="{{ route('inventory.items.store') }}" class="space-y-3 text-sm">
                    @csrf
                    <input name="code" required maxlength="20" placeholder="Kode, mis. SAB-001" class="w-full rounded-lg border-slate-300">
                    <input name="name" required maxlength="120" placeholder="Nama barang" class="w-full rounded-lg border-slate-300">
                    <input name="unit" required maxlength="20" placeholder="Satuan, mis. pcs, botol" class="w-full rounded-lg border-slate-300">
                    <button class="w-full rounded-lg bg-[#14304F] py-2 text-white">Simpan Barang</button>
                </form>
            </section>
        @endcan
    </div>

    @can('inventory.manage')
        <div class="grid gap-6 xl:grid-cols-2 mt-6">
            @foreach ($items as $item)
                <section class="rounded-xl bg-white border border-slate-200 p-5">
                    <h3 class="font-medium text-slate-800 mb-3">{{ $item->name }} <span class="text-xs text-slate-500">({{ $item->code }})</span></h3>

                    <form method="POST" action="{{ route('inventory.items.update', $item) }}" class="space-y-2 text-sm mb-4">
                        @csrf
                        @method('PUT')
                        <p class="text-xs font-medium text-slate-600">Data barang</p>
                        <div class="grid grid-cols-2 gap-2">
                            <input name="name" value="{{ $item->name }}" required maxlength="120" class="rounded-lg border-slate-300">
                            <input name="unit" value="{{ $item->unit }}" required maxlength="20" class="rounded-lg border-slate-300">
                        </div>
                        <input name="minimum_quantity" type="number" step="0.001" min="0" value="{{ $item->minimum_quantity !== null ? (float) $item->minimum_quantity : '' }}" placeholder="Stok minimum (kosongkan jika tidak perlu)" class="w-full rounded-lg border-slate-300">
                        <button class="rounded-lg border border-slate-300 px-3 py-1.5 hover:bg-slate-50">Simpan Data</button>
                    </form>

                    <form method="POST" action="{{ route('inventory.items.status', $item) }}" class="mb-4 text-sm">
                        @csrf
                        <input type="hidden" name="is_active" value="{{ $item->is_active ? 0 : 1 }}">
                        <button class="rounded-lg border border-slate-300 px-3 py-1.5 hover:bg-slate-50">{{ $item->is_active ? 'Nonaktifkan barang' : 'Aktifkan kembali' }}</button>
                    </form>

                    <form method="POST" action="{{ route('inventory.receive', $item) }}" class="space-y-2 text-sm mb-4">
                        @csrf
                        <p class="text-xs font-medium text-slate-600">Penerimaan</p>
                        <div class="grid grid-cols-2 gap-2">
                            <input name="quantity" type="number" step="0.001" min="0.001" required placeholder="Jumlah ({{ $item->unit }})" class="rounded-lg border-slate-300">
                            <input name="total_cost" type="number" step="0.01" min="0.01" required placeholder="Total biaya (Rp)" class="rounded-lg border-slate-300">
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <select name="payment_method" class="rounded-lg border-slate-300">
                                @foreach ($paymentMethods as $value => $label)
                                    <option value="{{ $value }}">Dibayar: {{ $label }}</option>
                                @endforeach
                                <option value="">Kredit (utang pemasok)</option>
                            </select>
                            <select name="supplier_id" class="rounded-lg border-slate-300">
                                <option value="">Pemasok (untuk kredit)</option>
                                @foreach ($suppliers as $supplier)
                                    <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <input name="note" maxlength="255" placeholder="Catatan (opsional)" class="w-full rounded-lg border-slate-300">
                        <button class="rounded-lg bg-[#14304F] px-3 py-1.5 text-white">Catat Penerimaan</button>
                    </form>

                    <form method="POST" action="{{ route('inventory.issue', $item) }}" class="space-y-2 text-sm">
                        @csrf
                        <p class="text-xs font-medium text-slate-600">Pemakaian</p>
                        <div class="grid grid-cols-2 gap-2">
                            <input name="quantity" type="number" step="0.001" min="0.001" required placeholder="Jumlah ({{ $item->unit }})" class="rounded-lg border-slate-300">
                            <select name="room_id" class="rounded-lg border-slate-300">
                                <option value="">Tanpa kamar</option>
                                @foreach ($rooms as $room)
                                    <option value="{{ $room->id }}">Kamar {{ $room->number }}</option>
                                @endforeach
                            </select>
                        </div>
                        <input name="note" maxlength="255" placeholder="Catatan (opsional)" class="w-full rounded-lg border-slate-300">
                        <button class="rounded-lg border border-[#14304F] px-3 py-1.5 text-[#14304F]">Catat Pemakaian</button>
                    </form>

                    <form method="POST" action="{{ route('inventory.count', $item) }}" class="space-y-2 text-sm mt-4">
                        @csrf
                        <p class="text-xs font-medium text-slate-600">Stock opname (hasil hitung fisik)</p>
                        <div class="grid grid-cols-2 gap-2">
                            <input name="counted_quantity" type="number" step="0.001" min="0" required placeholder="Hasil hitung ({{ $item->unit }})" class="rounded-lg border-slate-300">
                            <input name="unit_cost" type="number" step="0.01" min="0.01" placeholder="Biaya satuan (Rp), jika saldo kosong" class="rounded-lg border-slate-300">
                        </div>
                        <input name="note" maxlength="255" placeholder="Catatan (opsional)" class="w-full rounded-lg border-slate-300">
                        <button class="rounded-lg border border-slate-400 px-3 py-1.5 text-slate-700">Catat Hasil Hitung</button>
                    </form>
                </section>
            @endforeach
        </div>
    @endcan
@endsection
