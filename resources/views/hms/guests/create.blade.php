@extends('layouts.hms')

@section('title', 'Tamu Baru')
@section('heading', 'Tamu Baru')

@section('content')
    <form method="POST" action="{{ route('guests.store') }}" class="grid grid-cols-1 md:grid-cols-2 gap-4 rounded-xl border border-slate-200 bg-white p-6">
        @csrf
        @include('hms.guests._fields')
        <div class="md:col-span-2 flex justify-end gap-3">
            <a href="{{ route('guests.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700">Batal</a>
            <button class="rounded-lg bg-[#14304F] px-4 py-2 text-sm text-white hover:bg-[#1d4170]">Simpan Tamu</button>
        </div>
    </form>
@endsection
