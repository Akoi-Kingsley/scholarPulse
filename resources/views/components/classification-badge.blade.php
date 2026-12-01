@props(['classification' => ['label' => 'No Grades Yet', 'tone' => 'slate'], 'size' => 'md'])

@php
    $tone = $classification['tone'] ?? 'slate';
    $label = $classification['label'] ?? 'No Grades Yet';

    $palette = [
        'emerald' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        'teal'    => 'bg-teal-50 text-teal-700 ring-teal-600/20',
        'blue'    => 'bg-sky-50 text-sky-700 ring-sky-600/20',
        'amber'   => 'bg-amber-50 text-amber-700 ring-amber-600/20',
        'orange'  => 'bg-orange-50 text-orange-700 ring-orange-600/20',
        'rose'    => 'bg-rose-50 text-rose-700 ring-rose-600/20',
        'slate'   => 'bg-slate-100 text-slate-600 ring-slate-500/20',
    ];

    $dotPalette = [
        'emerald' => 'bg-emerald-500',
        'teal'    => 'bg-teal-500',
        'blue'    => 'bg-sky-500',
        'amber'   => 'bg-amber-500',
        'orange'  => 'bg-orange-500',
        'rose'    => 'bg-rose-500',
        'slate'   => 'bg-slate-400',
    ];

    $sizeClass = $size === 'sm' ? 'px-2.5 py-0.5 text-xs' : 'px-3 py-1 text-xs';
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1.5 rounded-full font-semibold ring-1 ring-inset {$sizeClass} " . ($palette[$tone] ?? $palette['slate'])]) }}>
    <span class="h-1.5 w-1.5 rounded-full {{ $dotPalette[$tone] ?? $dotPalette['slate'] }}"></span>
    {{ $label }}
</span>
