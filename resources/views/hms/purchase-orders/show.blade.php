@extends('layouts.hms')

@section('title', 'Pesanan '.$order->number)
@section('heading', 'Pesanan '.$order->number.' · '.$order->supplier->name)

@section('content')
    <section class="rounded-2xl bg-white border border-slate-200 p-5">
        <div class="flex flex-wrap items-start justify-between gap-3 mb-3">
            <div class="text-sm text-slate-600">
                <p>Status: <span class="font-semibold">{{ $order->statusLabel() }}</span></p>
                <p>Estimasi nilai: Rp {{ \App\Services\Accounting\Money::display($order->estimated_total) }}</p>
                @if ($order->first_approved_at)
                    <p>Persetujuan tingkat pertama {{ $order->first_approved_at->timezone('Asia/Jakarta')->format('d-m-Y H:i') }} oleh {{ $order->firstApprover?->name ?? 'Sistem' }}</p>
                @endif
                @if ($order->approved_at)
                    <p>Diputuskan {{ $order->approved_at->timezone('Asia/Jakarta')->format('d-m-Y H:i') }} oleh {{ $order->approver?->name ?? 'Sistem' }}</p>
                @endif
                @if ($order->decision_note)
                    <p>Catatan keputusan: {{ $order->decision_note }}</p>
                @endif
            </div>
            <div class="flex flex-wrap gap-2">
                @php
                    $requiredPermission = match ($order->status) {
                        \App\Models\PurchaseOrder::PENDING_APPROVAL => 'purchasing.approve',
                        \App\Models\PurchaseOrder::PENDING_SECOND_APPROVAL => 'purchasing.approve_high',
                        default => null,
                    };
                @endphp
                @if ($requiredPermission && auth()->user()->can($requiredPermission))
                    <form method="POST" action="{{ route('purchase-orders.approve', $order) }}">
                        @csrf
                        <button class="rounded-lg bg-emerald-700 text-white px-3 py-1 text-sm">Setujui</button>
                    </form>
                    <form method="POST" action="{{ route('purchase-orders.reject', $order) }}" class="flex gap-2">
                        @csrf
                        <input name="decision_note" maxlength="255" required placeholder="Alasan penolakan" class="rounded-lg border-slate-300 text-sm">
                        <button class="rounded-lg border border-red-300 text-red-700 px-3 py-1 text-sm">Tolak</button>
                    </form>
                @endif
                @can('inventory.manage')
                    @if (in_array($order->status, [\App\Models\PurchaseOrder::PENDING_APPROVAL, \App\Models\PurchaseOrder::PENDING_SECOND_APPROVAL, \App\Models\PurchaseOrder::OPEN], true))
                        <form method="POST" action="{{ route('purchase-orders.cancel', $order) }}">
                            @csrf
                            <button class="rounded-lg border border-red-300 text-red-700 px-3 py-1 text-sm">Batalkan pesanan</button>
                        </form>
                    @endif
                @endcan
            </div>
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
