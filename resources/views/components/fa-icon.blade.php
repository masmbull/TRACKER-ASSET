@props(['name', 'class' => 'h-4 w-4'])

<i {{ $attributes->merge(['class' => 'fa-solid fa-'.$name.' '.$class, 'aria-hidden' => 'true']) }}></i>
