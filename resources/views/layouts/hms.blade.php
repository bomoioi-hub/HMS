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
    <div x-show="open" x-cloak x-transition.opacity class="fixed inset-0 z-20 bg-slate-900/30 lg:hidden" @click="open = false"></div>

    {{-- Sidebar: laci di layar kecil, tetap di kiri pada layar besar --}}
    <aside class="flex lg:w-60 lg:flex-col bg-white border-r border-slate-200 text-slate-600 fixed inset-y-0 left-0 z-30 w-60 transition-transform duration-200 lg:translate-x-0"
           :class="open ? 'translate-x-0' : '-translate-x-full'"
           @keydown.escape.window="open = false">
        <div class="h-14 flex items-center px-5">
            @php($hotelProfile = \App\Models\HotelProfile::current())
            @if ($hotelProfile->hasLogo())
                <img src="{{ route('hotel.logo') }}" alt="{{ $hotelProfile->name }}" class="h-8 w-auto">
            @else
                <span class="text-[#14304F] font-semibold tracking-tight">{{ $hotelProfile->name }}</span>
            @endif
        </div>
        <nav class="flex-1 px-3 py-4 space-y-1 text-sm" @click="open = false">
            @can('dashboard.view')
                <a href="{{ route('dashboard') }}" class="block rounded-md px-3 py-1.5 text-[13px] hover:bg-slate-100 hover:text-slate-900 {{ request()->routeIs('dashboard') ? 'bg-slate-100 font-medium text-[#14304F]' : '' }}">Dashboard</a>
            @endcan
            @canany(['reservations.view', 'guests.view'])
                <p class="px-3 pt-5 pb-1 text-[11px] uppercase tracking-widest text-slate-400">Front Office</p>
            @endcanany
            @can('reservations.view')
                <a href="{{ route('reservations.index') }}" class="block rounded-md px-3 py-1.5 text-[13px] hover:bg-slate-100 hover:text-slate-900 {{ request()->routeIs('reservations.*') && ! request()->routeIs('reservations.calendar') ? 'bg-slate-100 font-medium text-[#14304F]' : '' }}">Reservasi</a>
                <a href="{{ route('reservations.calendar') }}" class="block rounded-md px-3 py-1.5 text-[13px] hover:bg-slate-100 hover:text-slate-900 {{ request()->routeIs('reservations.calendar') ? 'bg-slate-100 font-medium text-[#14304F]' : '' }}">Kalender Reservasi</a>
            @endcan
            @can('guests.view')
                <a href="{{ route('guests.index') }}" class="block rounded-md px-3 py-1.5 text-[13px] hover:bg-slate-100 hover:text-slate-900 {{ request()->routeIs('guests.*') ? 'bg-slate-100 font-medium text-[#14304F]' : '' }}">Tamu</a>
            @endcan
            @can('rooms.view')
                <a href="{{ route('rooms.index') }}" class="block rounded-md px-3 py-1.5 text-[13px] hover:bg-slate-100 hover:text-slate-900 {{ request()->routeIs('rooms.*') ? 'bg-slate-100 font-medium text-[#14304F]' : '' }}">Peta Kamar</a>
            @endcan
            @can('nightaudit.view')
                <a href="{{ route('night-audit.index') }}" class="block rounded-md px-3 py-1.5 text-[13px] hover:bg-slate-100 hover:text-slate-900 {{ request()->routeIs('night-audit.*') ? 'bg-slate-100 font-medium text-[#14304F]' : '' }}">Night Audit</a>
            @endcan
            @can('tax.view')
                <a href="{{ route('tax.index') }}" class="block rounded-md px-3 py-1.5 text-[13px] hover:bg-slate-100 hover:text-slate-900 {{ request()->routeIs('tax.*') ? 'bg-slate-100 font-medium text-[#14304F]' : '' }}">Tarif PBJT</a>
            @endcan
            @can('rates.manage')
                <a href="{{ route('rates.index') }}" class="block rounded-md px-3 py-1.5 text-[13px] hover:bg-slate-100 hover:text-slate-900 {{ request()->routeIs('rates.*') ? 'bg-slate-100 font-medium text-[#14304F]' : '' }}">Kalender Tarif</a>
            @endcan
            @can('reports.view')
                <a href="{{ route('revenue.index') }}" class="block rounded-md px-3 py-1.5 text-[13px] hover:bg-slate-100 hover:text-slate-900 {{ request()->routeIs('revenue.*') ? 'bg-slate-100 font-medium text-[#14304F]' : '' }}">Laporan Revenue</a>
            @endcan
            @can('inventory.view')
                <a href="{{ route('inventory.index') }}" class="block rounded-md px-3 py-1.5 text-[13px] hover:bg-slate-100 hover:text-slate-900 {{ request()->routeIs('inventory.*') ? 'bg-slate-100 font-medium text-[#14304F]' : '' }}">Persediaan</a>
                <a href="{{ route('suppliers.index') }}" class="block rounded-md px-3 py-1.5 text-[13px] hover:bg-slate-100 hover:text-slate-900 {{ request()->routeIs('suppliers.*') ? 'bg-slate-100 font-medium text-[#14304F]' : '' }}">Pemasok & Utang</a>
                <a href="{{ route('purchase-orders.index') }}" class="block rounded-md px-3 py-1.5 text-[13px] hover:bg-slate-100 hover:text-slate-900 {{ request()->routeIs('purchase-orders.*') ? 'bg-slate-100 font-medium text-[#14304F]' : '' }}">Pesanan Pembelian</a>
            @endcan
            @can('cityledger.view')
                <a href="{{ route('city-ledger.index') }}" class="block rounded-md px-3 py-1.5 text-[13px] hover:bg-slate-100 hover:text-slate-900 {{ request()->routeIs('city-ledger.*') ? 'bg-slate-100 font-medium text-[#14304F]' : '' }}">City Ledger</a>
            @endcan
            @can('accounting.view')
                <a href="{{ route('accounting.journal') }}" class="block rounded-md px-3 py-1.5 text-[13px] hover:bg-slate-100 hover:text-slate-900 {{ request()->routeIs('accounting.*') ? 'bg-slate-100 font-medium text-[#14304F]' : '' }}">Pembukuan</a>
            @endcan
            @canany(['restaurant.view', 'restaurant.kot'])
                <p class="px-3 pt-5 pb-1 text-[11px] uppercase tracking-widest text-slate-400">Restoran</p>
            @endcanany
            @can('restaurant.view')
                <a href="{{ route('restaurant.index') }}" class="block rounded-md px-3 py-1.5 text-[13px] hover:bg-slate-100 hover:text-slate-900 {{ request()->routeIs('restaurant.*') ? 'bg-slate-100 font-medium text-[#14304F]' : '' }}">Meja & Pesanan</a>
            @endcan
            @can('restaurant.kot')
                <a href="{{ route('kitchen.index') }}" class="block rounded-md px-3 py-1.5 text-[13px] hover:bg-slate-100 hover:text-slate-900 {{ request()->routeIs('kitchen.*') ? 'bg-slate-100 font-medium text-[#14304F]' : '' }}">Layar Dapur (KOT)</a>
            @endcan
            @can('rooms.view')
                <a href="{{ route('housekeeping.index') }}" class="block rounded-md px-3 py-1.5 text-[13px] hover:bg-slate-100 hover:text-slate-900 {{ request()->routeIs('housekeeping.*') ? 'bg-slate-100 font-medium text-[#14304F]' : '' }}">Housekeeping</a>
            @endcan
            @canany(['rfid.view', 'hardware.view'])
                <p class="px-3 pt-5 pb-1 text-[11px] uppercase tracking-widest text-slate-400">RFID & Perangkat</p>
            @endcanany
            @can('rfid.view')
                <a href="{{ route('rfid.index') }}" class="block rounded-md px-3 py-1.5 text-[13px] hover:bg-slate-100 hover:text-slate-900 {{ request()->routeIs('rfid.index') ? 'bg-slate-100 font-medium text-[#14304F]' : '' }}">Kartu RFID</a>
            @endcan
            @can('hardware.view')
                <a href="{{ route('hardware.index') }}" class="block rounded-md px-3 py-1.5 text-[13px] hover:bg-slate-100 hover:text-slate-900 {{ request()->routeIs('hardware.*') ? 'bg-slate-100 font-medium text-[#14304F]' : '' }}">Perangkat Keras</a>
            @endcan
            @can('settings.manage')
                <p class="px-3 pt-5 pb-1 text-[11px] uppercase tracking-widest text-slate-400">Pengaturan</p>
                <a href="{{ route('settings.hotel.edit') }}" class="block rounded-md px-3 py-1.5 text-[13px] hover:bg-slate-100 hover:text-slate-900 {{ request()->routeIs('settings.*') ? 'bg-slate-100 font-medium text-[#14304F]' : '' }}">Profil Hotel</a>
            @endcan
        </nav>
        <div class="px-5 py-3 text-xs text-slate-400 border-t border-slate-100">
            Zona waktu: Asia/Jakarta
        </div>
    </aside>

    {{-- Konten utama --}}
    <div class="flex-1 lg:ml-60 flex flex-col min-w-0">
        <header class="h-14 bg-white/80 backdrop-blur border-b border-slate-100 flex items-center justify-between px-4 sm:px-6 sticky top-0 z-10">
            <div class="flex items-center gap-3">
                <button type="button" class="lg:hidden -ml-1 p-1.5 rounded-md text-slate-500 hover:bg-slate-100" @click="open = ! open" aria-label="Buka menu" :aria-expanded="open.toString()">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                </button>
                <h1 class="text-base font-medium text-slate-800">@yield('heading', 'Dashboard')</h1>
            </div>
            <div class="flex items-center gap-5 text-sm">
                <span class="text-slate-400 hidden sm:inline">{{ auth()->user()->name }}</span>
                <a href="{{ route('profile.edit') }}" class="text-slate-500 hover:text-slate-900">Profil</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="text-slate-500 hover:text-rose-700">Keluar</button>
                </form>
            </div>
        </header>

        <main class="flex-1 w-full max-w-7xl mx-auto px-4 sm:px-6 py-8 space-y-6">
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

        <footer class="px-6 py-5 text-[11px] text-slate-400">
            Hotel Management System · Data tersimpan di PostgreSQL · Angka simulasi selalu ditandai [SIMULASI]
        </footer>
    </div>
</div>
</body>
</html>
