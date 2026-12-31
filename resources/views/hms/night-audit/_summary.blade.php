@php
    $rp = fn (int $cents) => 'Rp '.number_format($cents / 100, 0, ',', '.');
    $methods = ['cash' => 'Tunai', 'card' => 'Kartu', 'transfer' => 'Transfer', 'qris' => 'QRIS'];
@endphp
<section class="grid grid-cols-2 gap-4 md:grid-cols-4">
    @foreach ([
        ['Okupansi', number_format($summary['occupancy']['percent'], 2, ',', '.').'%', $summary['occupancy']['sold'].' dari '.$summary['occupancy']['available'].' kamar'],
        ['Pendapatan kamar malam itu', $rp($summary['occupancy']['room_revenue_cents']), 'Tarif kamar yang dihuni, tanpa service dan PBJT'],
        ['ADR', $rp($summary['occupancy']['adr_cents']), 'RevPAR '.$rp($summary['occupancy']['revpar_cents'])],
        ['Tamu masuk / keluar', $summary['movement']['arrivals'].' / '.$summary['movement']['departures'], $summary['movement']['no_shows'].' tidak datang'],
    ] as [$label, $value, $note])
        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <p class="text-xs uppercase tracking-wide text-slate-500">{{ $label }}</p>
            <p class="mt-2 text-xl font-semibold text-slate-800">{{ $value }}</p>
            <p class="text-xs text-slate-500">{{ $note }}</p>
        </div>
    @endforeach
</section>
<section class="grid grid-cols-1 gap-4 md:grid-cols-3 text-sm">
    <div class="rounded-xl border border-slate-200 bg-white p-5">
        <h3 class="mb-3 font-semibold text-slate-700">Dibukukan hari itu</h3>
        <dl class="space-y-2">
            @foreach ($summary['posted'] as $row)
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ $row['name'] }}</dt><dd>{{ $rp($row['cents']) }}</dd></div>
            @endforeach
        </dl>
        <p class="mt-3 text-xs text-slate-500">Sewa kamar malam itu dibukukan saat hari ditutup. Pembalikan entri dan malam yang dibebankan sebelum pembukuan per malam berlaku dapat membuat angkanya berbeda dari pendapatan kamar.</p>
    </div>
    <div class="rounded-xl border border-slate-200 bg-white p-5">
        <h3 class="mb-3 font-semibold text-slate-700">Penerimaan bersih</h3>
        <dl class="space-y-2">
            @foreach ($methods as $method => $label)
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ $label }}</dt><dd>{{ $rp($summary['receipts'][$method] ?? 0) }}</dd></div>
            @endforeach
            <div class="flex justify-between gap-3 border-t border-slate-100 pt-2 font-medium"><dt>Jumlah</dt><dd>{{ $rp(array_sum($summary['receipts'])) }}</dd></div>
        </dl>
        <p class="mt-3 text-xs text-slate-500">Dari folio, restoran, dan city ledger, setelah dikurangi pengembalian dana.</p>
    </div>
    <div class="rounded-xl border border-slate-200 bg-white p-5">
        <h3 class="mb-3 font-semibold text-slate-700">Saldo akhir hari</h3>
        <dl class="space-y-2">
            @foreach ($summary['balances'] as $row)
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ $row['name'] }}</dt><dd>{{ $rp($row['cents']) }}</dd></div>
            @endforeach
        </dl>
    </div>
</section>
