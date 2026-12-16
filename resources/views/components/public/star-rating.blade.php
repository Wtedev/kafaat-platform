@props([
    'rating' => 0,
])

<span {{ $attributes->class('inline-flex items-center gap-0.5') }} role="img" aria-label="التقييم {{ $rating }} من 5">
    @for ($i = 1; $i <= 5; $i++)
        <svg class="size-[18px] shrink-0" viewBox="0 0 24 24" aria-hidden="true" fill="{{ $i <= $rating ? '#fbbb2e' : '#d5dde6' }}"><path d="M12 2.6l2.9 5.9 6.5.95-4.7 4.58 1.1 6.47L12 17.45 6.2 20.5l1.1-6.47L2.6 9.45l6.5-.95L12 2.6z"/></svg>
    @endfor
</span>
