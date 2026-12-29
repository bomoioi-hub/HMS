@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'border-slate-300 focus:border-[#14304F] focus:ring-[#14304F] rounded-lg']) }}>
