@php
    use App\Services\StaffUi\StaffProgramCertificates as Certs;

    $tz = config('app.timezone');
    $tabUrl = route('staff-ui.programs.tab', [$program, 'certificates']);
    $keep = array_filter(['q' => $certSearch, 'page' => $certRows->currentPage() > 1 ? $certRows->currentPage() : null], fn ($v) => filled($v));
    $time = fn ($at) => $at instanceof \Carbon\CarbonInterface
        ? en_digits(ar_date($at->copy()->timezone($tz), 'd MMM')).' '.$at->copy()->timezone($tz)->format('H:i')
        : null;
    $canSelect = $certCanIssue && $certBackgroundReady;
    $canPick = $canSelect || $certCanExport;
    $certService = app(Certs::class);
    $certCriteria = $certService->criteria($program);
@endphp

@if ($errors->any())
    <p class="sui-alert sui-alert--danger" role="alert">{{ $errors->first() }}</p>
@endif

<section class="sui-card">
    <div class="sui-card__head sui-card__head--row">
        <div>
            <h2>الشهادات</h2>
            <p>يعرض الجدول لكل متدرب مقبول وقت تحضيره في كل يوم، واستبياناته، وشهادته. ويمكن تحديد متدربين لإصدار شهاداتهم أو لتصدير بياناتهم.</p>
        </div>
        <x-staff-ui.button variant="secondary" size="sm" icon="pen-tool" :href="$certDesignerUrl">تصميم الشهادة</x-staff-ui.button>
    </div>

    @unless ($certBackgroundReady)
        <p class="sui-alert sui-alert--warning" role="status">ملف خلفية الشهادة مفقود. أعد رفعه من «تصميم الشهادة» أو استعد القالب الرسمي ليتفعّل الإصدار.</p>
    @endunless

    <form method="GET" action="{{ $tabUrl }}" class="sui-cert-search">
        <x-staff-ui.input name="q" label="بحث" placeholder="اسم المتدرب أو رقم الهوية" :value="$certSearch" />
        <x-staff-ui.button type="submit" size="sm">بحث</x-staff-ui.button>
        @if ($certSearch !== '')
            <x-staff-ui.button variant="ghost" size="sm" :href="$tabUrl">مسح</x-staff-ui.button>
        @endif
    </form>

    @if ($certRows->isEmpty())
        <p class="sui-program-muted">{{ $certSearch !== '' ? 'لا يوجد متدرب مطابق للبحث. يُبحث برقم الهوية كاملاً (10 أرقام) أو بآخر 4 أرقام منه.' : 'لا يوجد متدربون مقبولون بعد.' }}</p>
    @else
        <form id="cert-issue" method="POST" action="{{ route('staff-ui.programs.certificates.issue', $program) }}" data-cert-form data-cert-key="cert-selection-{{ $program->id }}">
            @csrf
            @foreach ($keep as $key => $value)
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endforeach

            @if ($canPick)
                <div class="sui-reg-bulkbar sui-cert-bar" data-cert-bulkbar>
                    <span data-cert-selected-label>لم يُحدَّد أحد؛ يشمل التصدير جميع المتدربين{{ $certSearch !== '' ? ' المطابقين للبحث' : '' }} ({{ en_num($certRows->total()) }}).</span>
                    <button type="button" class="sui-staff-clear" data-cert-clear hidden>إلغاء التحديد</button>
                    <div class="sui-reg-bulkbar__actions">
                        @if ($certCanExport)
                            <button type="submit" formaction="{{ route('staff-ui.programs.certificates.export', $program) }}" name="format" value="xlsx" class="sui-btn sui-btn--secondary sui-btn--sm" data-cert-export>
                                <i data-lucide="file-spreadsheet" class="sui-icon"></i>تصدير Excel
                            </button>
                            <button type="submit" formaction="{{ route('staff-ui.programs.certificates.export', $program) }}" name="format" value="pdf" class="sui-btn sui-btn--secondary sui-btn--sm" data-cert-export>
                                <i data-lucide="file-text" class="sui-icon"></i>تصدير PDF
                            </button>
                        @endif
                        @if ($canSelect)
                            <x-staff-ui.button type="submit" size="sm" icon="award" data-cert-issue hidden>إصدار للمحدد</x-staff-ui.button>
                        @endif
                    </div>
                </div>
            @endif

            <div class="sui-table-wrap">
                <table class="sui-table sui-cert-table">
                    <thead>
                        <tr>
                            @if ($canPick)
                                <th class="sui-reg-table__check"><input type="checkbox" class="sui-check" data-cert-check-page aria-label="تحديد الصفحة"></th>
                            @endif
                            <th>المتدرب</th>
                            @foreach ($certDays as $day)
                                <th title="{{ $day->mode->label() }}">{{ $day->name }}</th>
                            @endforeach
                            @foreach (Certs::SURVEY_COLUMNS as $type => $label)
                                <th @class(['is-off' => $certSurveys[$type] === null]) @if ($certSurveys[$type] === null) title="لا يوجد استبيان من هذا النوع" @endif>{{ $label }}</th>
                            @endforeach
                            <th>الشهادة</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($certRows as $row)
                            @php
                                $issued = $certIssued->get($row->user_id);
                                $marks = $certCheckIns[$row->id] ?? [];
                                $answers = $certSurveyAnswers[$row->id] ?? [];
                            @endphp
                            <tr>
                                @if ($canPick)
                                    <td class="sui-reg-table__check">
                                        <input type="checkbox" class="sui-check" name="ids[]" value="{{ $row->id }}" data-cert-check @if ($issued) data-cert-issued @endif aria-label="تحديد {{ $row->user?->name }}">
                                    </td>
                                @endif
                                <td data-label="المتدرب"><a class="sui-reg-name" href="{{ route('staff-ui.users.show', $row->user_id) }}">{{ $row->user?->name ?? '—' }}</a></td>
                                @foreach ($certDays as $day)
                                    <td data-label="{{ $day->name }}" class="sui-cert-cell">
                                        @if (isset($marks[$day->id]))
                                            <span class="sui-cert-done"><i data-lucide="check" class="sui-icon"></i>{{ $time($marks[$day->id]) }}</span>
                                        @else
                                            <button type="submit" formaction="{{ route('staff-ui.programs.attendance.manual', [$program, $day, $row]) }}" class="sui-btn sui-btn--ghost sui-btn--sm sui-cert-manual" data-cert-manual aria-label="تحضير {{ $row->user?->name }} — {{ $day->name }}">تحضير</button>
                                        @endif
                                    </td>
                                @endforeach
                                @foreach (Certs::SURVEY_COLUMNS as $type => $label)
                                    <td data-label="{{ $label }}" class="sui-cert-cell">
                                        @php $answer = $answers[$type] ?? null; @endphp
                                        @if ($answer === true)
                                            <span class="sui-cert-done" title="عُبّئ قبل حفظ وقت التعبئة"><i data-lucide="check" class="sui-icon"></i>تمّ</span>
                                        @elseif ($answer)
                                            <span class="sui-cert-done"><i data-lucide="check" class="sui-icon"></i>{{ $time($answer) }}</span>
                                        @else
                                            <span class="sui-cert-none">—</span>
                                        @endif
                                    </td>
                                @endforeach
                                <td data-label="الشهادة" class="sui-cert-cell">
                                    @if ($issued)
                                        <span class="sui-cert-issued">
                                            <x-staff-ui.status tone="success">مُصدرة</x-staff-ui.status>
                                            <small>{{ $issued->certificate_number }} · {{ $time($issued->issued_at) }}</small>
                                        </span>
                                    @else
                                        @php
                                            $reasons = $certService->notIssuedReasons($certDays, $marks, $certSurveys, $answers, $certCriteria);
                                        @endphp
                                        <span class="sui-cert-issued">
                                            @if ($canSelect)
                                                <button type="submit" name="ids[]" value="{{ $row->id }}" class="sui-btn sui-btn--secondary sui-btn--sm" data-cert-one>إصدار</button>
                                            @endif
                                            <small class="sui-cert-reason">{{ Certs::notIssuedText($reasons) }}</small>
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </form>

        @if ($certRows->hasPages())
            <div class="sui-pager">
                <span class="sui-pager__label">{{ en_num($certRows->firstItem() ?? 0) }}–{{ en_num($certRows->lastItem() ?? 0) }} من {{ en_num($certRows->total()) }}</span>
                @foreach ([
                    ['url' => $certRows->previousPageUrl(), 'enabled' => ! $certRows->onFirstPage(), 'icon' => 'chevron-right', 'label' => 'السابق'],
                    ['url' => $certRows->nextPageUrl(), 'enabled' => $certRows->hasMorePages(), 'icon' => 'chevron-left', 'label' => 'التالي'],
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

@if ($canPick)
    <script>
        (() => {
            const form = document.querySelector('[data-cert-form]');
            if (!form) return;
            // The selection is kept per program for this browser tab, so it survives new searches and pages.
            const key = form.dataset.certKey;
            const load = () => { try { return JSON.parse(sessionStorage.getItem(key) || '{}'); } catch (e) { return {}; } };
            const save = (sel) => { try { sessionStorage.setItem(key, JSON.stringify(sel)); } catch (e) { /* storage unavailable */ } };
            let selected = load();

            const page = form.querySelector('[data-cert-check-page]');
            const checks = () => [...form.querySelectorAll('[data-cert-check]')];
            const label = form.querySelector('[data-cert-selected-label]');
            const issue = form.querySelector('[data-cert-issue]');
            const clear = form.querySelector('[data-cert-clear]');
            const idle = label?.textContent ?? '';

            // Rows on this page: restore their state and refresh whether they already have a certificate.
            checks().forEach((c) => {
                if (c.value in selected) {
                    c.checked = true;
                    selected[c.value] = c.hasAttribute('data-cert-issued');
                }
            });
            save(selected);

            const ids = () => Object.keys(selected);
            const toIssue = () => Object.values(selected).filter((issued) => !issued).length;
            const sync = () => {
                const n = ids().length;
                const here = checks().filter((c) => c.checked).length;
                const away = n - here;
                if (label) {
                    label.textContent = n === 0
                        ? idle
                        : `محدد ${n}${away > 0 ? ` (منهم ${away} من بحث أو صفحة أخرى)` : ''}؛ يشمل التصدير المحددين فقط.`;
                }
                if (issue) issue.hidden = toIssue() === 0;
                if (clear) clear.hidden = n === 0;
                if (page) page.checked = checks().length > 0 && checks().every((c) => c.checked);
            };
            const toggle = (c) => {
                if (c.checked) selected[c.value] = c.hasAttribute('data-cert-issued');
                else delete selected[c.value];
            };

            page?.addEventListener('change', () => { checks().forEach((c) => { c.checked = page.checked; toggle(c); }); save(selected); sync(); });
            form.addEventListener('change', (e) => { if (e.target.matches('[data-cert-check]')) { toggle(e.target); save(selected); sync(); } });
            clear?.addEventListener('click', () => { selected = {}; save(selected); checks().forEach((c) => { c.checked = false; }); sync(); });

            // A single «إصدار» button issues only its own row, whatever is ticked.
            let single = false;
            form.querySelectorAll('[data-cert-one]').forEach((btn) => btn.addEventListener('click', () => {
                single = true;
                checks().forEach((c) => { c.checked = false; });
            }));

            form.addEventListener('submit', (e) => {
                form.querySelectorAll('[data-cert-carried]').forEach((el) => el.remove());
                const s = e.submitter;
                if (s?.matches('[data-cert-manual]')) return;
                if (!single) {
                    // Send the selection made in other searches or pages too.
                    const here = new Set(checks().filter((c) => c.checked).map((c) => c.value));
                    ids().filter((id) => !here.has(id)).forEach((id) => {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = 'ids[]';
                        input.value = id;
                        input.dataset.certCarried = '';
                        form.appendChild(input);
                    });
                }
                if (s?.matches('[data-cert-export]')) return;
                const n = single ? 1 : toIssue();
                if (!confirm(`إصدار ${n} شهادة وإرسالها إلى المتدربين بالبريد الإلكتروني؟`)) {
                    e.preventDefault();
                    if (single) { single = false; checks().forEach((c) => { c.checked = c.value in selected; }); }
                    return;
                }
                // After issuing the selection, start a fresh one.
                if (!single) save({});
            });

            sync();
        })();
    </script>
@endif
