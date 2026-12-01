@props([
    'compact' => false,
    'dark' => false,
])

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2.5 shrink-0 select-none']) }}>
    <svg
        class="h-9 w-9 shrink-0 rounded-[9px]"
        viewBox="0 0 36 36"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
        aria-hidden="true"
    >
        <!-- Deep Navy Rounded Square Badge -->
        <rect width="36" height="36" rx="9" fill="#1B365D" />
        <!-- Clean White Graduation Cap Silhouette -->
        <path d="M18 7.5L30 13.5L18 19.5L6 13.5L18 7.5Z" fill="#FFFFFF" />
        <path d="M11 16.4V20.5C11 21.7 14.1 23 18 23C21.9 23 25 21.7 25 20.5V16.4L18 19.9L11 16.4Z" fill="#FFFFFF" fill-opacity="0.92" />
        <path d="M27.8 14.6V20.2" stroke="#14B8A6" stroke-width="1.6" stroke-linecap="round" />
        <circle cx="27.8" cy="21" r="1.25" fill="#14B8A6" />
        <!-- Sharp Teal ECG / Heartbeat Pulse Wave across base -->
        <path
            d="M4.5 27.5H11.5L14 23.2L17.2 30.8L20.4 21.8L23 27.5H31.5"
            stroke="#0D9488"
            stroke-width="2.4"
            stroke-linecap="round"
            stroke-linejoin="round"
        />
        <path
            d="M4.5 27.5H11.5L14 23.2L17.2 30.8L20.4 21.8L23 27.5H31.5"
            stroke="#2DD4BF"
            stroke-width="1"
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke-opacity="0.65"
        />
    </svg>

    @if(! $compact)
        <span class="text-base font-extrabold tracking-tight leading-none">
            <span class="{{ $dark ? 'text-white' : 'text-[#1B365D]' }}">Scholar</span><span class="{{ $dark ? 'text-teal-300' : 'text-[#0D9488]' }}">Pulse</span>
        </span>
    @endif
</span>
