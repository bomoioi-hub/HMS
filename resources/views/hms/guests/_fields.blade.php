@php($guest ??= null)
        <label class="block md:col-span-2">
            <span class="text-sm font-medium text-slate-700">Nama lengkap</span>
            <input name="full_name" value="{{ old('full_name', $guest?->full_name) }}" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Jenis identitas</span>
            <select name="id_type" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                <option value="">—</option>
                @foreach (['KTP', 'Paspor', 'SIM', 'Lainnya'] as $type)
                    <option value="{{ $type }}" @selected(old('id_type', $guest?->id_type) === $type)>{{ $type }}</option>
                @endforeach
            </select>
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Nomor identitas <span class="text-xs text-slate-500">(dienkripsi)</span></span>
            <input name="id_number" value="{{ old('id_number', $guest?->id_number) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Telepon</span>
            <input name="phone" value="{{ old('phone', $guest?->phone) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Email</span>
            <input type="email" name="email" value="{{ old('email', $guest?->email) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Kebangsaan</span>
            <input name="nationality" value="{{ old('nationality', $guest?->nationality) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-700">Perusahaan (tamu korporat)</span>
            <input name="corporate_name" value="{{ old('corporate_name', $guest?->corporate_name) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        </label>
        <label class="block md:col-span-2">
            <span class="text-sm font-medium text-slate-700">Alamat</span>
            <textarea name="address" rows="2" class="mt-1 w-full rounded-lg border-slate-300 text-sm">{{ old('address', $guest?->address) }}</textarea>
        </label>
        <label class="flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" name="is_vip" value="1" @checked(old('is_vip', $guest?->is_vip)) class="rounded border-slate-300"> Tamu VIP
        </label>
        <label class="block md:col-span-2">
            <span class="text-sm font-medium text-slate-700">Catatan</span>
            <textarea name="notes" rows="2" class="mt-1 w-full rounded-lg border-slate-300 text-sm">{{ old('notes', $guest?->notes) }}</textarea>
        </label>
