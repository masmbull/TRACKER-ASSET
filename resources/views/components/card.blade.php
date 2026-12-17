@props(['title' => null, 'subtitle' => null])
<div {{ $attributes->class(['card reveal']) }}>
    @if($title || $subtitle)
    <div class="mb-4 flex items-center justify-between">
        <div>
            <h3 class="text-[15px] font-bold text-[#17181C] dark:text-white">{{ $title }}</h3>
            @if($subtitle)
                <p class="mt-0.5 text-[12px] text-[#5A5F6B] dark:text-gray-400">{{ $subtitle }}</p>
            @endif
        </div>
    </div>
    @endif
    {{ $slot }}
</div>
