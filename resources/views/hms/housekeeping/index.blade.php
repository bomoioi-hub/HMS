@extends('layouts.hms')

@section('title', 'Housekeeping')
@section('heading', 'Housekeeping')

@section('content')
    <div class="grid gap-6 xl:grid-cols-3">
        <section class="xl:col-span-2 rounded-2xl bg-white border border-slate-200 p-5">
            <h2 class="font-semibold text-[#14304F] mb-3">Tugas Pembersihan Aktif</h2>
            @forelse ($openTasks as $task)
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 py-3">
                    <div>
                        <p class="font-medium">Kamar {{ $task->room->number }} <span class="text-xs text-slate-500">({{ $task->room->roomType->name }})</span></p>
                        <p class="text-xs text-slate-600">
                            Petugas: {{ $task->assignee?->name ?? 'Belum ditentukan' }} ·
                            Status: {{ $taskLabels[$task->status] }}
                        </p>
                    </div>
                    <div class="flex gap-2">
                        @if ($task->status === \App\Models\HousekeepingTask::STATUS_PENDING && (auth()->id() === $task->assigned_to || auth()->user()->can('housekeeping.assign')))
                            <form method="POST" action="{{ route('housekeeping.start', $task) }}">
                                @csrf
                                <button class="rounded-lg bg-[#14304F] px-3 py-1.5 text-sm text-white">Mulai Bersihkan</button>
                            </form>
                        @endif
                        @if ($task->status === \App\Models\HousekeepingTask::STATUS_IN_PROGRESS && (auth()->id() === $task->assigned_to || auth()->user()->can('housekeeping.assign')))
                            @if ($task->supplies_recorded_at === null)
                                <form method="POST" action="{{ route('housekeeping.supplies', $task) }}">
                                    @csrf
                                    <button class="rounded-lg border border-[#14304F] px-3 py-1.5 text-sm text-[#14304F]">Catat Linen</button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('housekeeping.finish', $task) }}">
                                @csrf
                                <button class="rounded-lg bg-emerald-600 px-3 py-1.5 text-sm text-white">Selesai Dibersihkan</button>
                            </form>
                        @endif
                        @if ($task->status === \App\Models\HousekeepingTask::STATUS_AWAITING_INSPECTION && auth()->user()->can('housekeeping.inspect') && auth()->id() !== $task->assigned_to)
                            <a href="{{ route('housekeeping.inspect', $task) }}" class="rounded-lg bg-amber-500 px-3 py-1.5 text-sm text-white">Inspeksi</a>
                        @endif
                    </div>
                </div>
            @empty
                <p class="text-sm text-slate-500">Tidak ada tugas pembersihan yang terbuka.</p>
            @endforelse
        </section>

        <div class="space-y-6">
            <section class="rounded-2xl bg-white border border-slate-200 p-5">
                <h2 class="font-semibold text-[#14304F] mb-3">Masalah Kamar Terbuka</h2>
                @forelse ($openIssues as $issue)
                    <div class="py-2 border-b border-slate-100 text-sm">
                        <p>Kamar {{ $issue->room->number }} · {{ $issueTypes[$issue->issue_type] }}</p>
                        <p class="text-slate-600">{{ $issue->description }}</p>
                        @can('housekeeping.assign')
                            <form method="POST" action="{{ route('housekeeping.issues.resolve', $issue) }}" class="mt-2 flex gap-2">
                                @csrf
                                <input name="resolution_note" maxlength="500" placeholder="Catatan penyelesaian" class="flex-1 rounded-lg border-slate-300 text-xs">
                                <button class="rounded-lg bg-emerald-600 px-3 py-1 text-xs text-white">Tutup</button>
                            </form>
                        @endcan
                    </div>
                @empty
                    <p class="text-sm text-slate-500">Tidak ada masalah kamar yang terbuka.</p>
                @endforelse
                <form method="POST" action="{{ route('housekeeping.issues.store') }}" class="mt-4 space-y-2">
                    @csrf
                    <select name="room_id" required class="w-full rounded-lg border-slate-300 text-sm">
                        <option value="">Pilih kamar</option>
                        @foreach ($allRooms as $room)
                            <option value="{{ $room->id }}">Kamar {{ $room->number }}</option>
                        @endforeach
                    </select>
                    <select name="issue_type" required class="w-full rounded-lg border-slate-300 text-sm">
                        @foreach ($issueTypes as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <textarea name="description" required maxlength="1000" rows="2" placeholder="Uraian masalah" class="w-full rounded-lg border-slate-300 text-sm"></textarea>
                    <button class="w-full rounded-lg bg-[#14304F] py-2 text-sm text-white">Catat Masalah</button>
                </form>
            </section>

            <section class="rounded-2xl bg-white border border-slate-200 p-5">
                <h2 class="font-semibold text-[#14304F] mb-3">Barang Temuan</h2>
                @forelse ($storedItems as $item)
                    <div class="py-2 border-b border-slate-100 text-sm">
                        <p>{{ $item->description }}</p>
                        <p class="text-xs text-slate-500">{{ $item->room ? 'Kamar '.$item->room->number : 'Area umum' }} · {{ $item->location_note ?? '' }}</p>
                        @can('housekeeping.assign')
                            <form method="POST" action="{{ route('housekeeping.lost.release', $item) }}" class="mt-2 flex gap-2">
                                @csrf
                                <input name="claimant_name" required maxlength="150" placeholder="Nama pengambil" class="flex-1 rounded-lg border-slate-300 text-xs">
                                <button class="rounded-lg bg-emerald-600 px-3 py-1 text-xs text-white">Serahkan</button>
                            </form>
                        @endcan
                    </div>
                @empty
                    <p class="text-sm text-slate-500">Tidak ada barang temuan yang disimpan.</p>
                @endforelse
                <form method="POST" action="{{ route('housekeeping.lost.store') }}" class="mt-4 space-y-2">
                    @csrf
                    <select name="room_id" class="w-full rounded-lg border-slate-300 text-sm">
                        <option value="">Area umum</option>
                        @foreach ($allRooms as $room)
                            <option value="{{ $room->id }}">Kamar {{ $room->number }}</option>
                        @endforeach
                    </select>
                    <input name="description" required maxlength="500" placeholder="Deskripsi barang" class="w-full rounded-lg border-slate-300 text-sm">
                    <input name="location_note" maxlength="255" placeholder="Lokasi penyimpanan" class="w-full rounded-lg border-slate-300 text-sm">
                    <button class="w-full rounded-lg bg-[#14304F] py-2 text-sm text-white">Catat Barang Temuan</button>
                </form>
            </section>

            @can('housekeeping.assign')
                <section class="rounded-2xl bg-white border border-slate-200 p-5">
                    <h2 class="font-semibold text-[#14304F] mb-3">Tugaskan Kamar Kotor</h2>
                    @if ($dirtyRooms->isEmpty())
                        <p class="text-sm text-slate-500">Tidak ada kamar Kosong Kotor.</p>
                    @else
                        <form method="POST" action="{{ route('housekeeping.assign') }}" class="space-y-3">
                            @csrf
                            <select name="room_id" required class="w-full rounded-lg border-slate-300 text-sm">
                                <option value="">Pilih kamar</option>
                                @foreach ($dirtyRooms as $room)
                                    <option value="{{ $room->id }}">Kamar {{ $room->number }}</option>
                                @endforeach
                            </select>
                            <select name="user_id" required class="w-full rounded-lg border-slate-300 text-sm">
                                <option value="">Pilih staf kebersihan</option>
                                @foreach ($employees as $employee)
                                    <option value="{{ $employee->id }}">{{ $employee->name }}</option>
                                @endforeach
                            </select>
                            <input name="notes" maxlength="255" placeholder="Catatan (opsional)" class="w-full rounded-lg border-slate-300 text-sm">
                            <button class="w-full rounded-lg bg-[#14304F] py-2 text-sm text-white">Tugaskan</button>
                        </form>
                    @endif
                </section>
            @endcan

            <section class="rounded-2xl bg-white border border-slate-200 p-5">
                <h2 class="font-semibold text-[#14304F] mb-3">Menunggu Persetujuan Siap Jual</h2>
                @forelse ($readyRooms as $room)
                    <div class="flex items-center justify-between py-2 border-b border-slate-100 text-sm">
                        <span>Kamar {{ $room->number }}</span>
                        @can('rooms.approve_ready')
                            <form method="POST" action="{{ route('rooms.status', $room) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="vacant_clean">
                                <button class="rounded-lg bg-emerald-600 px-3 py-1 text-xs text-white">Setujui</button>
                            </form>
                        @endcan
                    </div>
                @empty
                    <p class="text-sm text-slate-500">Tidak ada kamar yang menunggu persetujuan.</p>
                @endforelse
            </section>
        </div>
    </div>
@endsection
