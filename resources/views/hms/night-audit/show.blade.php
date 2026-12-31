@extends('layouts.hms')

@section('title', 'Laporan Harian '.$closing->business_date->format('d-m-Y'))
@section('heading', 'Laporan Harian · '.$closing->business_date->format('d-m-Y'))

@section('content')
    <p class="text-sm text-slate-600">
        <a href="{{ route('night-audit.index') }}" class="text-[#14304F] underline">Kembali ke Night Audit</a>
        · Ditutup oleh {{ $closing->closer->name }} pada {{ $closing->created_at->timezone('Asia/Jakarta')->format('d-m-Y H:i') }}
    </p>
    @include('hms.night-audit._summary', ['summary' => $closing->summary])
    @if ($closing->notes)
        <section class="rounded-xl border border-slate-200 bg-white p-5 text-sm"><h3 class="font-semibold text-slate-700">Catatan petugas</h3><p class="mt-2 whitespace-pre-line">{{ $closing->notes }}</p></section>
    @endif
@endsection
