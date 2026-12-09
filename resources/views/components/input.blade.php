@props(['type' => 'text', 'label' => null, 'error' => null, 'hint' => null])
@php
    // The control's own name is what the validator keys on, so the component
    // can find its error without every form remembering to pass :error.
    $fieldId = $attributes->get('id') ?? $attributes->get('name');
    $error = $error ?? (isset($errors) && $fieldId ? ($errors->first($fieldId) ?: null) : null);
    // Class is rendered last, after the attribute bag, so the markup reads
    // type -> id -> name -> ... -> class like a hand-written input.
    $classes = [
        'w-full min-h-[36px] rounded-[4px] border border-[#D5D7DD] bg-white px-3 py-2 text-[13px] text-[#17181C] placeholder:text-[#98A2B3] transition focus:border-[#4276E0] focus:ring-3 focus:ring-[#4276E0]/15 focus:outline-none dark:border-[#475467] dark:bg-[#182230] dark:text-white dark:placeholder:text-gray-500',
        'border-error-400 focus:border-error-500 focus:ring-error-500/15' => $error !== null,
        $attributes->get('class'),
    ];
@endphp
<div>
    @if($label)
        <label for="{{ $fieldId }}" class="mb-1.5 block text-[12px] font-bold text-[#17181C] dark:text-gray-200">{{ $label }}</label>
    @endif
    <input @if($fieldId && ! $attributes->has('id')) id="{{ $fieldId }}" @endif type="{{ $type }}" {{ $attributes->except('class') }} @class($classes) />
    @if($error)
        <p class="mt-1 text-[12px] text-[#B42318]">{{ $error }}</p>
    @elseif($hint)
        <p class="mt-1 text-[12px] text-[#98A2B3]">{{ $hint }}</p>
    @endif
</div>
