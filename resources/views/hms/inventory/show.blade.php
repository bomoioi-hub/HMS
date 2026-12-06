@extends('layouts.hms')

@section('title', 'Riwayat Persediaan')
@section('heading', 'Riwayat · '.$item->name.' ('.$item->code.')')

@section('content')
    <section class="rounded-2xl bg-white border border-slate-200 p-5">
        <p class="text-sm text-slate-600 mb-3">
            Saldo saat ini {{ number_format((float) $item->on_hand, 3, ',', '.') }} {{ $item->unit }}, nilai Rp {{ \App\Services\Accounting\Money::display($item->stock_value) }}.
        </p>

        <table class="w-full text-sm">
            <thead class="text-left text-xs uppercase text-slate-500">
                <tr><th class="py-2">Waktu</th><th>Jenis</th><th>Kamar</th><th class="text-right">Jumlah</th><th class="text-right">Nilai (Rp)</th><th>Catatan</th><th>Oleh</th></tr>
            </thead>
            <tbody>
                @forelse ($movements as $movement)
                    <tr class="border-t border-slate-100">
                        <td class="py-2">{{ $movement->created_at->timezone('Asia/Jakarta')->format('d-m-Y H:i') }}</td>
                        <td>{{ $movement->typeLabel() }}</td>
                        <td>{{ $movement->room ? 'Kamar '.$movement->room->number : '—' }}</td>
                        <td class="text-right">{{ number_format((float) $movement->quantity, 3, ',', '.') }} {{ $item->unit }}</td>
                        <td class="text-right">{{ \App\Services\Accounting\Money::display($movement->amount) }}</td>
                        <td>{{ $movement->note }}</td>
                        <td>{{ $movement->creator?->name ?? 'Sistem' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-4 text-slate-500">Belum ada pergerakan.</td></tr>
                @endforelse
            </tbody>
        </table>

        <div class="mt-4">{{ $movements->links() }}</div>
    </section>
@endsection
