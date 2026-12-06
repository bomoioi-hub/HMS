@extends('layouts.hms')

@section('title', 'Pesanan Pembelian')
@section('heading', 'Pesanan Pembelian')

@section('content')
    <div class="grid gap-6 xl:grid-cols-3">
        <section class="xl:col-span-2 rounded-2xl bg-white border border-slate-200 p-5">
            <h2 class="font-semibold text-[#14304F] mb-3">Daftar Pesanan</h2>
            <table class="w-full text-sm">
                <thead class="text-left text-xs uppercase text-slate-500">
                    <tr><th class="py-2">Nomor</th><th>Pemasok</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($orders as $order)
                        <tr class="border-t border-slate-100">
                            <td class="py-2">{{ $order->number }}</td>
                            <td>{{ $order->supplier->name }}</td>
                            <td>{{ $order->statusLabel() }}</td>
                            <td class="text-right"><a href="{{ route('purchase-orders.show', $order) }}" class="text-[#14304F] underline">Buka</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-4 text-slate-500">Belum ada pesanan pembelian.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="mt-4">{{ $orders->links() }}</div>
        </section>

        @can('inventory.manage')
            <section class="rounded-2xl bg-white border border-slate-200 p-5">
                <h2 class="font-semibold text-[#14304F] mb-3">Buat Pesanan</h2>
                <form method="POST" action="{{ route('purchase-orders.store') }}" class="space-y-3 text-sm">
                    @csrf
                    <select name="supplier_id" required class="w-full rounded-lg border-slate-300">
                        <option value="">Pilih pemasok</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                    @foreach (range(0, 4) as $index)
                        <div class="grid grid-cols-3 gap-2">
                            <select name="lines[{{ $index }}][item_id]" class="col-span-2 rounded-lg border-slate-300">
                                <option value="">Barang (kosongkan jika tidak dipakai)</option>
                                @foreach ($items as $item)
                                    <option value="{{ $item->id }}">{{ $item->code }} · {{ $item->name }} ({{ $item->unit }})</option>
                                @endforeach
                            </select>
                            <input name="lines[{{ $index }}][quantity]" type="number" step="0.001" min="0.001" placeholder="Jumlah" class="rounded-lg border-slate-300">
                            <input name="lines[{{ $index }}][unit_cost]" type="number" step="0.01" min="0" placeholder="Estimasi harga per barang (Rp)" class="col-span-3 rounded-lg border-slate-300">
                        </div>
                    @endforeach
                    <input name="note" maxlength="255" placeholder="Catatan (opsional)" class="w-full rounded-lg border-slate-300">
                    <button class="w-full rounded-lg bg-[#14304F] text-white py-2">Buat pesanan</button>
                </form>
            </section>
        @endcan
    </div>
@endsection
