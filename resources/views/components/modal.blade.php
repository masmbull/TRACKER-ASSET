@props(['id' => 'modal', 'title' => '', 'maxWidth' => 'md'])

{{--
    Teleported to <body> on purpose: `position:fixed` is relative to the viewport
    only when no ancestor has a transform. Cards carry the `.reveal` animation which
    leaves a transform on the element, so a modal inside a card centres on the card
    instead of the screen. Teleporting to <body> fixes this without changing Alpine scope.
--}}
<div x-data="{ open: false }"
     x-on:open-modal.window="$event.detail === '{{ $id }}' ? open = true : null"
     x-on:close-modal.window="$event.detail === '{{ $id }}' ? open = false : null"
     x-on:keydown.escape.window="open = false"
     x-effect="document.body.style.overflow = open ? 'hidden' : ''">
    <template x-teleport="body">
        <div x-show="open" x-cloak class="modal-overlay fixed inset-0 z-[9998] overflow-y-auto" style="z-index:9998 !important;">
            {{-- Backdrop --}}
            <div x-show="open"
                 x-transition:enter="transition ease-out duration-150"
                 x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                 x-transition:leave="transition ease-in duration-100"
                 x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                 class="modal-backdrop fixed inset-0" x-on:click="open = false"></div>

            {{-- Dialog --}}
            <div class="flex min-h-full items-center justify-center p-4">
                <div x-show="open" x-cloak style="z-index:9998 !important;"
                     x-transition:enter="transition ease-[cubic-bezier(0.22,1.36,0.36,1)] duration-200"
                     x-transition:enter-start="opacity-0 scale-95 translate-y-2" x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                     x-transition:leave="transition ease-in duration-150"
                     x-transition:leave-start="opacity-100 scale-100 translate-y-0" x-transition:leave-end="opacity-0 scale-95 translate-y-1"
                     @class([
                         'modal modal-panel modal-dialog relative z-[9998] w-full',
                         'max-w-sm'  => $maxWidth === 'sm',
                         'max-w-md'  => $maxWidth === 'md',
                         'max-w-lg'  => $maxWidth === 'lg',
                         'max-w-xl'  => $maxWidth === 'xl',
                         'max-w-2xl' => $maxWidth === '2xl',
                         'max-w-3xl' => $maxWidth === '3xl',
                         'max-w-5xl' => $maxWidth === '5xl',
                         'h-[calc(100vh-2rem)] max-w-[min(1600px,calc(100vw-2rem))] flex flex-col' => $maxWidth === 'full',
                     ])
                     role="dialog" aria-modal="true" @if($title) aria-labelledby="modal-title-{{ $id }}" @endif>

                    @if($title)
                        <div class="modal-header flex items-center justify-between px-6 py-4 {{ $maxWidth === 'full' ? 'shrink-0' : '' }}">
                            <h3 id="modal-title-{{ $id }}" class="text-[15px] font-bold text-[#17181C] dark:text-white">{{ $title }}</h3>
                            <button type="button" aria-label="Close dialog" @click="open = false"
                                    class="modal-close inline-grid h-8 w-8 place-items-center rounded-[3px] text-[#98A2B3] transition hover:bg-[#F1F2F4] hover:text-[#17181C] dark:hover:bg-white/5 dark:hover:text-gray-200">
                                <x-icon name="close" class="h-4 w-4" />
                            </button>
                        </div>
                    @endif

                    <div class="modal-body px-6 py-4 {{ $maxWidth === 'full' ? 'min-h-0 flex-1 overflow-y-auto' : '' }}">{{ $slot }}</div>

                    @if(isset($footer))
                        <div class="modal-footer border-t border-[#E3E4E9] px-6 py-4 flex justify-end gap-3 dark:border-[#344054] {{ $maxWidth === 'full' ? 'shrink-0' : '' }}">{{ $footer }}</div>
                    @endif
                </div>
            </div>
        </div>
    </template>
</div>
