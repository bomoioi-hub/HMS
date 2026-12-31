@extends('layouts.hms')

@section('title', 'Reservasi')
@section('heading', 'Reservasi')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <form method="GET" class="flex gap-2">
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                <option value="">Semua status</option>
                @foreach ($statusLabels as $key => $label)
                    <option value="{{ $key }}" @selected($currentStatus === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="rounded-lg bg-slate-700 px-3 py-2 text-sm text-white hover:bg-slate-800">Filter</button>
        </form>
        @can('reservations.manage')
            <a href="{{ route('reservations.create') }}" class="rounded-lg bg-[#14304F] px-4 py-2 text-sm text-white hover:bg-[#1d4170]">Reservasi Baru</a>
        @endcan
    </div>

    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Kode</th>
                    <th class="px-4 py-3">Tamu</th>
                    <th class="px-4 py-3">Kamar</th>
                    <th class="px-4 py-3">Check-in</th>
                    <th class="px-4 py-3">Check-out</th>
                    <th class="px-4 py-3">Malam</th>
                    <th class="px-4 py-3">Tarif/malam</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($reservations as $r)
                    <tr class="hover:bg-slate-50 align-top">
                        <td class="px-4 py-3 font-mono text-xs text-[#14304F]">{{ $r->code }}</td>
                        <td class="px-4 py-3">{{ $r->guest->full_name }}
                            @if ($r->group_code)
                                <br><a href="{{ route('reservations.group', $r->group_code) }}" class="text-xs text-[#14304F] underline">Grup {{ $r->group_code }}</a>
                            @endif
                        </td>
                        <td class="px-4 py-3">{{ $r->room?->number ?? '—' }}<br><span class="text-xs text-slate-500">{{ $r->roomType->name }}</span></td>
                        <td class="px-4 py-3">{{ $r->check_in_date->format('d-m-Y') }}</td>
                        <td class="px-4 py-3">{{ $r->check_out_date->format('d-m-Y') }}</td>
                        <td class="px-4 py-3">{{ $r->nights() }}</td>
                        <td class="px-4 py-3">Rp {{ number_format((float) $r->rate_per_night, 0, ',', '.') }}</td>
                        <td class="px-4 py-3">{{ $statusLabels[$r->status] }}</td>
                        <td class="px-4 py-3 space-y-2">
                            <a href="{{ route('folio.show', $r) }}" class="block text-xs text-[#14304F] underline">Folio</a>
                            @can('reservations.manage')
                                @if (in_array($r->status, \App\Models\Reservation::BLOCKING_STATUSES, true))
                                    <a href="{{ route('reservations.change', $r) }}" class="block text-xs text-[#14304F] underline">Ubah tanggal atau kamar</a>
                                @endif
                            @endcan
                            @can('frontoffice.checkin')
                                @if ($r->status === 'confirmed')
                                    <form method="POST" action="{{ route('reservations.checkin', $r) }}">
                                        @csrf
                                        <button class="rounded-lg bg-[#14304F] px-2 py-1 text-xs text-white hover:bg-[#1d4170]">Check-in</button>
                                    </form>
                                @endif
                            @endcan
                            @can('reservations.cancel')
                                @if (in_array($r->status, \App\Models\Reservation::BLOCKING_STATUSES, true) && $r->status !== 'checked_in')
                                    <form method="POST" action="{{ route('reservations.cancel', $r) }}" class="flex gap-2">
                                        @csrf
                                        <input name="reason" required placeholder="Alasan" class="w-36 rounded-lg border-slate-300 text-xs">
                                        <button class="rounded-lg border border-rose-300 px-2 py-1 text-xs text-rose-700 hover:bg-rose-50">Batalkan</button>
                                    </form>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="px-4 py-6 text-center text-slate-500">Belum ada reservasi.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $reservations->links() }}
@endsection
