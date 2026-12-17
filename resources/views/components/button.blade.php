@props(['variant' => 'primary', 'size' => 'md', 'href' => null, 'type' => 'button', 'loading' => false])
@php
$variants = [
    'primary'   => 'bg-[#4276E0] text-white hover:bg-[#2F5FC4] focus-visible:ring-[#4276E0]/30',
    'secondary' => 'border border-[#E3E4E9] bg-white text-[#17181C] hover:border-[#BFD3FD] hover:bg-[#EEF4FD] hover:text-[#264CA0] dark:border-[#344054] dark:bg-[#1D2939] dark:text-gray-200 dark:hover:border-brand-500/40 dark:hover:bg-brand-500/10 dark:hover:text-brand-300',
    'danger'    => 'bg-[#B42318] text-white hover:bg-[#991B1B] focus-visible:ring-error-500/30',
    'success'   => 'bg-[#039855] text-white hover:bg-[#027a48] focus-visible:ring-success-500/30',
    'warning'   => 'bg-[#DC6803] text-white hover:bg-[#B54708] focus-visible:ring-warning-500/30',
    'ghost'     => 'bg-transparent text-[#5A5F6B] hover:bg-[#F1F2F4] hover:text-[#17181C] dark:hover:bg-white/5 dark:hover:text-gray-200',
];
$sizes = [
    'xs' => 'px-2.5 py-1 text-[11px] min-h-[28px]',
    'sm' => 'px-3 py-1.5 text-[12px] min-h-[32px]',
    'md' => 'px-4 py-2 text-[13px] min-h-[36px]',
    'lg' => 'px-5 py-2.5 text-[13px] min-h-[40px]',
];
$base = 'inline-flex items-center justify-center gap-2 rounded-[4px] font-bold leading-tight transition-colors disabled:pointer-events-none disabled:opacity-60 focus-visible:outline-none focus-visible:ring-3';
@endphp
@if($href)
<a href="{{ $href }}" {{ $attributes->class([$base, $variants[$variant] ?? $variants['primary'], $sizes[$size] ?? $sizes['md']]) }}>
    {{ $slot }}
</a>
@else
<button type="{{ $type }}" {{ $attributes->class([$base, $variants[$variant] ?? $variants['primary'], $sizes[$size] ?? $sizes['md']]) }}>
    {{ $slot }}
</button>
@endif
