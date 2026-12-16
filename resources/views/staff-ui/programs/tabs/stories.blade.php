@php
    use App\Enums\ProgramStatus;
    use App\Enums\SuccessStoryStatus;

    $tz = config('app.timezone');
    $tabUrl = route('staff-ui.programs.tab', [$program, 'stories']);
    $when = fn ($at) => $at ? en_digits(ar_date($at->copy()->timezone($tz), 'd MMM y')) : '—';
    $isPublished = $program->status === ProgramStatus::Published;
@endphp

<section class="sui-card">
    <div class="sui-card__head">
        <h2>رابط كتابة قصة النجاح</h2>
        <p>يُرسل للمقبولين في البرنامج. يسجّل المستفيد دخوله، ثم يكتب تعليقه ويقيّم البرنامج من 5 نجوم.</p>
    </div>

    @if ($isPublished)
        <div class="sui-story-link">
            <label class="sui-sr" for="story-link">رابط كتابة قصة النجاح</label>
            <input id="story-link" class="sui-control" type="text" dir="ltr" readonly value="{{ $storyUrl }}" data-story-link>
            <div class="sui-story-link__actions">
                <button type="button" class="sui-btn sui-btn--primary sui-btn--md" data-story-copy><i data-lucide="copy" class="sui-icon"></i><span>نسخ الرابط</span></button>
                <x-staff-ui.button variant="secondary" icon="message-circle" :href="'https://wa.me/?text='.rawurlencode($storyShareText)" target="_blank" rel="noopener noreferrer">إرسال بالواتساب</x-staff-ui.button>
                @if ($canSendBroadcasts)
                    <x-staff-ui.button variant="secondary" icon="mail" :href="route('staff-ui.programs.tab', [$program, 'broadcasts']).'?compose=story'">إرسال بالبريد</x-staff-ui.button>
                @endif
            </div>
        </div>
    @else
        <p class="sui-program-muted">البرنامج غير منشور، ويعمل الرابط بعد نشره.</p>
    @endif
</section>

<section class="sui-card">
    <div class="sui-card__head sui-card__head--row">
        <div>
            <h2>القصص الواردة</h2>
            <p>لا تظهر أي قصة في صفحة البرنامج قبل اعتمادها.</p>
        </div>
        @if ($storyAverage !== null)
            <p class="sui-story-average">متوسط التقييم <strong>{{ en_num($storyAverage, 1) }}</strong> من 5</p>
        @endif
    </div>

    @if ($storyCounts[''] === 0)
        <p class="sui-program-muted">لم تصل قصص بعد. أرسل الرابط للمستفيدين لتبدأ القصص بالوصول.</p>
    @else
        <nav class="sui-reg-chips sui-story-chips" aria-label="حالة القصة">
            @foreach (['' => 'الكل'] + collect(SuccessStoryStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all() as $value => $label)
                <a href="{{ $tabUrl.($value !== '' ? '?status='.$value : '') }}" @class(['sui-reg-chip', 'is-active' => $storyStatus === $value]) @if ($storyStatus === $value) aria-current="page" @endif>
                    {{ $label }} <span class="sui-reg-chip__count">{{ en_num($storyCounts[$value]) }}</span>
                </a>
            @endforeach
        </nav>

        @if ($storyRows->isEmpty())
            <p class="sui-program-muted">لا توجد قصص بهذه الحالة.</p>
        @else
            <ul class="sui-stories">
                @foreach ($storyRows as $story)
                    <li class="sui-story">
                        <div class="sui-story__head">
                            <div>
                                <a class="sui-reg-name" href="{{ route('staff-ui.users.show', $story->user_id) }}">{{ $story->user?->name ?? '—' }}</a>
                                <p class="sui-story__meta">
                                    وصلت {{ $when($story->submitted_at) }}
                                    @if ($story->reviewed_at)
                                        · {{ $story->status === SuccessStoryStatus::Published ? 'اعتمدها' : 'لم يعتمدها' }} {{ $story->reviewer?->name ?? '—' }}، {{ $when($story->reviewed_at) }}
                                    @endif
                                </p>
                            </div>
                            <x-staff-ui.status :tone="$story->status->tone()">{{ $story->status->label() }}</x-staff-ui.status>
                        </div>
                        <span class="sui-story__stars" role="img" aria-label="التقييم {{ $story->rating }} من 5">
                            @for ($i = 1; $i <= 5; $i++)
                                <svg viewBox="0 0 24 24" aria-hidden="true" @class(['is-on' => $i <= $story->rating])><path d="M12 2.6l2.9 5.9 6.5.95-4.7 4.58 1.1 6.47L12 17.45 6.2 20.5l1.1-6.47L2.6 9.45l6.5-.95L12 2.6z"/></svg>
                            @endfor
                        </span>
                        <p class="sui-story__body">{{ $story->body }}</p>
                        @if ($canUpdate)
                            <form method="POST" action="{{ route('staff-ui.programs.stories.review', [$program, $story]) }}" class="sui-story__actions">
                                @csrf
                                <input type="hidden" name="fingerprint" value="{{ $story->fingerprint() }}">
                                <input type="hidden" name="status" value="{{ $storyStatus }}">
                                @if ($story->status !== SuccessStoryStatus::Published)
                                    <button type="submit" name="decision" value="published" class="sui-btn sui-btn--primary sui-btn--sm"><i data-lucide="check" class="sui-icon sui-icon--sm"></i><span>اعتماد ونشر</span></button>
                                @endif
                                @if ($story->status !== SuccessStoryStatus::Declined)
                                    <button type="submit" name="decision" value="declined" class="sui-btn sui-btn--secondary sui-btn--sm">{{ $story->status === SuccessStoryStatus::Published ? 'إلغاء النشر' : 'عدم الاعتماد' }}</button>
                                @endif
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($storyRows->hasPages())
            <div class="sui-pager">
                <span class="sui-pager__label">{{ en_num($storyRows->firstItem() ?? 0) }}–{{ en_num($storyRows->lastItem() ?? 0) }} من {{ en_num($storyRows->total()) }}</span>
                @foreach ([
                    ['url' => $storyRows->previousPageUrl(), 'enabled' => ! $storyRows->onFirstPage(), 'icon' => 'chevron-right', 'label' => 'السابق'],
                    ['url' => $storyRows->nextPageUrl(), 'enabled' => $storyRows->hasMorePages(), 'icon' => 'chevron-left', 'label' => 'التالي'],
                ] as $pager)
                    @if ($pager['enabled'])
                        <a class="sui-icon-btn" href="{{ $pager['url'] }}" aria-label="{{ $pager['label'] }}"><i data-lucide="{{ $pager['icon'] }}" class="sui-icon"></i></a>
                    @else
                        <span class="sui-icon-btn" aria-disabled="true" aria-label="{{ $pager['label'] }}"><i data-lucide="{{ $pager['icon'] }}" class="sui-icon"></i></span>
                    @endif
                @endforeach
            </div>
        @endif
    @endif
</section>

@if ($isPublished)
<script>
(() => {
    const field = document.querySelector('[data-story-link]');
    const button = document.querySelector('[data-story-copy]');
    const label = button.querySelector('span');
    field.addEventListener('focus', () => field.select());
    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(field.value);
            label.textContent = 'نُسخ الرابط';
            setTimeout(() => { label.textContent = 'نسخ الرابط'; }, 1500);
        } catch (e) {
            field.focus();
        }
    });
})();
</script>
@endif
