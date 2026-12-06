@extends('layouts.hms')

@section('title', 'Laba Rugi')
@section('heading', 'Laporan Laba Rugi')

@section('content')
    @include('hms.accounting._period', ['from' => $from, 'to' => $to])

    <section class="rounded-2xl bg-white border border-slate-200 p-5 max-w-3xl">
        <h2 class="font-semibold text-[#14304F] mb-2">Pendapatan</h2>
        <table class="w-full text-sm">
            <tbody>
                @forelse ($report['revenue'] as $row)
                    <tr class="border-t border-slate-100">
                        <td class="py-2">{{ $row['account']->code }} · {{ $row['account']->name }}</td>
                        <td class="text-right">{{ \App\Services\Accounting\Money::display($row['amount']) }}</td>
                    </tr>
                @empty
                    <tr><td class="py-2 text-slate-500">Belum ada pendapatan tercatat pada periode ini.</td></tr>
                @endforelse
            </tbody>
            <tfoot class="border-t border-slate-300 font-semibold">
                <tr><td class="py-2">Total pendapatan</td><td class="text-right">{{ \App\Services\Accounting\Money::display($report['totalRevenue']) }}</td></tr>
            </tfoot>
        </table>

        <h2 class="font-semibold text-[#14304F] mt-6 mb-2">Beban</h2>
        <table class="w-full text-sm">
            <tbody>
                @forelse ($report['expense'] as $row)
                    <tr class="border-t border-slate-100">
                        <td class="py-2">{{ $row['account']->code }} · {{ $row['account']->name }}</td>
                        <td class="text-right">{{ \App\Services\Accounting\Money::display($row['amount']) }}</td>
                    </tr>
                @empty
                    <tr><td class="py-2 text-slate-500">Beban belum dicatat. Pencatatan beban menunggu modul pembelian (Fase 6).</td></tr>
                @endforelse
            </tbody>
            <tfoot class="border-t border-slate-300 font-semibold">
                <tr><td class="py-2">Total beban</td><td class="text-right">{{ \App\Services\Accounting\Money::display($report['totalExpense']) }}</td></tr>
            </tfoot>
        </table>

        <p class="mt-6 text-base font-semibold text-[#14304F]">
            Laba (rugi) bersih: Rp {{ \App\Services\Accounting\Money::display($report['netProfit']) }}
        </p>
    </section>
@endsection
