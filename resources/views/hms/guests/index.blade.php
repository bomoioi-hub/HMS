@extends('layouts.hms')

@section('title', 'Tamu')
@section('heading', 'Data Tamu')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <form method="GET" class="flex gap-2">
            <input type="search" name="q" value="{{ $search }}" placeholder="Cari nama, email, atau telepon"
                   class="w-72 rounded-lg border-slate-300 text-sm">
            <button class="rounded-lg bg-slate-700 px-3 py-2 text-sm text-white hover:bg-slate-800">Cari</button>
        </form>
        @can('guests.manage')
            <a href="{{ route('guests.create') }}" class="rounded-lg bg-[#14304F] px-4 py-2 text-sm text-white hover:bg-[#1d4170]">Tamu Baru</a>
        @endcan
    </div>

    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Nama</th>
                    <th class="px-4 py-3">Kontak</th>
                    <th class="px-4 py-3">Kebangsaan</th>
                    <th class="px-4 py-3">Perusahaan</th>
                    <th class="px-4 py-3">Kategori</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($guests as $guest)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3 font-medium"><a href="{{ route('guests.show', $guest) }}" class="text-[#14304F] underline">{{ $guest->full_name }}</a></td>
                        <td class="px-4 py-3 text-slate-600">{{ $guest->phone ?? '—' }}<br><span class="text-xs">{{ $guest->email }}</span></td>
                        <td class="px-4 py-3 text-slate-600">{{ $guest->nationality ?? '—' }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $guest->corporate_name ?? '—' }}</td>
                        <td class="px-4 py-3">
                            @if ($guest->is_vip)
                                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-800">VIP</span>
                            @else
                                <span class="text-slate-500">Reguler</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-slate-500">Belum ada data tamu.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $guests->links() }}
@endsection
