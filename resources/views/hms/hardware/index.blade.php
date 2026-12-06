@extends('layouts.hms')

@section('title', 'Perangkat Keras')
@section('heading', 'Perangkat Keras')

@section('content')
    <section class="overflow-x-auto rounded-2xl border border-slate-200 bg-white">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Perangkat</th>
                    <th class="px-4 py-3">Kategori</th>
                    <th class="px-4 py-3">Vendor / Adapter</th>
                    <th class="px-4 py-3">Mode</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Terakhir terlihat</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($devices as $device)
                    <tr>
                        <td class="px-4 py-3 font-medium text-[#14304F]">{{ $device->name }}<br><span class="text-xs font-normal text-slate-500">{{ $device->location }}</span></td>
                        <td class="px-4 py-3">{{ $device->category }}</td>
                        <td class="px-4 py-3">{{ $device->vendor?->name ?? '—' }}</td>
                        <td class="px-4 py-3">
                            @if ($device->isSimulation())
                                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-800">[SIMULASI]</span>
                            @else
                                <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs text-emerald-800">Live</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">{{ $statusLabels[$device->status] ?? $device->status }}</td>
                        <td class="px-4 py-3 text-xs">{{ $device->last_seen_at?->timezone('Asia/Jakarta')->format('d-m-Y H:i') ?? '—' }}</td>
                        <td class="px-4 py-3">
                            @can('hardware.test')
                                <form method="POST" action="{{ route('hardware.test', $device) }}">
                                    @csrf
                                    <button class="rounded-lg border border-slate-300 px-3 py-1 text-xs text-slate-700 hover:bg-slate-100">Uji Koneksi</button>
                                </form>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-6 text-center text-slate-500">Belum ada perangkat terdaftar.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <section class="space-y-2">
        <h2 class="text-sm font-semibold text-slate-700">Log Perangkat Terbaru</h2>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 text-sm">
            @forelse ($logs as $log)
                <div class="flex flex-wrap justify-between gap-2 border-b border-slate-100 py-2 last:border-0">
                    <span class="text-slate-700">{{ $log->device?->name ?? 'Tanpa perangkat' }} — {{ $log->message }}</span>
                    <span class="text-xs text-slate-400">{{ $log->created_at->timezone('Asia/Jakarta')->format('d-m-Y H:i:s') }} · {{ $log->level }}</span>
                </div>
            @empty
                <p class="text-slate-500">Belum ada log.</p>
            @endforelse
        </div>
    </section>
@endsection
