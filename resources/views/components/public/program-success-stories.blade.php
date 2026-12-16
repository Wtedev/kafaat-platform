@props([
    // Collection<int, \App\Models\ProgramSuccessStory>, approved ones only.
    'stories',
    // Link to the writing page, for a signed-in beneficiary who has not written one yet.
    'writeUrl' => null,
])

@php
    $visible = 6;
    $count = $stories->count();
@endphp

@if ($count > 0)
<section id="success-stories" {{ $attributes->class('scroll-mt-24 rounded-2xl bg-white p-6 sm:p-8') }} aria-labelledby="success-stories-heading" data-success-stories>
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <h2 id="success-stories-heading" class="text-lg font-bold text-brand">قصص نجاح المستفيدين</h2>
        @if ($writeUrl)
            <a href="{{ $writeUrl }}" class="inline-flex h-10 items-center justify-center rounded-xl px-4 text-sm font-semibold text-brand ring-1 ring-inset ring-brand-border transition hover:bg-brand-light">اكتب قصتك</a>
        @endif
    </div>

    <ul @class([
        'grid gap-4',
        'md:grid-cols-2' => $count === 2 || $count === 4,
        'md:grid-cols-2 lg:grid-cols-3' => $count === 3 || $count > 4,
    ]) role="list">
        @foreach ($stories as $story)
            <li class="flex flex-col rounded-2xl bg-[#F7FAFC] p-5 ring-1 ring-[#c5d4e4]/60" @if ($loop->index >= $visible) hidden data-story-extra @endif>
                <x-public.star-rating :rating="$story->rating" />
                <p class="mt-3 line-clamp-6 whitespace-pre-line break-words text-[15px] leading-8 text-gray-600" data-story-text>{{ $story->body }}</p>
                <button type="button" class="mt-1 self-start text-sm font-semibold text-brand hover:text-brand-dark" aria-expanded="false" data-story-more hidden>اقرأ المزيد</button>
                <div class="mt-auto flex items-center gap-3 pt-5">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-brand text-sm font-semibold text-white" aria-hidden="true">{{ \App\Support\TrainingProgramExtrasSupport::presenterInitials($story->publicName()) }}</span>
                    <div class="min-w-0">
                        <p class="truncate text-[15px] font-semibold leading-6 text-gray-900">{{ $story->publicName() }}</p>
                        <time class="block text-xs leading-5 text-gray-500" datetime="{{ $story->submitted_at->toIso8601String() }}" title="{{ en_digits(ar_date($story->submitted_at->copy()->timezone(config('app.timezone')))) }}">{{ $story->submitted_at->gt(now()->subMinute()) ? 'الآن' : ar_diff_for_humans($story->submitted_at) }}</time>
                    </div>
                </div>
            </li>
        @endforeach
    </ul>

    @if ($count > $visible)
        <div class="mt-6 flex justify-center">
            <button type="button" class="inline-flex h-10 items-center justify-center rounded-xl px-5 text-sm font-semibold text-brand ring-1 ring-inset ring-brand-border transition hover:bg-brand-light" data-stories-all>عرض كل القصص ({{ en_num($count) }})</button>
        </div>
    @endif
</section>

<script>
(function () {
    var section = document.querySelector('[data-success-stories]');

    // «اقرأ المزيد» appears only on stories that are actually cut off.
    function measure() {
        section.querySelectorAll('li:not([hidden])').forEach(function (card) {
            var text = card.querySelector('[data-story-text]');
            var more = card.querySelector('[data-story-more]');
            if (more.getAttribute('aria-expanded') === 'true') return;
            more.hidden = text.scrollHeight <= text.clientHeight + 2;
        });
    }

    section.addEventListener('click', function (event) {
        var more = event.target.closest('[data-story-more]');
        if (more) {
            var open = more.getAttribute('aria-expanded') !== 'true';
            more.setAttribute('aria-expanded', open ? 'true' : 'false');
            more.textContent = open ? 'عرض أقل' : 'اقرأ المزيد';
            more.closest('li').querySelector('[data-story-text]').classList.toggle('line-clamp-6', !open);
        }

        var all = event.target.closest('[data-stories-all]');
        if (all) {
            section.querySelectorAll('[data-story-extra]').forEach(function (card) { card.hidden = false; });
            all.parentElement.remove();
            measure();
        }
    });

    window.addEventListener('load', measure);
    window.addEventListener('resize', measure);
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(measure);
})();
</script>
@endif
