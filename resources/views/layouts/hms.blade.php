<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50 text-slate-800 antialiased font-sans">
<div class="min-h-screen flex" x-data="{ open: false }">

    {{-- Sidebar --}}
    <aside class="hidden lg:flex lg:w-64 lg:flex-col bg-[#14304F] text-slate-200 fixed inset-y-0 left-0">
        <div class="h-16 flex items-center px-6 border-b border-white/10">
            <span class="text-white font-semibold tracking-wide">{{ config('hms.hotel_name') }}</span>
        </div>
        <nav class="flex-1 px-3 py-4 space-y-1 text-sm">
            @can('dashboard.view')
                <a href="{{ route('dashboard') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10 {{ request()->routeIs('dashboard') ? 'bg-white/15 text-white' : '' }}">Dashboard</a>
            @endcan
            @canany(['reservations.view', 'guests.view'])
                <p class="px-3 pt-4 pb-1 text-xs uppercase tracking-wider text-slate-400">Front Office</p>
            @endcanany
            @can('reservations.view')
                <a href="{{ route('reservations.index') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10 {{ request()->routeIs('reservations.*') ? 'bg-white/15 text-white' : '' }}">Reservasi</a>
                <a href="{{ route('reservations.calendar') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10 {{ request()->routeIs('reservations.calendar') ? 'bg-white/15 text-white' : '' }}">Kalender Reservasi</a>
            @endcan
            @can('guests.view')
                <a href="{{ route('guests.index') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10 {{ request()->routeIs('guests.*') ? 'bg-white/15 text-white' : '' }}">Tamu</a>
            @endcan
            @can('rooms.view')
                <a href="{{ route('rooms.index') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10 {{ request()->routeIs('rooms.*') ? 'bg-white/15 text-white' : '' }}">Peta Kamar</a>
            @endcan
            @can('tax.view')
                <a href="{{ route('tax.index') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10 {{ request()->routeIs('tax.*') ? 'bg-white/15 text-white' : '' }}">Tarif PBJT</a>
            @endcan
            @can('rates.manage')
                <a href="{{ route('rates.index') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10 {{ request()->routeIs('rates.*') ? 'bg-white/15 text-white' : '' }}">Kalender Tarif</a>
            @endcan
            @can('reports.view')
                <a href="{{ route('revenue.index') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10 {{ request()->routeIs('revenue.*') ? 'bg-white/15 text-white' : '' }}">Laporan Revenue</a>
            @endcan
            @can('inventory.view')
                <a href="{{ route('inventory.index') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10 {{ request()->routeIs('inventory.*') ? 'bg-white/15 text-white' : '' }}">Persediaan</a>
                <a href="{{ route('suppliers.index') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10 {{ request()->routeIs('suppliers.*') ? 'bg-white/15 text-white' : '' }}">Pemasok & Utang</a>
                <a href="{{ route('purchase-orders.index') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10 {{ request()->routeIs('purchase-orders.*') ? 'bg-white/15 text-white' : '' }}">Pesanan Pembelian</a>
            @endcan
            @can('accounting.view')
                <a href="{{ route('accounting.journal') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10 {{ request()->routeIs('accounting.*') ? 'bg-white/15 text-white' : '' }}">Pembukuan</a>
            @endcan
            @canany(['restaurant.view', 'restaurant.kot'])
                <p class="px-3 pt-4 pb-1 text-xs uppercase tracking-wider text-slate-400">Restoran</p>
            @endcanany
            @can('restaurant.view')
                <a href="{{ route('restaurant.index') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10 {{ request()->routeIs('restaurant.*') ? 'bg-white/15 text-white' : '' }}">Meja & Pesanan</a>
            @endcan
            @can('restaurant.kot')
                <a href="{{ route('kitchen.index') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10 {{ request()->routeIs('kitchen.*') ? 'bg-white/15 text-white' : '' }}">Layar Dapur (KOT)</a>
            @endcan
            @can('rooms.view')
                <a href="{{ route('housekeeping.index') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10 {{ request()->routeIs('housekeeping.*') ? 'bg-white/15 text-white' : '' }}">Housekeeping</a>
            @endcan
            @canany(['rfid.view', 'hardware.view'])
                <p class="px-3 pt-4 pb-1 text-xs uppercase tracking-wider text-slate-400">RFID & Perangkat</p>
            @endcanany
            @can('rfid.view')
                <a href="{{ route('rfid.index') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10 {{ request()->routeIs('rfid.index') ? 'bg-white/15 text-white' : '' }}">Kartu RFID</a>
            @endcan
            @can('hardware.view')
                <a href="{{ route('hardware.index') }}" class="block rounded-lg px-3 py-2 hover:bg-white/10 {{ request()->routeIs('hardware.*') ? 'bg-white/15 text-white' : '' }}">Perangkat Keras</a>
            @endcan
        </nav>
        <div class="px-6 py-3 text-xs text-slate-400 border-t border-white/10">
            Zona waktu: Asia/Jakarta
        </div>
    </aside>

    {{-- Konten utama --}}
    <div class="flex-1 lg:ml-64 flex flex-col min-w-0">
        <header class="h-16 bg-white border-b border-slate-200 flex items-center justify-between px-6 sticky top-0 z-10">
            <h1 class="text-lg font-semibold text-[#14304F]">@yield('heading', 'Dashboard')</h1>
            <div class="flex items-center gap-4 text-sm">
                <span class="text-slate-500 hidden sm:inline">{{ auth()->user()->name }}</span>
                <a href="{{ route('profile.edit') }}" class="text-slate-600 hover:text-[#14304F]">Profil</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="rounded-lg bg-[#14304F] px-3 py-1.5 text-white hover:bg-[#1d4170]">Keluar</button>
                </form>
            </div>
        </header>

        <main class="flex-1 p-6 space-y-6">
            @if (session('success'))
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>
            @endif
            @if (session('warning'))
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">{{ session('warning') }}</div>
            @endif
            @if (session('error'))
                <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                    <p class="font-medium">Periksa kembali isian Anda:</p>
                    <ul class="mt-1 list-disc pl-5">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>

        <footer class="px-6 py-4 text-xs text-slate-400 border-t border-slate-200">
            Hotel Management System · Data tersimpan di PostgreSQL · Angka simulasi selalu ditandai [SIMULASI]
        </footer>
    </div>
</div>
</body>
</html>
