@extends('layouts.hms')

@section('title', 'Kartu RFID')
@section('heading', 'Kartu RFID & Pintu Kamar')

@section('content')
    <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        Modul ini berjalan dengan adapter simulasi kecuali perangkat ditandai live. Kartu yang diterbitkan dalam simulasi
        <strong>[SIMULASI]</strong> tidak dapat membuka pintu fisik. Integrasi perangkat nyata baru dianggap berfungsi setelah diuji dengan kunci dan encoder sungguhan.
    </div>

    <section class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="rounded-xl border border-slate-200 bg-white p-4"><p class="text-xs text-slate-500">Kartu aktif</p><p class="text-2xl font-medium text-slate-800">{{ $counts['active'] }}</p></div>
        <div class="rounded-xl border border-slate-200 bg-white p-4"><p class="text-xs text-slate-500">Menunggu verifikasi</p><p class="text-2xl font-medium text-slate-800">{{ $counts['pending'] }}</p></div>
        <div class="rounded-xl border border-slate-200 bg-white p-4"><p class="text-xs text-slate-500">Dicabut</p><p class="text-2xl font-medium text-slate-800">{{ $counts['revoked'] }}</p></div>
        <div class="rounded-xl border border-slate-200 bg-white p-4"><p class="text-xs text-slate-500">Gagal dienkode</p><p class="text-2xl font-medium text-slate-800">{{ $counts['failed'] }}</p></div>
    </section>

    @can('rfid.issue')
        <a href="{{ route('rfid.create') }}" class="inline-block rounded-lg bg-[#14304F] px-4 py-2 text-sm text-white hover:bg-[#1d4170]">Terbitkan Kartu</a>
    @endcan

    <section class="space-y-2">
        <h2 class="text-sm font-semibold text-slate-700">Kartu Terdaftar</h2>
        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Kartu</th>
                        <th class="px-4 py-3">Tamu / Reservasi</th>
                        <th class="px-4 py-3">Kamar</th>
                        <th class="px-4 py-3">Berlaku</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Sumber</th>
                        <th class="px-4 py-3">Pencabutan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($cards as $card)
                        <tr class="align-top">
                            <td class="px-4 py-3 font-mono text-xs">{{ $card->reference_masked }}</td>
                            <td class="px-4 py-3">{{ $card->reservation?->guest?->full_name ?? '—' }}<br><span class="text-xs text-slate-500">{{ $card->reservation?->code }}</span></td>
                            <td class="px-4 py-3">{{ $card->room?->number ?? '—' }}</td>
                            <td class="px-4 py-3 text-xs">
                                {{ $card->valid_from?->timezone('Asia/Jakarta')->format('d-m-Y H:i') }}<br>
                                s.d. {{ $card->valid_until?->timezone('Asia/Jakarta')->format('d-m-Y H:i') }}
                            </td>
                            <td class="px-4 py-3">{{ $statusLabels[$card->status] ?? $card->status }}</td>
                            <td class="px-4 py-3">
                                @if ($card->is_simulation)
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-800">[SIMULASI]</span>
                                @else
                                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs text-emerald-800">Perangkat</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @can('rfid.revoke')
                                    @if ($card->status === \App\Models\RfidCard::ACTIVE)
                                        <form method="POST" action="{{ route('rfid.revoke', $card) }}" class="space-y-1">
                                            @csrf
                                            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                                            <input name="reason" required placeholder="Alasan pencabutan" class="w-44 rounded-lg border-slate-300 text-xs">
                                            <select name="lock_device_id" aria-label="Perangkat kunci" class="block w-44 rounded-lg border-slate-300 text-xs">
                                                <option value="">Tanpa perangkat (cabut manual)</option>
                                                @foreach ($lockDevices as $lock)
                                                    @if ($card->is_simulation || ! $lock->isSimulation())
                                                        <option value="{{ $lock->id }}">{{ $lock->name }}{{ $lock->isSimulation() ? ' [SIMULASI]' : '' }}</option>
                                                    @endif
                                                @endforeach
                                            </select>
                                            <button class="block rounded-lg border border-rose-300 px-2 py-1 text-xs text-rose-700 hover:bg-rose-50">Cabut Kartu</button>
                                        </form>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-6 text-center text-slate-500">Belum ada kartu diterbitkan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="space-y-2">
        <h2 class="text-sm font-semibold text-slate-700">Riwayat Penerbitan (termasuk yang gagal)</h2>
        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Waktu</th>
                        <th class="px-4 py-3">Aksi</th>
                        <th class="px-4 py-3">Kamar</th>
                        <th class="px-4 py-3">Perangkat</th>
                        <th class="px-4 py-3">Hasil</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($issuances as $issuance)
                        <tr>
                            <td class="px-4 py-3 text-xs">{{ $issuance->created_at->timezone('Asia/Jakarta')->format('d-m-Y H:i') }}</td>
                            <td class="px-4 py-3">{{ $issuance->action === 'issue' ? 'Penerbitan' : $issuance->action }}</td>
                            <td class="px-4 py-3">{{ $issuance->room?->number ?? '—' }}</td>
                            <td class="px-4 py-3">{{ $issuance->device?->name ?? '—' }}</td>
                            <td class="px-4 py-3">
                                @if ($issuance->status === 'success')
                                    <span class="text-emerald-700">Berhasil</span>
                                @elseif ($issuance->status === 'failed')
                                    <span class="text-rose-700">Gagal</span>
                                    <span class="block text-xs text-slate-500">{{ $issuance->failure_reason }}</span>
                                @else
                                    <span class="text-amber-700">Menunggu (periksa kartu fisik)</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-6 text-center text-slate-500">Belum ada riwayat.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
