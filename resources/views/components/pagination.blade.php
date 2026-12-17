@props(['paginator'])
@if($paginator->hasPages())
<div class="flex flex-wrap items-center justify-between gap-3 py-4 px-1">
    <p class="text-[12px] text-[#5A5F6B] dark:text-gray-400">
        Showing {{ number_format($paginator->firstItem()) }}–{{ number_format($paginator->lastItem()) }} of {{ number_format($paginator->total()) }} results
    </p>
    <div class="flex items-center gap-1">
        {{-- Prev --}}
        @if($paginator->onFirstPage())
            <span class="inline-grid h-7 w-7 place-items-center rounded-[3px] border border-[#E3E4E9] text-[#D0D5DD] cursor-not-allowed dark:border-[#344054] dark:text-gray-600">
                <x-icon name="chevron-left" class="h-3.5 w-3.5" />
            </span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}"
               class="inline-grid h-7 w-7 place-items-center rounded-[3px] border border-[#E3E4E9] text-[#5A5F6B] transition hover:border-[#BFD3FD] hover:bg-[#EEF4FD] hover:text-[#264CA0] dark:border-[#344054] dark:text-gray-400 dark:hover:border-brand-500/40 dark:hover:bg-brand-500/10 dark:hover:text-brand-300">
                <x-icon name="chevron-left" class="h-3.5 w-3.5" />
            </a>
        @endif

        {{-- Page numbers --}}
        @foreach($elements as $element)
            @if(is_string($element))
                <span class="inline-grid h-7 min-w-[28px] place-items-center text-[12px] text-[#98A2B3]">{{ $element }}</span>
            @endif
            @if(is_array($element))
                @foreach($element as $page => $url)
                    @if($page == $paginator->currentPage())
                        <span class="inline-grid h-7 min-w-[28px] place-items-center rounded-[3px] bg-[#4276E0] px-1 text-[12px] font-bold text-white">{{ $page }}</span>
                    @else
                        <a href="{{ $url }}"
                           class="inline-grid h-7 min-w-[28px] place-items-center rounded-[3px] border border-[#E3E4E9] px-1 text-[12px] text-[#5A5F6B] transition hover:border-[#BFD3FD] hover:bg-[#EEF4FD] hover:text-[#264CA0] dark:border-[#344054] dark:text-gray-400 dark:hover:border-brand-500/40 dark:hover:bg-brand-500/10 dark:hover:text-brand-300">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach

        {{-- Next --}}
        @if($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}"
               class="inline-grid h-7 w-7 place-items-center rounded-[3px] border border-[#E3E4E9] text-[#5A5F6B] transition hover:border-[#BFD3FD] hover:bg-[#EEF4FD] hover:text-[#264CA0] dark:border-[#344054] dark:text-gray-400 dark:hover:border-brand-500/40 dark:hover:bg-brand-500/10 dark:hover:text-brand-300">
                <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            </a>
        @else
            <span class="inline-grid h-7 w-7 place-items-center rounded-[3px] border border-[#E3E4E9] text-[#D0D5DD] cursor-not-allowed dark:border-[#344054] dark:text-gray-600">
                <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            </span>
        @endif
    </div>
</div>
@endif
