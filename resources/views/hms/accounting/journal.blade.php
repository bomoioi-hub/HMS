@extends('layouts.hms')

@section('title', 'Jurnal Umum')
@section('heading', 'Jurnal Umum')

@section('content')
    @include('hms.accounting._period', ['from' => $from, 'to' => $to])

    @forelse ($entries as $entry)
        <section class="rounded-2xl bg-white border border-slate-200 p-4 mb-4">
            <header class="flex flex-wrap justify-between gap-2 text-sm">
                <p>
                    <span class="font-semibold text-[#14304F]">Jurnal #{{ $entry->id }}</span>
                    · {{ $entry->entry_date->format('d-m-Y') }} · {{ $entry->description }}
                </p>
                <p class="text-xs text-slate-500">
                    @if ($entry->reversal_of_id)
                        Pembalikan atas jurnal #{{ $entry->reversal_of_id }} ·
                    @endif
                    {{ $entry->creator?->name ?? 'Sistem' }}
                </p>
            </header>

            <table class="w-full text-sm mt-3">
                <thead class="text-left text-xs uppercase text-slate-500">
                    <tr><th class="py-1">Akun</th><th class="text-right">Debit (Rp)</th><th class="text-right">Kredit (Rp)</th></tr>
                </thead>
                <tbody>
                    @foreach ($entry->lines as $line)
                        <tr class="border-t border-slate-100">
                            <td class="py-1">{{ $line->account->code }} · {{ $line->account->name }}</td>
                            <td class="text-right">{{ (float) $line->debit > 0 ? \App\Services\Accounting\Money::display($line->debit) : '' }}</td>
                            <td class="text-right">{{ (float) $line->credit > 0 ? \App\Services\Accounting\Money::display($line->credit) : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @empty
        <p class="text-sm text-slate-500">Belum ada jurnal pada periode ini.</p>
    @endforelse

    <div class="mt-4">{{ $entries->links() }}</div>
@endsection
