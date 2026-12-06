@extends('layouts.hms')

@section('title', 'Tamu Baru')
@section('heading', 'Tamu Baru')

@section('content')
    <form method="POST" action="{{ route('guests.store') }}" class="grid grid-cols-1 md:grid-cols-2 gap-4 rounded-2xl border border-slate-200 bg-white p-6">
        @csrf
        <label class="block md:col-span-2">
            <span class="text-sm font-medium text-slate-700">Nama lengkap</span>
            <input name="full_name" value="{{ old('full_name') }}" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Jenis identitas</span>
            <select name="id_type" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                <option value="">—</option>
                @foreach (['KTP', 'Paspor', 'SIM', 'Lainnya'] as $type)
                    <option value="{{ $type }}" @selected(old('id_type') === $type)>{{ $type }}</option>
                @endforeach
            </select>
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Nomor identitas <span class="text-xs text-slate-500">(dienkripsi)</span></span>
            <input name="id_number" value="{{ old('id_number') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Telepon</span>
            <input name="phone" value="{{ old('phone') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Email</span>
            <input type="email" name="email" value="{{ old('email') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Kebangsaan</span>
            <input name="nationality" value="{{ old('nationality') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Perusahaan (tamu korporat)</span>
            <input name="corporate_name" value="{{ old('corporate_name') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        </label>
        <label class="block md:col-span-2">
            <span class="text-sm font-medium text-slate-700">Alamat</span>
            <textarea name="address" rows="2" class="mt-1 w-full rounded-lg border-slate-300 text-sm">{{ old('address') }}</textarea>
        </label>
        <label class="flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" name="is_vip" value="1" @checked(old('is_vip')) class="rounded border-slate-300"> Tamu VIP
        </label>
        <label class="block md:col-span-2">
            <span class="text-sm font-medium text-slate-700">Catatan</span>
            <textarea name="notes" rows="2" class="mt-1 w-full rounded-lg border-slate-300 text-sm">{{ old('notes') }}</textarea>
        </label>
        <div class="md:col-span-2 flex justify-end gap-3">
            <a href="{{ route('guests.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700">Batal</a>
            <button class="rounded-lg bg-[#14304F] px-4 py-2 text-sm text-white hover:bg-[#1d4170]">Simpan Tamu</button>
        </div>
    </form>
@endsection
