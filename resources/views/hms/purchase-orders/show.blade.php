@extends('layouts.hms')

@section('title', 'Pesanan '.$order->number)
@section('heading', 'Pesanan '.$order->number.' · '.$order->supplier->name)

@section('content')
    <section class="rounded-2xl bg-white border border-slate-200 p-5">
        <div class="flex items-center justify-between mb-3">
            <p class="text-sm text-slate-600">Status: <span class="font-semibold">{{ ucfirst($order->status) }}</span></p>
            @can('inventory.manage')
                @if ($order->status === \App\Models\PurchaseOrder::OPEN)
                    <form method="POST" action="{{ route('purchase-orders.cancel', $order) }}">
                        @csrf
                        <button class="rounded-lg border border-red-300 text-red-700 px-3 py-1 text-sm">Batalkan pesanan</button>
                    </form>
                @endif
            @endcan
        </div>

        <table class="w-full text-sm">
            <thead class="text-left text-xs uppercase text-slate-500">
                <tr><th class="py-2">Barang</th><th class="text-right">Dipesan</th><th class="text-right">Diterima</th><th>Penerimaan</th></tr>
            </thead>
            <tbody>
                @foreach ($order->lines as $line)
                    <tr class="border-t border-slate-100 align-top">
                        <td class="py-2">{{ $line->item->code }} · {{ $line->item->name }}</td>
                        <td class="text-right">{{ number_format((float) $line->ordered_quantity, 3, ',', '.') }} {{ $line->item->unit }}</td>
                        <td class="text-right">{{ number_format((float) $line->received_quantity, 3, ',', '.') }} {{ $line->item->unit }}</td>
                        <td>
                            @can('inventory.manage')
                                @if ($order->status === \App\Models\PurchaseOrder::OPEN && (float) $line->received_quantity < (float) $line->ordered_quantity)
                                    <form method="POST" action="{{ route('purchase-orders.receive', $line) }}" class="grid grid-cols-4 gap-2">
                                        @csrf
                                        <input name="quantity" type="number" step="0.001" min="0.001" required placeholder="Jumlah" class="rounded-lg border-slate-300">
                                        <input name="total_cost" type="number" step="0.01" min="0.01" required placeholder="Total biaya (Rp)" class="rounded-lg border-slate-300">
                                        <input name="note" maxlength="255" placeholder="Catatan" class="rounded-lg border-slate-300">
                                        <button class="rounded-lg bg-[#14304F] text-white px-2 py-1">Terima</button>
                                    </form>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
@endsection
