@extends('layouts.hms')

@section('title', 'Night Audit')
@section('heading', 'Night Audit')

@section('content')
    @if ($canClose)
        @php($blocked = $blockers['arrivals']->isNotEmpty() || $blockers['departures']->isNotEmpty())
        <h2 class="text-lg font-medium text-slate-800">Tanggal yang akan ditutup: {{ $date->format('d-m-Y') }}</h2>

        @if ($blocked)
            <section class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900">
                <h3 class="font-semibold">Selesaikan dahulu sebelum menutup hari</h3>
                <ul class="mt-3 space-y-2">
                    @foreach ($blockers['arrivals'] as $r)
                        <li class="flex flex-wrap items-center gap-3">
                            <span>{{ $r->guest->full_name }} ({{ $r->code }}) belum check-in, seharusnya masuk {{ $r->check_in_date->format('d-m-Y') }}.</span>
                            @can('nightaudit.close')
                                <form method="POST" action="{{ route('night-audit.no-show', $r) }}">
                                    @csrf
                                    <button class="rounded-lg border border-amber-400 px-2 py-1 text-xs">Tandai tidak datang</button>
                                </form>
                            @endcan
                        </li>
                    @endforeach
                    @foreach ($blockers['departures'] as $r)
                        <li class="flex flex-wrap items-center gap-3">
                            <span>{{ $r->guest->full_name }} (kamar {{ $r->room?->number }}) belum check-out, seharusnya keluar {{ $r->check_out_date->format('d-m-Y') }}.</span>
                            @can('folio.view') <a href="{{ route('folio.show', $r) }}" class="text-xs underline">Buka folio</a> @endcan
                            @can('reservations.manage') <a href="{{ route('reservations.change', $r) }}" class="text-xs underline">Perpanjang</a> @endcan
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <p class="rounded-xl border border-slate-200 bg-white p-5 text-sm text-slate-600">
            @if ($pending)
                Menutup hari akan membukukan {{ $pending['nights'] }} malam kamar ke folio tamu, Rp {{ number_format($pending['cents'] / 100, 0, ',', '.') }} termasuk service charge dan PBJT. Ringkasan di bawah belum memuatnya.
            @else
                Sewa kamar belum dapat dihitung karena tarif service charge atau PBJT belum dikonfigurasi. Lengkapi di menu Pajak sebelum menutup hari.
            @endif
        </p>

        @include('hms.night-audit._summary')

        @can('nightaudit.close')
            <form method="POST" action="{{ route('night-audit.store') }}" class="space-y-3 rounded-xl border border-slate-200 bg-white p-5 text-sm">
                @csrf
                <input type="hidden" name="business_date" value="{{ $date->toDateString() }}">
                <label class="block text-slate-700">Catatan petugas
                    <textarea name="notes" rows="2" maxlength="1000" class="mt-1 w-full rounded-lg border-slate-300 text-sm">{{ old('notes') }}</textarea>
                </label>
                <p class="text-xs text-slate-500">Setelah ditutup, laporan ini tidak dapat diubah dan jurnal tidak dapat lagi dicatat pada tanggal tersebut atau sebelumnya.</p>
                <button @disabled($blocked) class="rounded-lg bg-[#14304F] px-4 py-2 text-white hover:bg-[#1d4170] disabled:opacity-40">Tutup Hari {{ $date->format('d-m-Y') }}</button>
            </form>
        @endcan
    @else
        <p class="rounded-xl border border-emerald-200 bg-emerald-50 p-5 text-sm text-emerald-800">Semua tanggal yang sudah berakhir telah ditutup. Tanggal {{ $date->format('d-m-Y') }} dapat ditutup setelah tengah malam.</p>
    @endif

    <section class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr><th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Okupansi</th><th class="px-4 py-3">Ditutup oleh</th><th class="px-4 py-3">Waktu</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($closings as $closing)
                    <tr>
                        <td class="px-4 py-3"><a href="{{ route('night-audit.show', $closing) }}" class="text-[#14304F] underline">{{ $closing->business_date->format('d-m-Y') }}</a></td>
                        <td class="px-4 py-3">{{ number_format($closing->summary['occupancy']['percent'], 2, ',', '.') }}%</td>
                        <td class="px-4 py-3">{{ $closing->closer->name }}</td>
                        <td class="px-4 py-3">{{ $closing->created_at->timezone('Asia/Jakarta')->format('d-m-Y H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-6 text-center text-slate-500">Belum ada hari yang ditutup.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
    {{ $closings->links() }}
@endsection
