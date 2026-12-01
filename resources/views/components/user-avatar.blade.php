@props(['user' => null, 'size' => 'md'])

@php
    $sizes = [
        'sm' => 'h-8 w-8 text-xs',
        'md' => 'h-10 w-10 text-sm',
        'lg' => 'h-14 w-14 text-base',
        'xl' => 'h-20 w-20 text-xl',
        '2xl' => 'h-24 w-24 text-2xl',
    ];
    $sizeClasses = $sizes[$size] ?? $sizes['md'];
    $avatarUrl = $user?->avatar_url;
@endphp

<div
    x-data="{ failed: false }"
    {{ $attributes->merge(['class' => "relative inline-flex shrink-0 items-center justify-center rounded-full overflow-hidden ring-2 ring-white/20 shadow-sm {$sizeClasses}"]) }}
>
    @if($avatarUrl)
        <img
            x-show="!failed"
            src="{{ $avatarUrl }}"
            alt="{{ $user->name }}"
            x-on:error="failed = true"
            class="h-full w-full object-cover"
        >
        <div
            x-show="failed"
            x-cloak
            class="flex h-full w-full items-center justify-center bg-gradient-to-br from-[#0D9488] to-[#1B365D] font-bold tracking-wide text-white select-none"
        >
            {{ $user ? $user->initials : 'SP' }}
        </div>
    @else
        <div class="flex h-full w-full items-center justify-center bg-gradient-to-br from-[#0D9488] to-[#1B365D] font-bold tracking-wide text-white select-none">
            {{ $user ? $user->initials : 'SP' }}
        </div>
    @endif
</div>
