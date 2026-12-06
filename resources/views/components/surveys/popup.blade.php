@props([
    // Dialog element id.
    'id',
    // list<array{survey: \App\Models\ProgramSurvey, name: string}> — field names become "{name}[{questionId}]".
    'groups' => [],
    'kicker' => null,
    'title' => '',
    'intro' => null,
    // Own form action. Leave null to attach every field to an outer form via the HTML form="" attribute.
    'action' => null,
    // Outer form id when the popup gates another form's submission (registration).
    'gateForm' => null,
    'submitLabel' => 'إرسال',
    'open' => false,
    'closable' => true,
])

@php
    $groups = collect($groups)->filter(fn ($group) => isset($group['survey']) && $group['survey']->questions->isNotEmpty())->values();
    $formAttr = $action === null && $gateForm ? 'form="'.e($gateForm).'"' : '';
    $total = $groups->sum(fn ($group) => $group['survey']->questions->count());
    $hasAnonymous = $groups->contains(fn ($group) => (bool) $group['survey']->is_anonymous);
    $hasNamed = $groups->contains(fn ($group) => ! $group['survey']->is_anonymous);
    $errorKeys = $groups->map(fn ($group) => str_replace(['[', ']'], ['.', ''], $group['name']))->all();
    $firstError = null;
    foreach ($errorKeys as $key) {
        foreach ($errors->getMessages() as $errorKey => $messages) {
            if (str_starts_with($errorKey, $key.'.')) {
                $firstError ??= $messages[0];
            }
        }
    }
@endphp

@if ($total > 0)
<dialog
    id="{{ $id }}"
    class="survey-popup m-auto w-[min(40rem,calc(100vw-1.5rem))] rounded-3xl border-0 bg-white p-0 text-start shadow-2xl"
    data-survey-popup
    @if ($gateForm) data-gate-form="{{ $gateForm }}" @endif
    @if ($open || $firstError !== null) data-open-on-load @endif
    aria-labelledby="{{ $id }}-title"
