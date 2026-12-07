@extends('layouts.hms')

@section('title', 'Profil Hotel')
@section('heading', 'Profil Hotel')

@section('content')
    <div class="max-w-xl rounded-xl border border-slate-200 bg-white p-6">
        <p class="text-sm text-slate-500 mb-5">Nama dan logo ini tampil di menu samping dan di halaman masuk.</p>

        <form method="POST" action="{{ route('settings.hotel.update') }}" enctype="multipart/form-data" class="space-y-5">
            @csrf
            @method('PUT')

            <label class="block">
                <span class="text-sm font-medium text-slate-700">Nama hotel</span>
                <input type="text" name="name" required maxlength="100" value="{{ old('name', $profile->name) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
            </label>

            <div>
                <span class="text-sm font-medium text-slate-700">Logo</span>
                @if ($profile->hasLogo())
                    <div class="mt-2 flex items-center gap-3">
                        <img src="{{ route('hotel.logo') }}" alt="Logo hotel" class="h-12 w-auto rounded border border-slate-200 bg-white p-1">
                        <span class="text-xs text-slate-500">Logo saat ini. Unggah berkas baru untuk menggantinya.</span>
                    </div>
                @else
                    <p class="mt-1 text-xs text-slate-500">Belum ada logo. Nama hotel ditampilkan sebagai teks.</p>
                @endif
                <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" class="mt-2 block w-full text-sm text-slate-600">
                <p class="mt-1 text-xs text-slate-400">PNG, JPG, atau WebP, maksimal 512 KB.</p>
            </div>

            <div class="flex justify-end">
                <button class="rounded-lg bg-[#14304F] px-5 py-2 text-sm text-white hover:bg-[#1d4170]">Simpan</button>
            </div>
        </form>
    </div>
@endsection
