@props(['paginator'])
@if($paginator->hasPages())
<nav aria-label="Pagination" class="flex items-center justify-between gap-2 border-t border-gray-200 px-3 py-3 dark:border-gray-800">
    @if($paginator->onFirstPage())
        <span class="inline-flex h-8 cursor-not-allowed items-center gap-1 rounded border border-gray-200 px-2.5 text-theme-xs font-semibold text-gray-300 dark:border-gray-700 dark:text-gray-600">
            <x-icon name="chevron-left" class="h-4 w-4" />
            Prev
        </span>
    @else
        <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="inline-flex h-8 items-center gap-1 rounded border border-gray-200 px-2.5 text-theme-xs font-semibold text-gray-700 hover:bg-gray-50 hover:text-brand-700 transition-colors dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800 dark:hover:text-brand-400">
            <x-icon name="chevron-left" class="h-4 w-4" />
            Prev
        </a>
    @endif

    <span class="text-theme-xs font-semibold text-gray-500 dark:text-gray-400">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>

    @if($paginator->hasMorePages())
        <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="inline-flex h-8 items-center gap-1 rounded border border-gray-200 px-2.5 text-theme-xs font-semibold text-gray-700 hover:bg-gray-50 hover:text-brand-700 transition-colors dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800 dark:hover:text-brand-400">
            Next
            <x-icon name="chevron-right" class="h-4 w-4" />
        </a>
    @else
        <span class="inline-flex h-8 cursor-not-allowed items-center gap-1 rounded border border-gray-200 px-2.5 text-theme-xs font-semibold text-gray-300 dark:border-gray-800 dark:text-gray-600">
            Next
            <x-icon name="chevron-right" class="h-4 w-4" />
        </span>
    @endif
</nav>
@endif
