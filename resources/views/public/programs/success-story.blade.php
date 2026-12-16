@extends('layouts.public')

@section('title', 'قصة نجاحك — '.$trainingProgram->title)

@php
    use App\Enums\SuccessStoryStatus;

    $programUrl = route('public.programs.show', $trainingProgram->slug);
    $pageUrl = route('public.programs.story', $trainingProgram->slug);
    $body = old('story', $story?->body ?? '');
    $rating = (int) old('rating', $story?->rating ?? 0);
    $primary = 'inline-flex w-full items-center justify-center rounded-2xl bg-brand px-8 py-3.5 text-sm font-semibold text-white transition hover:bg-brand-dark sm:w-auto';
    $secondary = 'inline-flex w-full items-center justify-center rounded-2xl px-6 py-3.5 text-sm font-semibold text-brand ring-1 ring-inset ring-brand-border transition hover:bg-brand-light sm:w-auto';
@endphp

@section('content')
<div class="mx-auto max-w-2xl">
    <nav class="mb-5" aria-label="مسار التنقل">
        <a href="{{ $programUrl }}" class="inline-flex items-center gap-2 rounded-lg text-sm font-medium text-brand transition-colors hover:text-brand-dark">
            <svg class="h-4 w-4 shrink-0 rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" /></svg>
            صفحة البرنامج
        </a>
    </nav>

    <section class="rounded-2xl bg-white p-6 sm:p-8">
        <p class="text-sm font-semibold text-brand-secondary">{{ $trainingProgram->title }}</p>

        @if ($state === 'guest')
            <h1 class="mt-2 text-2xl font-bold text-gray-900">اكتب قصة نجاحك</h1>
            <p class="mt-3 text-[15px] leading-8 text-gray-600">شاركنا ما تغيّر لديك بعد البرنامج، وقيّمه من 5 نجوم. سجّل دخولك بالحساب الذي سجّلت به في البرنامج، وسنعيدك إلى هذه الصفحة مباشرة.</p>
            <div class="mt-6">
                <a href="{{ route('login', ['return' => route('public.programs.story', $trainingProgram->slug, false)]) }}" class="{{ $primary }}">تسجيل الدخول لكتابة قصتي</a>
            </div>

        @elseif ($state === 'form')
            <h1 class="mt-2 text-2xl font-bold text-gray-900">{{ $story ? 'عدّل قصتك' : 'اكتب قصة نجاحك' }}</h1>

            <form method="POST" action="{{ route('public.programs.story.store', $trainingProgram->slug) }}" class="mt-6 space-y-7" data-story-form>
                @csrf

                <div>
                    <label for="story-body" class="block text-base font-semibold text-brand">ماذا أضاف لك البرنامج؟</label>
                    <p id="story-body-hint" class="mt-1 text-sm leading-relaxed text-gray-500">مهارة تعلّمتها، فرصة حصلت عليها، أو شيء تغيّر لديك.</p>
                    <textarea
                        id="story-body"
                        name="story"
                        rows="7"
                        required
                        minlength="{{ $minLength }}"
                        maxlength="{{ $maxLength }}"
                        aria-describedby="story-body-hint"
                        @error('story', 'story') aria-invalid="true" @enderror
                        class="mt-3 block w-full resize-y rounded-2xl border border-[#d5e0ec] bg-[#F7FAFC] px-4 py-3 text-[15px] leading-8 text-gray-800 focus:border-brand focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand/20"
                    >{{ $body }}</textarea>
                    <div class="mt-1.5 flex items-start justify-between gap-3 text-xs">
                        <span class="text-sm text-red-600">@error('story', 'story'){{ $message }}@enderror</span>
                        <span class="shrink-0 tabular-nums text-gray-500" dir="ltr"><span data-story-count>{{ mb_strlen($body) }}</span> / {{ $maxLength }}</span>
                    </div>
                </div>

                <fieldset>
                    <legend class="text-base font-semibold text-brand">تقييمك للبرنامج</legend>
                    <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1">
                        {{-- Highest first in an LTR row, so one star sits on the right and the fill grows leftwards. --}}
                        <div class="story-stars">
                            @for ($score = 5; $score >= 1; $score--)
                                <input id="story-rating-{{ $score }}" type="radio" name="rating" value="{{ $score }}" required @checked($rating === $score)>
                                <label for="story-rating-{{ $score }}" aria-label="{{ $score }} من 5"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.6l2.9 5.9 6.5.95-4.7 4.58 1.1 6.47L12 17.45 6.2 20.5l1.1-6.47L2.6 9.45l6.5-.95L12 2.6z"/></svg></label>
                            @endfor
                        </div>
                        <span class="text-sm font-semibold tabular-nums text-gray-600" data-story-rating aria-hidden="true">{{ $rating > 0 ? $rating.' من 5' : '' }}</span>
                    </div>
                    @error('rating', 'story')<p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>@enderror
                </fieldset>

                <div>
                    <label class="flex cursor-pointer items-start gap-3 rounded-2xl border border-[#c5d4e4]/80 bg-[#F7FAFC] p-4">
                        <input type="checkbox" name="consent" value="1" required class="mt-1 size-4 shrink-0 rounded border-gray-300 text-brand focus:ring-brand" @checked(old('consent'))>
                        <span class="text-sm leading-relaxed text-gray-700">أوافق على نشر قصتي وتقييمي باسمي الأول واسم العائلة في صفحة البرنامج بعد اعتمادها.</span>
                    </label>
                    @error('consent', 'story')<p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

                <div class="flex flex-col gap-3 sm:flex-row">
                    <button type="submit" class="{{ $primary }}">إرسال القصة</button>
                    @if ($story)
                        <a href="{{ $pageUrl }}" class="{{ $secondary }}">إلغاء</a>
                    @endif
                </div>
            </form>

        @elseif ($state === 'sent')
            <h1 class="mt-2 text-2xl font-bold text-gray-900">
                {{ match ($story->status) {
                    SuccessStoryStatus::Pending => 'وصلتنا قصتك، شكراً لك',
                    SuccessStoryStatus::Published => 'قصتك منشورة في صفحة البرنامج',
                    SuccessStoryStatus::Declined => 'لم تُعتمد قصتك للنشر',
                } }}
            </h1>
            @if ($story->status !== SuccessStoryStatus::Published)
                <p class="mt-3 text-[15px] leading-8 text-gray-600">
                    {{ $story->status === SuccessStoryStatus::Pending
                        ? 'يراجعها فريق كفاءات، وتظهر في صفحة البرنامج بعد اعتمادها.'
                        : ($editable ? 'يمكنك تعديلها وإرسالها للمراجعة مرة أخرى.' : 'شكراً لمشاركتك.') }}
                </p>
            @endif

            <div class="mt-6 rounded-2xl bg-[#F7FAFC] p-5 ring-1 ring-[#c5d4e4]/60">
                <x-public.star-rating :rating="$story->rating" />
                <p class="mt-3 whitespace-pre-line break-words text-[15px] leading-8 text-gray-600">{{ $story->body }}</p>
            </div>

            <div class="mt-6 flex flex-col gap-3 sm:flex-row">
                <a href="{{ $programUrl }}{{ $story->status === SuccessStoryStatus::Published ? '#success-stories' : '' }}" class="{{ $primary }}">صفحة البرنامج</a>
                @if ($editable)
                    <a href="{{ $pageUrl }}?edit=1" class="{{ $secondary }}">تعديل القصة</a>
                @endif
            </div>

        @else
            <h1 class="mt-2 text-2xl font-bold text-gray-900">كتابة القصة للمقبولين في البرنامج</h1>
            <p class="mt-3 text-[15px] leading-8 text-gray-600">لا يوجد قبول في هذا البرنامج على حسابك الحالي. إن كنت سجّلت ببريد آخر، سجّل خروجك ثم ادخل بذلك الحساب.</p>
            <div class="mt-6">
                <a href="{{ $programUrl }}" class="{{ $primary }}">صفحة البرنامج</a>
            </div>
        @endif
    </section>
</div>

@if ($state === 'form')
<script>
(function () {
    var form = document.querySelector('[data-story-form]');
    var count = form.querySelector('[data-story-count]');
    var label = form.querySelector('[data-story-rating]');
    form.story.addEventListener('input', function () { count.textContent = Array.from(form.story.value).length; });
    form.addEventListener('change', function (event) {
        if (event.target.name === 'rating') label.textContent = event.target.value + ' من 5';
    });
    form.addEventListener('submit', function () {
        form.querySelector('button[type="submit"]').disabled = true;
    });
})();
</script>
@endif
@endsection
