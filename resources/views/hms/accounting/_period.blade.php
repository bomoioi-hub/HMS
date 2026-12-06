<form method="GET" class="flex flex-wrap items-end gap-3 text-sm mb-4">
    <label class="text-xs text-slate-600">Dari
        <input type="date" name="from" value="{{ $from->format('Y-m-d') }}" class="mt-1 block rounded-lg border-slate-300">
    </label>
    <label class="text-xs text-slate-600">Sampai
        <input type="date" name="to" value="{{ $to->format('Y-m-d') }}" class="mt-1 block rounded-lg border-slate-300">
    </label>
    <button class="rounded-lg bg-[#14304F] px-4 py-2 text-white">Tampilkan</button>
    <nav class="ml-auto flex flex-wrap gap-3 text-xs">
        <a href="{{ route('accounting.journal') }}" class="text-[#14304F] underline">Jurnal</a>
        <a href="{{ route('accounting.trial-balance') }}" class="text-[#14304F] underline">Neraca saldo</a>
        <a href="{{ route('accounting.profit-loss') }}" class="text-[#14304F] underline">Laba rugi</a>
    </nav>
</form>
<p class="text-xs text-slate-500 mb-4">Periode {{ $from->format('d-m-Y') }} s.d. {{ $to->format('d-m-Y') }}. Saldo awal belum didukung, sehingga angka hanya mencakup jurnal pada periode ini.</p>
