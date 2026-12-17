@props(['label' => null, 'error' => null, 'placeholder' => null])
@php
    // Same auto-detection as x-input: the field's name is the validator key.
    $fieldId = $attributes->get('id') ?? $attributes->get('name');
    $error = $error ?? (isset($errors) && $fieldId ? ($errors->first($fieldId) ?: null) : null);
    $classes = [
        'w-full min-h-[36px] rounded-[4px] border border-[#D5D7DD] bg-white px-3 py-2 text-[13px] text-[#17181C] transition focus:border-[#4276E0] focus:ring-3 focus:ring-[#4276E0]/15 focus:outline-none dark:border-[#475467] dark:bg-[#182230] dark:text-white',
        'border-error-400 focus:border-error-500 focus:ring-error-500/15' => $error !== null,
        $attributes->get('class'),
    ];
@endphp
<div>
    @if($label)
        <label for="{{ $fieldId }}" class="mb-1.5 block text-[12px] font-bold text-[#17181C] dark:text-gray-200">{{ $label }}</label>
    @endif
    <select @if($fieldId && ! $attributes->has('id')) id="{{ $fieldId }}" @endif {{ $attributes->except('class') }} @class($classes)>
        @if($placeholder)<option value="">{{ $placeholder }}</option>@endif
        {{ $slot }}
    </select>
    @if($error)<p class="mt-1 text-[12px] text-[#B42318]">{{ $error }}</p>@endif
</div>
