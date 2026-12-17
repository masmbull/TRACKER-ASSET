@props(['variant' => 'gray', 'dot' => false, 'size' => 'default'])
@php
$colors = [
    'brand'   => 'bg-[#EFF4FF] text-[#264CA0] border border-[#BFD3FD] dark:bg-brand-500/15 dark:text-brand-300 dark:border-brand-500/30',
    'success' => 'bg-[#ECFDF3] text-[#067647] border border-[#ABEFC6] dark:bg-success-500/15 dark:text-success-400 dark:border-success-500/30',
    'error'   => 'bg-[#FEF3F2] text-[#B42318] border border-[#FECDCA] dark:bg-error-500/15 dark:text-error-400 dark:border-error-500/30',
    'warning' => 'bg-[#FFFAEB] text-[#B54708] border border-[#FEDF89] dark:bg-warning-500/15 dark:text-warning-400 dark:border-warning-500/30',
    'orange'  => 'bg-[#FFF6ED] text-[#C2410C] border border-[#FDDCAB] dark:bg-orange-500/15 dark:text-orange-400 dark:border-orange-500/30',
    'danger'  => 'bg-[#FEF3F2] text-[#B42318] border border-[#FECDCA] dark:bg-error-500/15 dark:text-error-400 dark:border-error-500/30',
    'gray'    => 'bg-[#F1F2F4] text-[#5A5F6B] border border-[#E3E4E9] dark:bg-gray-700/60 dark:text-gray-300 dark:border-gray-700',
];
@endphp
<span {{ $attributes->class(['badge inline-flex items-center gap-1 rounded-[3px] px-2 py-0.5 text-[11px] font-semibold uppercase tracking-[0.4px]', $colors[$variant] ?? $colors['gray']]) }}>
    @if($dot)<span class="h-1.5 w-1.5 rounded-full bg-current opacity-80"></span>@endif
    {{ $slot }}
</span>
