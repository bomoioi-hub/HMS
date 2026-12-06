@extends('layouts.hms')

@section('title', 'Meja & Pesanan')
@section('heading', 'Restoran · Meja & Pesanan')

@section('content')
    <div class="grid gap-6 xl:grid-cols-3">
        <section class="xl:col-span-2 rounded-2xl bg-white border border-slate-200 p-5">
            <h2 class="font-semibold text-[#14304F] mb-3">Denah Meja</h2>
            <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
                @foreach ($tables as $table)
                    @php($open = $table->orders->first())
                    <div class="rounded-xl border p-4 {{ $open ? 'bg-[#14304F] text-white border-[#14304F]' : 'bg-emerald-50 border-emerald-300 text-emerald-900' }}">
                        <p class="font-semibold">{{ $table->name }}</p>
                        <p class="text-xs opacity-80">{{ $table->seats }} kursi · {{ $open ? 'Terisi' : 'Kosong' }}</p>
                        @if ($open)
                            <a href="{{ route('restaurant.orders.show', $open) }}" class="mt-2 inline-block text-xs underline">Buka pesanan {{ $open->code }}</a>
                        @else
                            <form method="POST" action="{{ route('restaurant.orders.open') }}" class="mt-2">
                                @csrf
                                <input type="hidden" name="restaurant_table_id" value="{{ $table->id }}">
                                <button class="rounded-lg bg-white px-3 py-1 text-xs text-emerald-900 border border-emerald-300">Buka pesanan</button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>

        <div class="space-y-6">
            <section class="rounded-2xl bg-white border border-slate-200 p-5">
                <h2 class="font-semibold text-[#14304F] mb-3">Pesanan Tanpa Meja</h2>
                <form method="POST" action="{{ route('restaurant.orders.open') }}" class="space-y-2">
                    @csrf
                    <input name="guest_name" required maxlength="150" placeholder="Nama tamu" class="w-full rounded-lg border-slate-300 text-sm">
                    <button class="w-full rounded-lg bg-[#14304F] py-2 text-sm text-white">Buka Pesanan Baru</button>
                </form>
            </section>

            <section class="rounded-2xl bg-white border border-slate-200 p-5">
                <h2 class="font-semibold text-[#14304F] mb-3">Pesanan Terbuka</h2>
                @forelse ($openOrders as $order)
                    <a href="{{ route('restaurant.orders.show', $order) }}" class="block border-b border-slate-100 py-2 text-sm hover:text-[#14304F]">
                        {{ $order->code }} · {{ $order->table?->name ?? $order->guest_name }}
                    </a>
                @empty
                    <p class="text-sm text-slate-500">Tidak ada pesanan terbuka.</p>
                @endforelse
            </section>
        </div>
    </div>
@endsection
