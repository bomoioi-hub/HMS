@extends('layouts.hms')

@section('title', 'Kalender Reservasi')
@section('heading', 'Kalender Reservasi')

@section('content')
    @php
        $statusStyles = [
            'confirmed' => 'bg-amber-100 text-amber-900 border-amber-300',
            'checked_in' => 'bg-emerald-100 text-emerald-900 border-emerald-300',
            'checked_out' => 'bg-slate-100 text-slate-600 border-slate-300',
        ];
        $statusLabels = [
            'confirmed' => 'Terkonfirmasi',
            'checked_in' => 'Sedang menginap',
            'checked_out' => 'Sudah check-out',
        ];
    @endphp

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <a href="{{ route('reservations.calendar', ['tanggal' => $previous]) }}" class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm">&larr; Sebelumnya</a>
            <a href="{{ route('reservations.calendar', ['tanggal' => $today]) }}" class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm">Hari ini</a>
            <a href="{{ route('reservations.calendar', ['tanggal' => $next]) }}" class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm">Berikutnya &rarr;</a>
        </div>
        <div class="flex flex-wrap gap-2 text-xs">
            @foreach ($statusLabels as $key => $label)
                <span class="rounded border px-2 py-1 {{ $statusStyles[$key] }}">{{ $label }}</span>
            @endforeach
        </div>
    </div>

    <div class="mt-4 overflow-x-auto rounded-2xl border border-slate-200 bg-white">
        <table class="min-w-full text-xs">
            <thead class="bg-slate-50 text-slate-600">
                <tr>
                    <th class="sticky left-0 bg-slate-50 px-3 py-2 text-left font-semibold">Kamar</th>
                    @foreach ($board['dates'] as $date)
                        <th class="px-2 py-2 text-center font-medium whitespace-nowrap">
                            {{ \Illuminate\Support\Carbon::parse($date)->translatedFormat('D d/m') }}
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($board['rooms'] as $room)
                    <tr class="border-t border-slate-100">
                        <td class="sticky left-0 bg-white px-3 py-2 whitespace-nowrap">
                            <span class="font-semibold text-slate-800">{{ $room['number'] }}</span>
                            <span class="text-slate-500">{{ $room['type'] }}</span>
                        </td>
                        @foreach ($board['dates'] as $date)
                            @php $night = $room['nights'][$date] ?? null; @endphp
                            <td class="px-1 py-1 text-center">
                                @if ($night)
                                    <span class="block whitespace-nowrap rounded border px-1 py-1 {{ $statusStyles[$night['status']] ?? '' }}" title="{{ $statusLabels[$night['status']] ?? $night['status'] }}">{{ $night['code'] }}</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($board['dates']) + 1 }}" class="px-3 py-6 text-center text-slate-500">Belum ada kamar.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
