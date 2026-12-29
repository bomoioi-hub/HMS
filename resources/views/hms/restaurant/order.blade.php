@extends('layouts.hms')

@section('title', 'Pesanan '.$order->code)
@section('heading', 'Pesanan '.$order->code.' · '.($order->table?->name ?? $order->guest_name))

@section('content')
    @php($isOpen = $order->status === \App\Models\RestaurantOrder::STATUS_OPEN)
    <div class="grid gap-6 xl:grid-cols-3">
        <section class="xl:col-span-2 rounded-xl bg-white border border-slate-200 p-5">
            <h2 class="font-medium text-slate-800 mb-3">Item Pesanan</h2>
            @forelse ($order->items as $item)
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 py-2 text-sm">
                    <div>
                        <p>{{ $item->quantity }} × {{ $item->item_name }} <span class="text-xs text-slate-500">({{ $stationLabels[$item->station] }})</span></p>
                        <p class="text-xs text-slate-500">{{ $itemStatusLabels[$item->kitchen_status] }}</p>
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="font-medium">Rp {{ number_format((float) $item->line_total, 0, ',', '.') }}</span>
                        @if ($isOpen && $item->kitchen_status === 'pending')
                            <form method="POST" action="{{ route('restaurant.items.cancel', $item) }}">@csrf<button class="text-xs text-rose-700 underline">Batalkan</button></form>
                        @endif
                        @if ($isOpen && $item->kitchen_status === 'ready')
                            <form method="POST" action="{{ route('restaurant.items.serve', $item) }}">@csrf<button class="rounded bg-emerald-600 px-2 py-1 text-xs text-white">Sajikan</button></form>
                        @endif
                    </div>
                </div>
            @empty
                <p class="text-sm text-slate-500">Belum ada item.</p>
            @endforelse
            <p class="mt-4 text-right text-sm">Subtotal: Rp {{ number_format((float) $subtotal, 0, ',', '.') }}</p>
            @if ((float) $order->service_amount > 0)
                <p class="text-right text-sm">Service charge: Rp {{ number_format((float) $order->service_amount, 0, ',', '.') }}</p>
            @endif
            @if ((float) $order->tax_amount > 0)
                <p class="text-right text-sm">PBJT Makanan dan/atau Minuman: Rp {{ number_format((float) $order->tax_amount, 0, ',', '.') }}</p>
            @endif
            <p class="text-right font-medium text-slate-800">Total: Rp {{ number_format((float) $subtotal + (float) $order->service_amount + (float) $order->tax_amount, 0, ',', '.') }}</p>

            @if ($isOpen)
                <form method="POST" action="{{ route('restaurant.orders.kot', $order) }}" class="mt-4">
                    @csrf
                    <button class="rounded-lg bg-amber-500 px-4 py-2 text-sm text-white">Kirim KOT ke Dapur & Bar</button>
                </form>
                @can('restaurant.order')
                    @if ($order->items->where('kitchen_status', '!=', 'cancelled')->isEmpty())
                        <form method="POST" action="{{ route('restaurant.orders.cancel', $order) }}" class="mt-2">
                            @csrf
                            <button class="rounded-lg border border-rose-300 px-4 py-2 text-sm text-rose-700 hover:bg-rose-50">Batalkan Pesanan Kosong</button>
                        </form>
                    @endif
                @endcan
            @endif
        </section>

        <div class="space-y-6">
            @if ($isOpen)
                <section class="rounded-xl bg-white border border-slate-200 p-5">
                    <h2 class="font-medium text-slate-800 mb-3">Tambah Item</h2>
                    @foreach ($categories as $category)
                        <p class="text-xs uppercase tracking-wider text-slate-400 mt-3 mb-1">{{ $category->name }}</p>
                        @foreach ($category->items as $menu)
                            <form method="POST" action="{{ route('restaurant.orders.items.add', $order) }}" class="flex items-center gap-2 py-1 text-sm">
                                @csrf
                                <input type="hidden" name="menu_item_id" value="{{ $menu->id }}">
                                <input type="number" name="quantity" value="1" min="1" max="50" class="w-16 rounded-lg border-slate-300 text-sm">
                                <span class="flex-1">{{ $menu->name }}</span>
                                <button class="rounded bg-[#14304F] px-2 py-1 text-xs text-white">+</button>
                            </form>
                        @endforeach
                    @endforeach
                </section>

                <section class="rounded-xl bg-white border border-slate-200 p-5">
                    <h2 class="font-medium text-slate-800 mb-3">Pembayaran</h2>
                    <form method="POST" action="{{ route('restaurant.orders.pay', $order) }}" class="flex gap-2">
                        @csrf
                        <select name="payment_method" class="flex-1 rounded-lg border-slate-300 text-sm">
                            @foreach ($paymentMethods as $method)
                                <option value="{{ $method }}">{{ strtoupper($method) }}</option>
                            @endforeach
                        </select>
                        <button class="rounded-lg bg-emerald-600 px-3 py-2 text-sm text-white">Lunas</button>
                    </form>

                    <form method="POST" action="{{ route('restaurant.orders.charge', $order) }}" class="mt-4 space-y-2">
                        @csrf
                        <select name="reservation_id" required class="w-full rounded-lg border-slate-300 text-sm">
                            <option value="">Bebankan ke kamar tamu</option>
                            @foreach ($inHouse as $res)
                                <option value="{{ $res->id }}">Kamar {{ $res->room->number }} · {{ $res->guest->full_name }}</option>
                            @endforeach
                        </select>
                        <button class="w-full rounded-lg bg-[#14304F] py-2 text-sm text-white">Bebankan ke Folio</button>
                    </form>
                </section>
            @else
                <section class="rounded-xl bg-white border border-slate-200 p-5 text-sm">
                    Pesanan ini sudah ditutup: <strong>{{ \App\Models\RestaurantOrder::STATUS_LABELS[$order->status] }}</strong>
                </section>
            @endif
        </div>
    </div>
@endsection
