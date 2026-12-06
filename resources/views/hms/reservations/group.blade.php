@extends('layouts.hms')

@section('title', 'Grup '.$groupCode)
@section('heading', 'Grup '.$groupCode)

@section('content')
    <div class="grid gap-4 md:grid-cols-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-4">
            <p class="text-xs uppercase tracking-wide text-slate-500">Reservasi aktif</p>
            <p class="mt-1 text-2xl font-semibold text-[#14304F]">{{ $summary['totals']['reservations'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4">
            <p class="text-xs uppercase tracking-wide text-slate-500">Kamar berbeda</p>
            <p class="mt-1 text-2xl font-semibold text-[#14304F]">{{ $summary['totals']['rooms'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4">
            <p class="text-xs uppercase tracking-wide text-slate-500">Total malam kamar</p>
            <p class="mt-1 text-2xl font-semibold text-[#14304F]">{{ $summary['totals']['room_nights'] }}</p>
        </div>
    </div>

    <div class="mt-4 overflow-x-auto rounded-2xl border border-slate-200 bg-white">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Kode</th>
                    <th class="px-4 py-3">Tamu</th>
                    <th class="px-4 py-3">Kamar</th>
                    <th class="px-4 py-3">Check-in</th>
                    <th class="px-4 py-3">Check-out</th>
                    <th class="px-4 py-3">Malam</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($summary['reservations'] as $r)
                    <tr class="align-top">
                        <td class="px-4 py-3 font-mono text-xs text-[#14304F]">{{ $r->code }}</td>
                        <td class="px-4 py-3">{{ $r->guest->full_name }}</td>
                        <td class="px-4 py-3">{{ $r->room?->number ?? '—' }}<br><span class="text-xs text-slate-500">{{ $r->roomType->name }}</span></td>
                        <td class="px-4 py-3">{{ $r->check_in_date->format('d-m-Y') }}</td>
                        <td class="px-4 py-3">{{ $r->check_out_date->format('d-m-Y') }}</td>
                        <td class="px-4 py-3">{{ $r->nights() }}</td>
                        <td class="px-4 py-3">{{ $statusLabels[$r->status] ?? $r->status }}</td>
                        <td class="px-4 py-3">
                            <a href="{{ route('folio.show', $r) }}" class="text-xs text-[#14304F] underline">Folio</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-6 text-center text-slate-500">Belum ada reservasi dalam grup ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <p class="mt-3 text-xs text-slate-500">
        <a href="{{ route('reservations.index') }}" class="underline">Kembali ke daftar reservasi</a>
    </p>
@endsection
