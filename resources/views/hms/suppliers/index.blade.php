@extends('layouts.hms')

@section('title', 'Pemasok dan Utang')
@section('heading', 'Pemasok dan Utang Usaha')

@section('content')
    <div class="grid gap-6 xl:grid-cols-3">
        <section class="xl:col-span-2 rounded-2xl bg-white border border-slate-200 p-5">
            <h2 class="font-semibold text-[#14304F] mb-3">Daftar Pemasok</h2>
            <table class="w-full text-sm">
                <thead class="text-left text-xs uppercase text-slate-500">
                    <tr><th class="py-2">Kode</th><th>Pemasok</th><th class="text-right">Utang (Rp)</th></tr>
                </thead>
                <tbody>
                    @forelse ($suppliers as $row)
                        <tr class="border-t border-slate-100 align-top">
                            <td class="py-2">{{ $row['supplier']->code }}</td>
                            <td>{{ $row['supplier']->name }}</td>
                            <td class="text-right">{{ \App\Services\Accounting\Money::display($row['outstanding']) }}</td>
                        </tr>
                        @can('inventory.manage')
                            @if ((float) $row['outstanding'] > 0)
                                <tr>
                                    <td colspan="3" class="pb-3">
                                        <form method="POST" action="{{ route('suppliers.pay', $row['supplier']) }}" class="flex flex-wrap items-center gap-2 text-sm">
                                            @csrf
                                            <input name="amount" type="number" step="0.01" min="0.01" max="{{ $row['outstanding'] }}" required placeholder="Jumlah bayar (Rp)" class="rounded-lg border-slate-300">
                                            <select name="payment_method" required class="rounded-lg border-slate-300">
                                                @foreach ($paymentMethods as $value => $label)
                                                    <option value="{{ $value }}">{{ $label }}</option>
                                                @endforeach
                                            </select>
                                            <input name="note" maxlength="255" placeholder="Catatan" class="rounded-lg border-slate-300">
                                            <button class="rounded-lg border border-[#14304F] px-3 py-1.5 text-[#14304F]">Bayar</button>
                                        </form>
                                    </td>
                                </tr>
                            @endif
                        @endcan
                    @empty
                        <tr><td colspan="3" class="py-4 text-slate-500">Belum ada pemasok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        @can('inventory.manage')
            <section class="rounded-2xl bg-white border border-slate-200 p-5">
                <h2 class="font-semibold text-[#14304F] mb-3">Tambah Pemasok</h2>
                <form method="POST" action="{{ route('suppliers.store') }}" class="space-y-3 text-sm">
                    @csrf
                    <input name="code" required maxlength="20" placeholder="Kode, mis. PMS-001" class="w-full rounded-lg border-slate-300">
                    <input name="name" required maxlength="120" placeholder="Nama pemasok" class="w-full rounded-lg border-slate-300">
                    <button class="w-full rounded-lg bg-[#14304F] py-2 text-white">Simpan Pemasok</button>
                </form>
            </section>
        @endcan
    </div>
@endsection
