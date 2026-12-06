@extends('layouts.hms')

@section('title', 'Layar Dapur')
@section('heading', 'Layar Dapur & Bar (KOT)')

@section('content')
    <div class="grid gap-6 md:grid-cols-2">
        @foreach ($stationLabels as $station => $label)
            <section class="rounded-2xl bg-white border border-slate-200 p-5">
                <h2 class="font-semibold text-[#14304F] mb-3">{{ $label }}</h2>
                @forelse (($itemsByStation[$station] ?? collect()) as $item)
                    <div class="flex items-center justify-between border-b border-slate-100 py-2 text-sm">
                        <div>
                            <p class="font-medium">{{ $item->quantity }} × {{ $item->item_name }}</p>
                            <p class="text-xs text-slate-500">{{ $item->order->table?->name ?? $item->order->code }} · {{ $itemStatusLabels[$item->kitchen_status] }}</p>
                            @if ($item->notes)<p class="text-xs text-amber-700">{{ $item->notes }}</p>@endif
                        </div>
                        @if ($item->kitchen_status === 'sent')
                            <form method="POST" action="{{ route('kitchen.items.ready', $item) }}">
                                @csrf
                                <button class="rounded-lg bg-emerald-600 px-3 py-1 text-xs text-white">Siap</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-slate-500">Tidak ada pesanan.</p>
                @endforelse
            </section>
        @endforeach
    </div>
@endsection
