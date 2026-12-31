@extends('layouts.hms')

@section('title', 'City Ledger')
@section('heading', 'City Ledger')

@section('content')
    @php($rp = fn (int $cents) => number_format($cents / 100, 0, ',', '.'))

    <section class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Perusahaan</th>
                    <th class="px-4 py-3 text-right">Batas kredit</th>
                    @foreach ($agingLabels as $label)
                        <th class="px-4 py-3 text-right">{{ $label }}</th>
                    @endforeach
                    <th class="px-4 py-3 text-right">Total piutang</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($companies as $company)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3">
                            <a href="{{ route('city-ledger.show', $company) }}" class="font-medium text-[#14304F] underline">{{ $company->name }}</a>
                            <span class="block text-xs text-slate-500">{{ $company->code }} · {{ $company->typeLabel() }}{{ $company->is_active ? '' : ' · nonaktif' }}</span>
                        </td>
                        <td class="px-4 py-3 text-right">{{ $rp((int) round((float) $company->credit_limit * 100)) }}</td>
                        @foreach (array_keys($agingLabels) as $bucket)
                            <td class="px-4 py-3 text-right {{ $bucket !== 'current' && ($aging[$company->id][$bucket] ?? 0) > 0 ? 'text-rose-700' : '' }}">{{ $rp($aging[$company->id][$bucket] ?? 0) }}</td>
                        @endforeach
                        <td class="px-4 py-3 text-right font-medium">{{ $rp($aging[$company->id]['total'] ?? 0) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-6 text-center text-slate-500">Belum ada perusahaan atau agen perjalanan.</td></tr>
                @endforelse
            </tbody>
            @if ($companies->isNotEmpty())
                <tfoot class="border-t border-slate-200 bg-slate-50 font-medium">
                    <tr>
                        <td class="px-4 py-3" colspan="2">Jumlah (Rp)</td>
                        @foreach ($totals as $total)
                            <td class="px-4 py-3 text-right">{{ $rp($total) }}</td>
                        @endforeach
                    </tr>
                </tfoot>
            @endif
        </table>
    </section>
    <p class="text-xs text-slate-500">Umur piutang dihitung dari tanggal jatuh tempo setiap tagihan.</p>

    @can('cityledger.manage')
        <section class="rounded-xl border border-slate-200 bg-white p-5">
            <h2 class="mb-3 text-sm font-semibold text-slate-700">Tambah Perusahaan atau Agen</h2>
            <form method="POST" action="{{ route('city-ledger.store') }}" class="grid grid-cols-1 gap-3 text-sm text-slate-700 md:grid-cols-3">
                @csrf
                @include('hms.city-ledger._company-fields', ['company' => null])
                <div class="md:col-span-3 flex justify-end">
                    <button class="rounded-lg bg-[#14304F] px-4 py-2 text-white hover:bg-[#1d4170]">Simpan</button>
                </div>
            </form>
        </section>
    @endcan
@endsection
