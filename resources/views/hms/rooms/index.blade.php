@extends('layouts.hms')

@section('title', 'Peta Kamar')
@section('heading', 'Peta Kamar')

@section('content')
    @php
        $colorMap = [
            'emerald' => 'bg-emerald-100 border-emerald-300 text-emerald-900',
            'navy' => 'bg-[#14304F] border-[#14304F] text-white',
            'sky' => 'bg-sky-100 border-sky-300 text-sky-900',
            'amber' => 'bg-amber-100 border-amber-300 text-amber-900',
            'violet' => 'bg-violet-100 border-violet-300 text-violet-900',
            'teal' => 'bg-teal-100 border-teal-300 text-teal-900',
            'rose' => 'bg-rose-100 border-rose-300 text-rose-900',
            'slate' => 'bg-slate-200 border-slate-400 text-slate-800',
        ];
    @endphp

    <section class="rounded-2xl bg-white border border-slate-200 p-5">
        <div class="flex flex-wrap gap-3 text-xs text-slate-600 mb-4">
            @foreach ($statusLabels as $key => $label)
                <span class="inline-flex items-center gap-2">
                    <span class="h-3 w-3 rounded-sm border {{ $colorMap[$statusColors[$key]] ?? '' }}"></span>{{ $label }}
                </span>
            @endforeach
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-6 gap-3">
            @foreach ($rooms as $room)
                <a href="#room-{{ $room->id }}"
                   class="block rounded-xl border p-3 text-left transition hover:shadow-md {{ $colorMap[$statusColors[$room->status]] ?? '' }}">
                    <p class="text-lg font-semibold">{{ $room->number }}</p>
                    <p class="text-xs opacity-80">{{ $room->roomType->name }} · Lantai {{ $room->floor }}</p>
                    <p class="mt-1 text-xs font-medium">{{ $statusLabels[$room->status] }}</p>
                </a>
            @endforeach
        </div>
    </section>

    <section class="space-y-3">
        <h2 class="text-sm font-semibold text-slate-700">Ubah Status Kamar</h2>
        @can('rooms.update_status')
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                @foreach ($rooms as $room)
                    @php
                        // Kamar siap jual hanya boleh disetujui oleh supervisor (rooms.approve_ready).
                        $allowed = collect($transitions[$room->status] ?? [])
                            ->reject(fn ($next) => $next === 'vacant_clean'
                                && $room->status === 'inspected_ready'
                                && ! auth()->user()->can('rooms.approve_ready'))
                            ->values()
                            ->all();
                    @endphp
                    <form id="room-{{ $room->id }}" method="POST" action="{{ route('rooms.status', $room) }}"
                          class="rounded-xl border border-slate-200 bg-white p-4 space-y-3">
                        @csrf
                        @method('PATCH')
                        <div class="flex justify-between items-baseline">
                            <p class="font-semibold text-[#14304F]">Kamar {{ $room->number }}</p>
                            <p class="text-xs text-slate-500">{{ $statusLabels[$room->status] }}</p>
                        </div>
                        <select name="status" class="w-full rounded-lg border-slate-300 text-sm" @disabled(empty($allowed))>
                            <option value="">— pilih status baru —</option>
                            @foreach ($allowed as $next)
                                <option value="{{ $next }}">{{ $statusLabels[$next] }}</option>
                            @endforeach
                        </select>
                        <input type="text" name="note" maxlength="255" placeholder="Catatan (opsional)"
                               class="w-full rounded-lg border-slate-300 text-sm">
                        <button type="submit" class="w-full rounded-lg bg-[#14304F] px-3 py-2 text-sm text-white hover:bg-[#1d4170] disabled:opacity-40"
                                @disabled(empty($allowed))>Simpan Status</button>
                    </form>
                @endforeach
            </div>
        @else
            <p class="text-sm text-slate-500">Anda hanya dapat melihat peta kamar.</p>
        @endcan
    </section>
@endsection
