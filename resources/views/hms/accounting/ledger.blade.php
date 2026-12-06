@extends('layouts.hms')

@section('title', 'Buku Besar')
@section('heading', 'Buku Besar · '.$report['account']->code.' '.$report['account']->name)

@section('content')
    @include('hms.accounting._period', ['from' => $from, 'to' => $to])

    <section class="rounded-2xl bg-white border border-slate-200 p-5">
        <p class="text-sm text-slate-600 mb-3">
            Saldo normal akun ini bersisi {{ $report['account']->normalSide() === 'debit' ? 'debit' : 'kredit' }}.
            Saldo awal periode: Rp {{ \App\Services\Accounting\Money::display($report['opening']) }}.
        </p>

        <table class="w-full text-sm">
            <thead class="text-left text-xs uppercase text-slate-500">
                <tr><th class="py-2">Tanggal</th><th>Keterangan</th><th class="text-right">Debit (Rp)</th><th class="text-right">Kredit (Rp)</th><th class="text-right">Saldo (Rp)</th></tr>
            </thead>
            <tbody>
                @forelse ($report['rows'] as $row)
                    <tr class="border-t border-slate-100">
                        <td class="py-2">{{ \Illuminate\Support\Carbon::parse($row['date'])->format('d-m-Y') }}</td>
                        <td>{{ $row['description'] }}</td>
                        <td class="text-right">{{ (float) $row['debit'] > 0 ? \App\Services\Accounting\Money::display($row['debit']) : '' }}</td>
                        <td class="text-right">{{ (float) $row['credit'] > 0 ? \App\Services\Accounting\Money::display($row['credit']) : '' }}</td>
                        <td class="text-right">{{ \App\Services\Accounting\Money::display($row['balance']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-4 text-slate-500">Tidak ada mutasi pada periode ini.</td></tr>
                @endforelse
            </tbody>
            <tfoot class="border-t-2 border-slate-300 font-semibold">
                <tr>
                    <td colspan="4" class="py-2">Saldo akhir periode</td>
                    <td class="text-right">{{ \App\Services\Accounting\Money::display($report['closing']) }}</td>
                </tr>
            </tfoot>
        </table>
    </section>
@endsection
