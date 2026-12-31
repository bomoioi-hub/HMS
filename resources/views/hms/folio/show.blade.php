@extends('layouts.hms')

@section('title', 'Folio '.$reservation->code)
@section('heading', 'Folio · '.$reservation->code)

@section('content')
    @php
        $isOpenStay = $reservation->status === \App\Models\Reservation::CHECKED_IN;
        $owed = (float) $balance;
        $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
    @endphp

    <section class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <p class="text-xs uppercase tracking-wide text-slate-500">Tamu</p>
            <p class="mt-2 text-lg font-medium text-slate-800">{{ $reservation->guest->full_name }}</p>
            <p class="text-xs text-slate-500">{{ $reservation->guest->is_vip ? 'Tamu VIP' : 'Tamu reguler' }}{{ $reservation->company ? ' · '.$reservation->company->name : '' }}</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <p class="text-xs uppercase tracking-wide text-slate-500">Kamar</p>
            <p class="mt-2 text-lg font-medium text-slate-800">{{ $reservation->room?->number ?? '—' }}</p>
            <p class="text-xs text-slate-500">{{ $reservation->check_in_date->format('d-m-Y') }} s.d. {{ $reservation->check_out_date->format('d-m-Y') }} · {{ $reservation->nights() }} malam</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <p class="text-xs uppercase tracking-wide text-slate-500">Status reservasi</p>
            <p class="mt-2 text-lg font-medium text-slate-800">{{ $reservation->statusLabel() }}</p>
            <p class="text-xs text-slate-500">Folio: {{ $folio->isOpen() ? 'terbuka' : 'ditutup '.$folio->closed_at?->timezone('Asia/Jakarta')->format('d-m-Y H:i') }}</p>
        </div>
        <div class="rounded-xl border p-5 {{ $owed > 0 ? 'border-rose-200 bg-rose-50' : 'border-emerald-200 bg-emerald-50' }}">
            <p class="text-xs uppercase tracking-wide text-slate-600">Saldo</p>
            <p class="mt-2 text-2xl font-semibold {{ $owed > 0 ? 'text-rose-800' : 'text-emerald-800' }}">{{ $rp($balance) }}</p>
            <p class="text-xs text-slate-600">{{ $owed > 0 ? 'Tagihan belum lunas' : ($owed < 0 ? 'Kelebihan bayar' : 'Lunas') }}</p>
        </div>
    </section>

    @if ($reservation->status === \App\Models\Reservation::CONFIRMED)
        @can('frontoffice.checkin')
            <form method="POST" action="{{ route('reservations.checkin', $reservation) }}" class="flex justify-end">
                @csrf
                <button class="rounded-lg bg-[#14304F] px-5 py-2 text-sm text-white hover:bg-[#1d4170]">Check-in Tamu</button>
            </form>
        @endcan
    @endif

    @if ($unposted['total'] > 0)
        <section class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-5 text-sm text-slate-600">
            <p>
                {{ $unposted['total'] }} malam belum dibukukan{{ $unposted['cents'] === null ? '. Tarif service charge atau PBJT belum dikonfigurasi.' : ', perkiraan '.$rp($unposted['cents'] / 100).' termasuk service charge dan PBJT.' }}
                <span class="block text-xs text-slate-500">Sewa dibukukan per malam saat night audit. Tamu yang keluar lebih awal hanya membayar malam yang sudah lewat, minimal satu malam.</span>
            </p>
            @can('folio.post')
                @if ($unposted['due'] > 0)
                    <form method="POST" action="{{ route('folio.post-nights', $reservation) }}">
                        @csrf
                        <button class="rounded-lg bg-slate-700 px-4 py-2 text-white hover:bg-slate-800">Bukukan {{ $unposted['due'] }} Malam untuk Check-out Hari Ini</button>
                    </form>
                @endif
            @endcan
        </section>
    @endif

    <section class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Waktu</th>
                    <th class="px-4 py-3">Jenis</th>
                    <th class="px-4 py-3">Keterangan</th>
                    <th class="px-4 py-3 text-right">Nominal</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($folio->entries as $entry)
                    <tr class="align-top {{ $entry->isReversal() ? 'text-slate-500' : '' }}">
                        <td class="px-4 py-3 text-xs">{{ $entry->created_at->timezone('Asia/Jakarta')->format('d-m-Y H:i') }}</td>
                        <td class="px-4 py-3">
                            {{ $typeLabels[$entry->type] ?? $entry->type }}
                            @if ($entry->payment_method) <span class="text-xs text-slate-500">· {{ strtoupper(str_replace('_', ' ', $entry->payment_method)) }}</span> @endif
                        </td>
                        <td class="px-4 py-3">
                            {{ $entry->description }}
                            @if ($entry->isReversed()) <span class="block text-xs text-amber-700">Sudah dibalik</span> @endif
                        </td>
                        <td class="px-4 py-3 text-right font-mono">{{ in_array($entry->type, \App\Models\FolioEntry::DEBIT_TYPES, true) ? '+' : '−' }} {{ number_format((float) $entry->amount, 0, ',', '.') }}</td>
                        <td class="px-4 py-3">
                            @can('folio.post')
                                @if ($folio->isOpen() && ! $entry->isReversal() && ! $entry->isReversed())
                                    <form method="POST" action="{{ route('folio.reverse', $entry) }}" class="flex gap-2">
                                        @csrf
                                        <input name="reason" required placeholder="Alasan" class="w-36 rounded-lg border-slate-300 text-xs">
                                        <button class="rounded-lg border border-slate-300 px-2 py-1 text-xs text-slate-700 hover:bg-slate-100">Balik</button>
                                    </form>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-slate-500">Belum ada entri folio.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    @can('folio.post')
        @if ($folio->isOpen())
            <section class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <form method="POST" action="{{ route('folio.post', $reservation) }}" class="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
                    @csrf
                    <input type="hidden" name="kind" value="charge">
                    <h2 class="text-sm font-semibold text-slate-700">Catat Biaya</h2>
                    <select name="category" required class="w-full rounded-lg border-slate-300 text-sm">
                        @foreach ($chargeCategories as $c)
                            <option value="{{ $c }}">{{ ['restaurant' => 'Restoran', 'room_service' => 'Room service', 'laundry' => 'Laundry', 'service' => 'Layanan tambahan', 'minibar' => 'Minibar', 'other' => 'Lainnya'][$c] }}</option>
                        @endforeach
                    </select>
                    <input name="description" required maxlength="255" placeholder="Keterangan" class="w-full rounded-lg border-slate-300 text-sm">
                    <input type="number" name="amount" min="1" step="1" required placeholder="Nominal (Rp)" class="w-full rounded-lg border-slate-300 text-sm">
                    <button class="rounded-lg bg-slate-700 px-4 py-2 text-sm text-white hover:bg-slate-800">Tambahkan Biaya</button>
                </form>

                <form method="POST" action="{{ route('folio.post', $reservation) }}" class="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
                    @csrf
                    <input type="hidden" name="kind" value="payment">
                    <h2 class="text-sm font-semibold text-slate-700">Catat Pembayaran</h2>
                    <select name="payment_method" required class="w-full rounded-lg border-slate-300 text-sm">
                        <option value="cash">Tunai</option>
                        <option value="card">Kartu</option>
                        <option value="transfer">Transfer</option>
                        <option value="qris">QRIS</option>
                    </select>
                    <input name="description" required maxlength="255" value="Pembayaran tamu" class="w-full rounded-lg border-slate-300 text-sm">
                    <input type="number" name="amount" min="1" step="1" required placeholder="Nominal (Rp)" class="w-full rounded-lg border-slate-300 text-sm">
                    <button class="rounded-lg bg-emerald-700 px-4 py-2 text-sm text-white hover:bg-emerald-800">Catat Pembayaran</button>
                </form>

                <form method="POST" action="{{ route('folio.post', $reservation) }}" class="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
                    @csrf
                    <input type="hidden" name="kind" value="deposit_refund">
                    <h2 class="text-sm font-semibold text-slate-700">Kembalikan Deposit</h2>
                    <select name="payment_method" required class="w-full rounded-lg border-slate-300 text-sm">
                        <option value="cash">Tunai</option>
                        <option value="card">Kartu</option>
                        <option value="transfer">Transfer</option>
                        <option value="qris">QRIS</option>
                    </select>
                    <input name="description" required maxlength="255" value="Pengembalian deposit" class="w-full rounded-lg border-slate-300 text-sm">
                    <input type="number" name="amount" min="1" step="1" required placeholder="Nominal (Rp)" class="w-full rounded-lg border-slate-300 text-sm">
                    <button class="rounded-lg bg-slate-700 px-4 py-2 text-sm text-white hover:bg-slate-800">Kembalikan Deposit</button>
                </form>

                @if ($refundable > 0)
                    <form method="POST" action="{{ route('folio.post', $reservation) }}" class="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
                        @csrf
                        <input type="hidden" name="kind" value="refund">
                        <h2 class="text-sm font-semibold text-slate-700">Kembalikan Kelebihan Bayar</h2>
                        <select name="payment_method" required class="w-full rounded-lg border-slate-300 text-sm">
                            <option value="cash">Tunai</option>
                            <option value="card">Kartu</option>
                            <option value="transfer">Transfer</option>
                            <option value="qris">QRIS</option>
                        </select>
                        <input name="description" required maxlength="255" value="Pengembalian kelebihan bayar" class="w-full rounded-lg border-slate-300 text-sm">
                        <input type="number" name="amount" min="0.01" max="{{ $refundable }}" step="0.01" required placeholder="Nominal (Rp)" class="w-full rounded-lg border-slate-300 text-sm">
                        <p class="text-xs text-slate-500">Paling banyak {{ $rp($refundable) }}. Bukukan dahulu malam yang sudah lewat, agar yang dikembalikan benar-benar kelebihan bayar.</p>
                        <button class="rounded-lg bg-slate-700 px-4 py-2 text-sm text-white hover:bg-slate-800">Kembalikan Dana</button>
                    </form>
                @endif

                @if ($owed > 0 && $companies->isNotEmpty())
                    <form method="POST" action="{{ route('city-ledger.transfer', $reservation) }}" class="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
                        @csrf
                        <h2 class="text-sm font-semibold text-slate-700">Alihkan ke City Ledger</h2>
                        <select name="company_id" required class="w-full rounded-lg border-slate-300 text-sm">
                            <option value="">— pilih perusahaan atau agen —</option>
                            @foreach ($companies as $company)
                                <option value="{{ $company->id }}" @selected(old('company_id', $reservation->company_id) == $company->id)>{{ $company->name }}</option>
                            @endforeach
                        </select>
                        <input type="number" name="amount" min="0.01" max="{{ $balance }}" step="0.01" value="{{ $balance }}" required class="w-full rounded-lg border-slate-300 text-sm">
                        <p class="text-xs text-slate-500">Perusahaan menanggung tagihan ini sesuai jangka waktu kreditnya. Pengalihan ditolak jika melewati batas kredit.</p>
                        <button class="rounded-lg bg-slate-700 px-4 py-2 text-sm text-white hover:bg-slate-800">Alihkan Tagihan</button>
                    </form>
                @endif
            </section>
        @endif
    @endcan

    @can('frontoffice.checkout')
        @if ($isOpenStay)
            <form method="POST" action="{{ route('reservations.checkout', $reservation) }}" class="flex justify-end">
                @csrf
                <button class="rounded-lg bg-[#14304F] px-5 py-2 text-sm text-white hover:bg-[#1d4170] disabled:opacity-40" @disabled($owed !== 0.0)>Check-out Tamu</button>
            </form>
            @if ($owed !== 0.0)
                <p class="text-right text-xs text-slate-500">Check-out hanya dapat dilakukan saat saldo nol.</p>
            @endif
        @endif
    @endcan
@endsection
