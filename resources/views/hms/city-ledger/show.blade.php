@extends('layouts.hms')

@section('title', $company->name)
@section('heading', 'City Ledger · '.$company->name)

@section('content')
    @php
        $rp = fn (int $cents) => 'Rp '.number_format($cents / 100, 0, ',', '.');
        $limit = \App\Services\Accounting\Money::toCents($company->credit_limit);
        $total = $aging['total'] ?? 0;
    @endphp

    <a href="{{ route('city-ledger.index') }}" class="text-sm text-[#14304F] underline">Kembali ke daftar</a>

    <section class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <p class="text-xs uppercase tracking-wide text-slate-500">Total piutang</p>
            <p class="mt-2 text-2xl font-semibold text-slate-800">{{ $rp($total) }}</p>
            <p class="text-xs text-slate-500">Jangka waktu {{ $company->payment_terms_days }} hari</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <p class="text-xs uppercase tracking-wide text-slate-500">Sisa kredit</p>
            <p class="mt-2 text-2xl font-semibold text-slate-800">{{ $rp(max(0, $limit - $total)) }}</p>
            <p class="text-xs text-slate-500">Dari batas {{ $rp($limit) }}</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <p class="text-xs uppercase tracking-wide text-slate-500">Umur piutang</p>
            <dl class="mt-2 space-y-1 text-sm">
                @foreach ($agingLabels as $bucket => $label)
                    <div class="flex justify-between"><dt class="text-slate-500">{{ $label }}</dt><dd>{{ $rp($aging[$bucket] ?? 0) }}</dd></div>
                @endforeach
            </dl>
        </div>
    </section>

    <section class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Tagihan</th>
                    <th class="px-4 py-3">Tamu</th>
                    <th class="px-4 py-3">Jatuh tempo</th>
                    <th class="px-4 py-3 text-right">Nominal</th>
                    <th class="px-4 py-3 text-right">Sisa</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($invoices as $invoice)
                    @php($outstanding = $invoice->outstandingCents())
                    <tr class="align-top">
                        <td class="px-4 py-3 font-mono text-xs">{{ $invoice->number }}<span class="block font-sans text-slate-500">{{ $invoice->invoice_date->format('d-m-Y') }}</span></td>
                        <td class="px-4 py-3">{{ $invoice->reservation->guest->full_name }}<span class="block text-xs text-slate-500">{{ $invoice->reservation->code }}</span></td>
                        <td class="px-4 py-3">{{ $invoice->due_date->format('d-m-Y') }}</td>
                        <td class="px-4 py-3 text-right">{{ $rp(\App\Services\Accounting\Money::toCents($invoice->amount)) }}</td>
                        <td class="px-4 py-3 text-right">{{ $rp($outstanding) }}</td>
                        <td class="px-4 py-3">
                            @foreach ($invoice->payments as $payment)
                                <p class="text-xs text-slate-500">{{ $payment->created_at->timezone('Asia/Jakarta')->format('d-m-Y') }} · {{ strtoupper($payment->payment_method) }} · {{ $rp(\App\Services\Accounting\Money::toCents($payment->amount)) }} {{ $payment->reference }}</p>
                            @endforeach
                            @if ($invoice->voided_at)
                                <span class="text-xs text-amber-700">Dibatalkan</span>
                            @elseif ($outstanding === 0)
                                <span class="text-xs text-emerald-700">Lunas</span>
                            @else
                                @can('cityledger.receive')
                                    <form method="POST" action="{{ route('city-ledger.pay', $invoice) }}" class="flex flex-wrap gap-2">
                                        @csrf
                                        <input type="number" name="amount" min="0.01" step="0.01" max="{{ $outstanding / 100 }}" value="{{ $outstanding / 100 }}" required aria-label="Nominal" class="w-32 rounded-lg border-slate-300 text-xs">
                                        <select name="payment_method" aria-label="Metode" class="rounded-lg border-slate-300 text-xs">
                                            <option value="transfer">Transfer</option>
                                            <option value="cash">Tunai</option>
                                            <option value="card">Kartu</option>
                                            <option value="qris">QRIS</option>
                                        </select>
                                        <input name="reference" maxlength="100" placeholder="No. referensi" class="w-28 rounded-lg border-slate-300 text-xs">
                                        <button class="rounded-lg border border-[#14304F] px-3 py-1 text-xs text-[#14304F]">Terima</button>
                                    </form>
                                @endcan
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-slate-500">Belum ada tagihan. Tagihan dibuat dari folio tamu melalui Alihkan ke City Ledger.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
    {{ $invoices->links() }}

    @can('cityledger.manage')
        <section class="rounded-xl border border-slate-200 bg-white p-5">
            <h2 class="mb-3 text-sm font-semibold text-slate-700">Data Perusahaan</h2>
            <form method="POST" action="{{ route('city-ledger.update', $company) }}" class="grid grid-cols-1 gap-3 text-sm text-slate-700 md:grid-cols-3">
                @csrf
                @method('PUT')
                @include('hms.city-ledger._company-fields')
                <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" @checked($company->is_active) class="rounded border-slate-300"> Aktif, dapat menerima tagihan baru</label>
                <div class="md:col-span-2 flex justify-end">
                    <button class="rounded-lg bg-[#14304F] px-4 py-2 text-white hover:bg-[#1d4170]">Simpan Perubahan</button>
                </div>
            </form>
        </section>
    @endcan
@endsection
