@php($company ??= null)
<label class="block">Kode
    <input name="code" required maxlength="20" value="{{ old('code', $company?->code) }}" placeholder="mis. TRV-001" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
</label>
<label class="block">Nama
    <input name="name" required maxlength="150" value="{{ old('name', $company?->name) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
</label>
<label class="block">Jenis
    <select name="type" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        @foreach ($typeLabels as $value => $label)
            <option value="{{ $value }}" @selected(old('type', $company?->type) === $value)>{{ $label }}</option>
        @endforeach
    </select>
</label>
<label class="block">Batas kredit (Rp)
    <input type="number" name="credit_limit" required min="0" step="0.01" value="{{ old('credit_limit', $company?->credit_limit ?? 0) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
</label>
<label class="block">Jangka waktu pembayaran (hari)
    <input type="number" name="payment_terms_days" required min="0" max="365" value="{{ old('payment_terms_days', $company?->payment_terms_days ?? 30) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
</label>
<label class="block">Nama kontak
    <input name="contact_name" maxlength="120" value="{{ old('contact_name', $company?->contact_name) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
</label>
<label class="block">Telepon
    <input name="phone" maxlength="30" value="{{ old('phone', $company?->phone) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
</label>
<label class="block">Email
    <input type="email" name="email" value="{{ old('email', $company?->email) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
</label>
<label class="block">Alamat penagihan
    <textarea name="billing_address" rows="2" maxlength="500" class="mt-1 w-full rounded-lg border-slate-300 text-sm">{{ old('billing_address', $company?->billing_address) }}</textarea>
</label>
