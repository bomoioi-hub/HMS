@extends('layouts.hms')

@section('title', $guest->full_name)
@section('heading', 'Profil Tamu')

@section('content')
    <section class="flex flex-wrap items-start justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5">
        <div class="text-sm text-slate-600">
            <p class="text-lg font-medium text-slate-800">{{ $guest->full_name }}
                @if ($guest->is_vip) <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-800">VIP</span> @endif
            </p>
            <p>{{ collect([$guest->phone, $guest->email, $guest->nationality, $guest->corporate_name])->filter()->implode(' · ') ?: 'Kontak belum diisi' }}</p>
            @if ($guest->notes) <p class="mt-2 whitespace-pre-line text-slate-700">{{ $guest->notes }}</p> @endif
        </div>
        @can('guests.manage')
            <a href="{{ route('guests.edit', $guest) }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700 hover:bg-slate-50">Ubah Data</a>
        @endcan
    </section>

    <section class="grid grid-cols-2 gap-4 md:grid-cols-4">
        @foreach ([
            ['Menginap', $summary['stays'].' kali', $summary['nights'].' malam'],
            ['Kunjungan terakhir', $summary['last_check_in']?->format('d-m-Y') ?? '—', 'Tanggal check-in'],
            ['Batal / tidak datang', $summary['cancelled'].' / '.$summary['no_shows'], 'Reservasi'],
        ] as [$label, $value, $note])
            <div class="rounded-xl border border-slate-200 bg-white p-5">
                <p class="text-xs uppercase tracking-wide text-slate-500">{{ $label }}</p>
                <p class="mt-2 text-xl font-semibold text-slate-800">{{ $value }}</p>
                <p class="text-xs text-slate-500">{{ $note }}</p>
            </div>
        @endforeach
        @can('folio.view')
            <div class="rounded-xl border border-slate-200 bg-white p-5">
                <p class="text-xs uppercase tracking-wide text-slate-500">Total belanja</p>
                <p class="mt-2 text-xl font-semibold text-slate-800">Rp {{ number_format($summary['spending_cents'] / 100, 0, ',', '.') }}</p>
                <p class="text-xs text-slate-500">Semua biaya folio, termasuk service dan PBJT</p>
            </div>
        @endcan
    </section>

    <section class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr><th class="px-4 py-3">Reservasi</th><th class="px-4 py-3">Kamar</th><th class="px-4 py-3">Menginap</th><th class="px-4 py-3 text-right">Tarif/malam</th><th class="px-4 py-3">Status</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($reservations as $r)
                    <tr>
                        <td class="px-4 py-3 font-mono text-xs">
                            @can('folio.view') <a href="{{ route('folio.show', $r) }}" class="text-[#14304F] underline">{{ $r->code }}</a> @else {{ $r->code }} @endcan
                        </td>
                        <td class="px-4 py-3">{{ $r->room?->number ?? '—' }} · {{ $r->roomType->name }}</td>
                        <td class="px-4 py-3">{{ $r->check_in_date->format('d-m-Y') }} s.d. {{ ($r->actual_check_out_date ?? $r->check_out_date)->format('d-m-Y') }}</td>
                        <td class="px-4 py-3 text-right">Rp {{ number_format((float) $r->rate_per_night, 0, ',', '.') }}</td>
                        <td class="px-4 py-3">{{ $r->statusLabel() }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-slate-500">Belum ada riwayat reservasi.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
    {{ $reservations->links() }}
@endsection
