@extends('layouts.hms')

@section('title', 'Inspeksi Kamar')
@section('heading', 'Inspeksi Kamar '.$task->room->number)

@section('content')
    <section class="max-w-2xl rounded-2xl bg-white border border-slate-200 p-6">
        <p class="text-sm text-slate-600 mb-4">
            Dibersihkan oleh {{ $task->assignee?->name ?? 'staf tidak diketahui' }}.
            Setiap inspeksi wajib disertai foto kamar. Temuan yang gagal wajib dicatat.
        </p>

        @if ($errors->any())
            <div class="mb-4 rounded-lg bg-rose-50 border border-rose-200 p-3 text-sm text-rose-800">
                @foreach ($errors->all() as $message)
                    <p>{{ $message }}</p>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('housekeeping.inspect.store', $task) }}" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <fieldset class="space-y-2 text-sm">
                <legend class="font-medium mb-1">Hasil inspeksi</legend>
                <label class="flex items-center gap-2"><input type="radio" name="result" value="passed" required> Lolos, siap diajukan untuk persetujuan</label>
                <label class="flex items-center gap-2"><input type="radio" name="result" value="failed"> Gagal, dikembalikan untuk dibersihkan ulang</label>
            </fieldset>

            <div>
                <label for="remarks" class="block text-sm font-medium mb-1">Catatan temuan</label>
                <textarea id="remarks" name="remarks" rows="3" maxlength="1000" class="w-full rounded-lg border-slate-300 text-sm">{{ old('remarks') }}</textarea>
            </div>

            <div>
                <label for="photos" class="block text-sm font-medium mb-1">Foto kamar (JPG, PNG, atau WebP, maks. 5 MB per foto, 1 sampai 10 foto)</label>
                <input id="photos" type="file" name="photos[]" multiple required accept="image/jpeg,image/png,image/webp" class="text-sm">
            </div>

            <button class="rounded-lg bg-[#14304F] px-4 py-2 text-sm text-white">Simpan Hasil Inspeksi</button>
        </form>
    </section>
@endsection
