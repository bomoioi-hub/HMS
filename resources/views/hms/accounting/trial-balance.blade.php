@extends('layouts.hms')

@section('title', 'Neraca Saldo')
@section('heading', 'Neraca Saldo')

@section('content')
    @include('hms.accounting._period', ['from' => $from, 'to' => $to])

    <section class="rounded-2xl bg-white border border-slate-200 p-5">
        <table class="w-full text-sm">
            <thead class="text-left text-xs uppercase text-slate-500">
                <tr><th class="py-2">Kode</th><th>Akun</th><th>Jenis</th><th class="text-right">Debit (Rp)</th><th class="text-right">Kredit (Rp)</th></tr>
            </thead>
            <tbody>
                @forelse ($report['rows'] as $row)
                    <tr class="border-t border-slate-100">
                        <td class="py-2">{{ $row['account']->code }}</td>
                        <td>
                            <a href="{{ route('accounting.ledger', ['account' => $row['account'], 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]) }}" class="text-[#14304F] underline">{{ $row['account']->name }}</a>
                        </td>
                        <td>{{ $row['account']->typeLabel() }}</td>
                        <td class="text-right">{{ (float) $row['debit'] > 0 ? \App\Services\Accounting\Money::display($row['debit']) : '' }}</td>
                        <td class="text-right">{{ (float) $row['credit'] > 0 ? \App\Services\Accounting\Money::display($row['credit']) : '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-4 text-slate-500">Belum ada transaksi pada periode ini.</td></tr>
                @endforelse
            </tbody>
            <tfoot class="border-t-2 border-slate-300 font-semibold">
                <tr>
                    <td colspan="3" class="py-2">Total</td>
                    <td class="text-right">{{ \App\Services\Accounting\Money::display($report['totalDebit']) }}</td>
                    <td class="text-right">{{ \App\Services\Accounting\Money::display($report['totalCredit']) }}</td>
                </tr>
            </tfoot>
        </table>

        @if ($report['balanced'])
            <p class="mt-4 text-sm text-emerald-700">Total debit sama dengan total kredit. Buku berimbang untuk periode ini.</p>
        @else
            <p class="mt-4 text-sm text-rose-700">Total debit tidak sama dengan total kredit. Periksa jurnal dan hubungi administrator sistem.</p>
        @endif
    </section>
@endsection