>
    @if ($action !== null)
    <form method="POST" action="{{ $action }}" class="flex max-h-[min(44rem,calc(100dvh-2rem))] flex-col">
        @csrf
    @else
    <div class="flex max-h-[min(44rem,calc(100dvh-2rem))] flex-col">
    @endif
        <div class="border-b border-[#e6edf5] px-5 pb-4 pt-4 sm:px-6">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    @if ($kicker)
                        <span class="survey-popup-kicker">{{ $kicker }}</span>
                    @endif
                    <p id="{{ $id }}-title" class="mt-2 text-lg font-bold leading-7 text-[#173F73]">{{ $title }}</p>
                </div>
                @if ($closable)
                    <button type="button" data-close-survey-popup class="flex size-8 shrink-0 items-center justify-center rounded-full bg-[#f4f7fb] text-lg leading-none text-[#335483]" aria-label="إغلاق">×</button>
                @endif
            </div>
            @if ($intro)
                <p class="mt-2 text-sm leading-relaxed text-gray-500">{{ $intro }}</p>
            @endif
            <p class="mt-1 text-xs text-gray-400">{{ match (true) { $total === 1 => 'سؤال واحد', $total === 2 => 'سؤالان', $total <= 10 => $total.' أسئلة', default => $total.' سؤالًا' } }} · النجمة على اليمين هي واحدة، ويزداد العدد كلما اتجهت يسارًا حتى خمس نجوم.</p>
            @if ($hasAnonymous && $hasNamed)
                <p class="mt-1 text-xs text-gray-400">إجابات تقييم الرضا تُحفظ دون ربطها باسمك.</p>
            @elseif ($hasAnonymous)
                <p class="mt-1 text-xs text-gray-400">إجاباتك تُحفظ دون ربطها باسمك.</p>
            @endif
            @if ($firstError)
                <p class="mt-3 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700">{{ $firstError }}</p>
            @endif
        </div>

        <div class="overflow-y-auto px-5 py-5 sm:px-6">
            @php $number = 0; @endphp
            @foreach ($groups as $group)
                @php
                    $base = $group['name'];
                    $dotted = str_replace(['[', ']'], ['.', ''], $base);
                @endphp
                @foreach ($group['survey']->questions as $question)
                    @php
                        $number++;
                        $field = $base.'['.$question->id.']';
                        $oldKey = $dotted.'.'.$question->id;
                        $old = old($oldKey);
                        $required = (bool) $question->required;
                    @endphp
                    <fieldset class="survey-popup-question" data-survey-question @if ($required) data-required @endif>
                        <legend class="survey-popup-legend flex items-start gap-3 font-semibold text-[#173F73]">
                            <span class="survey-popup-index">{{ $number }}</span>
                            <span class="leading-7">
                                {{ $question->prompt }}
                                @if ($required)<span class="text-red-600">*</span>@endif
                            </span>
                        </legend>

                        @if ($question->type === \App\Enums\SurveyQuestionType::Scale)
                            <div class="survey-popup-scale" dir="ltr">
                                @if (filled($question->scale_max_label))
                                    <span class="text-xs text-gray-600">{{ $question->scale_max_label }}</span>
                                @endif
                                <div class="survey-popup-stars">
                                    @for ($score = 5; $score >= 1; $score--)
                                        <input id="{{ $id }}-q{{ $question->id }}-{{ $score }}" type="radio" name="{{ $field }}" value="{{ $score }}" {!! $formAttr !!} @checked((string) $old === (string) $score) @if ($required && $score === 5) required @endif>
                                        <label for="{{ $id }}-q{{ $question->id }}-{{ $score }}" aria-label="{{ $score }} من 5">★</label>
                                    @endfor
                                </div>
                                @if (filled($question->scale_min_label))
                                    <span class="text-xs text-gray-600">{{ $question->scale_min_label }}</span>
                                @endif
                            </div>
                        @elseif ($question->type === \App\Enums\SurveyQuestionType::Single)
                            <div class="mt-3 space-y-2">
                                @foreach ($question->options ?? [] as $optionIndex => $option)
                                    <label class="survey-popup-choice">
                                        <input type="radio" name="{{ $field }}" value="{{ $option }}" {!! $formAttr !!} class="mt-0.5 size-4 shrink-0 text-[#335483]" @checked($old === $option) @if ($required && $optionIndex === 0) required @endif>
                                        <span>{{ $option }}</span>
                                    </label>
                                @endforeach
                            </div>
                        @elseif ($question->type === \App\Enums\SurveyQuestionType::Multiple)
                            <div class="mt-3 space-y-2">
                                @foreach ($question->options ?? [] as $option)
                                    <label class="survey-popup-choice">
                                        <input type="checkbox" name="{{ $field }}[]" value="{{ $option }}" {!! $formAttr !!} class="mt-0.5 size-4 shrink-0 rounded text-[#335483]" @checked(in_array($option, (array) $old, true))>
                                        <span>{{ $option }}</span>
                                    </label>
                                @endforeach
                            </div>
                        @else
                            <textarea name="{{ $field }}" rows="3" {!! $formAttr !!} @if ($required) required @endif class="mt-3 w-full resize-none rounded-2xl border border-[#d5e0ec] bg-gray-50 px-4 py-3 text-sm text-gray-800 focus:border-[#335483] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#335483]/20">{{ is_string($old) ? $old : '' }}</textarea>
                        @endif

                        @error($oldKey)
                            <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </fieldset>
                @endforeach
            @endforeach
        </div>

        <div class="flex items-center gap-3 border-t border-[#e6edf5] px-5 py-4 sm:px-6">
            <button
                type="submit"
                data-survey-popup-submit
                @if ($action === null && $gateForm) form="{{ $gateForm }}" @endif
                class="flex-1 rounded-2xl bg-[#335483] px-6 py-3 text-sm font-semibold text-white"
            >{{ $submitLabel }}</button>
        </div>
    @if ($action !== null)
    </form>
    @else
    </div>
    @endif
</dialog>

@once
<style>
.survey-popup::backdrop { background: rgba(18, 28, 51, 0.55); }
.survey-popup-kicker { display: inline-flex; align-items: center; border-radius: 999px; background: #e8eef5; color: #335483; padding: 0.15rem 0.7rem; font-size: 0.75rem; font-weight: 700; }
.survey-popup-question { border: 1px solid #e6edf4; border-radius: 1rem; background: #fff; padding: 1rem 1rem 0.9rem; }

.survey-popup-legend { float: right; width: 100%; padding: 0; }
.survey-popup-legend + * { clear: both; }
.survey-popup-question + .survey-popup-question { margin-top: 0.85rem; }
.survey-popup-question.is-missing { border-color: #f5c4c0; background: #fffafa; }
.survey-popup-index { display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; width: 1.6rem; height: 1.6rem; border-radius: 999px; background: #335483; color: #fff; font-size: 0.8rem; font-weight: 700; }
.survey-popup-scale { display: flex; align-items: center; justify-content: center; gap: 0.75rem; width: 100%; margin-top: 0.85rem; }
.survey-popup-stars { display: inline-flex; flex-direction: row; direction: ltr; gap: 0.15rem; }
.survey-popup-stars input { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip: rect(0 0 0 0); }
.survey-popup-stars label { cursor: pointer; font-size: 2rem; line-height: 1; color: #d5dde6; padding: 0 0.05rem; }
.survey-popup-stars label:hover, .survey-popup-stars label:hover ~ label, .survey-popup-stars input:checked ~ label { color: #fbbb2e; }
.survey-popup-stars input:focus-visible + label { outline: 2px solid #335483; outline-offset: 2px; border-radius: 4px; }
.survey-popup-choice { display: flex; gap: 0.6rem; align-items: flex-start; border: 1px solid #e6edf4; border-radius: 0.85rem; padding: 0.65rem 0.8rem; background: #fff; font-size: 0.875rem; cursor: pointer; }
.survey-popup-choice:has(:checked) { border-color: #335483; background: #f4f7fb; font-weight: 600; }
</style>
<script>
(function () {
    function missingQuestions(dialog) {
        var missing = [];
        dialog.querySelectorAll('[data-survey-question][data-required]').forEach(function (box) {
            var answered = Array.prototype.some.call(box.querySelectorAll('input, textarea'), function (field) {
                if (field.type === 'radio' || field.type === 'checkbox') return field.checked;
                return field.value.trim() !== '';
            });
            box.classList.toggle('is-missing', !answered);
            if (!answered) missing.push(box);
        });
        return missing;
    }

    function open(dialog) {
        if (typeof dialog.showModal === 'function' && !dialog.open) dialog.showModal();
    }

    window.kafaatOpenSurveyPopup = function (id) {
        var dialog = document.getElementById(id);
        if (dialog) open(dialog);
    };

    function init() {
    document.querySelectorAll('dialog[data-survey-popup]').forEach(function (dialog) {
        var close = dialog.querySelector('[data-close-survey-popup]');
        if (close) close.addEventListener('click', function () { dialog.close(); });

        // Clear the red outline as soon as a question is answered.
        dialog.addEventListener('change', function (event) {
            var box = event.target.closest('[data-survey-question]');
            if (box) box.classList.remove('is-missing');
        });

        var submit = dialog.querySelector('[data-survey-popup-submit]');
        if (submit) {
            submit.addEventListener('click', function (event) {
                var missing = missingQuestions(dialog);
                if (missing.length > 0) {
                    event.preventDefault();
                    missing[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            });
        }

        // Gate mode: the outer form (registration) opens this popup instead of submitting directly.
        var gateId = dialog.getAttribute('data-gate-form');
        var gate = gateId ? document.getElementById(gateId) : null;
        if (gate) {
            gate.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (button) {
                button.addEventListener('click', function (event) {
                    var fields = gate.querySelectorAll('input, textarea, select');
                    for (var i = 0; i < fields.length; i++) {
                        if (!fields[i].checkValidity()) {
                            return; // let the browser show the native message on the registration field
                        }
                    }
                    event.preventDefault();
                    var parentDialog = button.closest('dialog');
                    if (parentDialog && parentDialog.open) parentDialog.close();
                    open(dialog);
                });
            });
        }

        if (dialog.hasAttribute('data-open-on-load')) open(dialog);
    });

    document.querySelectorAll('[data-open-survey-popup]').forEach(function (trigger) {
        trigger.addEventListener('click', function (event) {
            event.preventDefault();
            window.kafaatOpenSurveyPopup(trigger.getAttribute('data-open-survey-popup'));
        });
    });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
</script>
@endonce
@endif
