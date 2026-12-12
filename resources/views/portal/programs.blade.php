@php
use App\Enums\ProgramDeliveryMode;
use App\Enums\RegistrationStatus;
use App\Enums\SurveyType;
use App\Support\RegistrationEligibilitySupport;
use App\Support\TrainingProgramExtrasSupport;

$statusLabels = [
    RegistrationStatus::Pending->value => 'قيد المراجعة',
    RegistrationStatus::Approved->value => 'مقبول',
    RegistrationStatus::Rejected->value => 'مرفوض',
    RegistrationStatus::Cancelled->value => 'ملغي',
    RegistrationStatus::Completed->value => 'مكتمل',
];

// One badge style for every status value on this page.
$badgeTones = [
    'success' => 'bg-[#e6f5f6] text-[#16797e] ring-[#b8e0e2]',
    'warning' => 'bg-[#fdf6e7] text-[#9a6a0b] ring-[#f1dcae]',
    'info' => 'bg-[#e9eff6] text-[#335483] ring-[#c5d4e4]',
    'neutral' => 'bg-gray-50 text-gray-500 ring-gray-200',
];
$badgeBase = 'inline-flex shrink-0 items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-semibold leading-5 ring-1 ring-inset';
// One size for every action in the card's action row.
$actionBase = 'inline-flex h-9 w-full sm:w-auto items-center justify-center gap-1.5 rounded-xl px-3.5 text-xs font-semibold transition';
$actionMuted = $actionBase.' cursor-default bg-gray-50 text-gray-400 ring-1 ring-inset ring-gray-200';
@endphp

@extends('layouts.portal')
@section('title', 'البرامج واللقاءات')

@section('content')
<div>
    <section class="mb-6 flex flex-wrap items-end justify-between gap-3 text-right">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-gray-900 sm:text-3xl">البرامج واللقاءات</h1>
            <p class="mt-2 max-w-2xl text-sm leading-relaxed text-gray-600">
                متابعة تسجيلاتك، مواعيد البرامج، التحضير، الحضور، ومجموعات الواتساب والشهادات في مكان واحد.
            </p>
        </div>
        <a
            href="{{ route('home') }}#programs"
            class="inline-flex shrink-0 items-center justify-center rounded-xl px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:opacity-95"
            style="background:#335483"
        >
            استكشف البرامج
        </a>
    </section>

@if (session('attendance_success'))
<div class="mb-4 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
    {{ session('attendance_success') }}
</div>
@endif

@if (session('attendance_error'))
<div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
    {{ session('attendance_error') }}
</div>
@endif

@if ($registrations->isEmpty())
    <x-portal.empty-state
        title="لا توجد برامج مسجّلة"
        description="لم تسجّل في أي برنامج تدريبي بعد. تصفّح البرامج المنشورة وسجّل عند توفر مقعد."
    >
        <a href="{{ route('home') }}#programs" class="inline-flex items-center justify-center rounded-xl px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:opacity-95" style="background:#335483">استكشف البرامج</a>
    </x-portal.empty-state>
@else
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
        <p>
            <span class="font-semibold text-slate-700 tabular-nums">{{ $registrations->total() }}</span>
            {{ $registrations->total() === 1 ? 'برنامج مسجّل' : 'برامج مسجّلة' }}
        </p>
    </div>

    <div class="portal-programs-card overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-sm">
        <x-portal.card-header variant="bar" />
        <ul class="divide-y divide-[#d7e2ee]" role="list">
        @foreach ($registrations as $reg)
        @php
            $sv = $reg->status->value;
            $program = $reg->trainingProgram;
            $isAccepted = in_array($sv, [
                RegistrationStatus::Approved->value,
                RegistrationStatus::Completed->value,
            ], true);
            $whatsappUrl = $isAccepted && $program
                ? TrainingProgramExtrasSupport::whatsappGroupUrlFor($program, auth()->user())
                : null;
            $programShowUrl = ($program && filled($program->slug))
                ? route('public.programs.show', $program)
                : null;
            $isInPersonToday = ($reg->today_prep_type ?? null) === \App\Enums\ProgramPrepDayType::InPerson;
            $isRemoteToday = ($reg->today_prep_type ?? null) === \App\Enums\ProgramPrepDayType::Remote;
            $attendancePass = $reg->attendance_pass ?? [];
            $liveSession = $reg->live_session ?? null;
            $canOpenAttendance = $isAccepted && $program;
            $attendanceModalId = null;
            if ($canOpenAttendance && $isInPersonToday) {
                $attendanceModalId = 'program-attendance-qr-'.$program->id;
            } elseif ($canOpenAttendance && $isRemoteToday) {
                $attendanceModalId = 'program-attendance-remote-'.$program->id;
            }
            $showQrModal = $canOpenAttendance && $isInPersonToday && ! empty($attendancePass['qr_data_uri']);
            $canRemoteCheckIn = $canOpenAttendance
                && $isRemoteToday
                && $liveSession !== null
                && $liveSession->isActive()
                && ! ($reg->today_present ?? false);
            $alreadyPresentToday = (bool) ($reg->today_present ?? false);
            $markedAtLabel = null;
            if ($alreadyPresentToday && $reg->today_marked_at) {
                $markedAt = $reg->today_marked_at->timezone(config('app.timezone'));
                $markedAtLabel = ar_date($markedAt, 'h:mm a');
            }
            $sessionEndedToday = (bool) ($reg->live_session_ended_today ?? false);

            $effectiveAttendance = $reg->effectiveAttendancePercentage();
            $scoreValue = $reg->score !== null ? (float) $reg->score : null;
            $attendanceOfHundred = $effectiveAttendance === null
                ? '—'
                : RegistrationEligibilitySupport::plainAmount($effectiveAttendance).' من 100';
            $programStartLabel = $program?->start_date ? ar_date($program->start_date) : '—';
            $competencyTrack = $program?->competency_track;
            $competencyLabel = $competencyTrack instanceof \App\Enums\CompetencyTrack
                ? $competencyTrack->label()
                : '—';
            $certificateCopy = RegistrationEligibilitySupport::beneficiaryCertificateCopy(
                $effectiveAttendance,
                $scoreValue,
                $isAccepted,
                $reg->certificate !== null,
            );
            $certificateProgress = ($program && $isAccepted && $reg->certificate === null)
                ? app(\App\Services\Certificates\ProgramCertificateProgress::class)->for($reg)
                : null;
            if ($certificateProgress !== null) {
                $certificateCopy = RegistrationEligibilitySupport::criteriaCertificateCopy($certificateProgress, $isAccepted, false);
            }
            $surveysBeforeDownload = app(\App\Services\Surveys\ProgramSurveyService::class)->asksSurveysBeforeCertificateDownload($program);
            $surveysByType = ($program?->surveys ?? collect())->keyBy(
                fn ($survey) => $survey->type instanceof SurveyType ? $survey->type->value : (string) $survey->type,
            );
            $surveySlots = [
                ['label' => 'الاستبيان القبلي', 'type' => SurveyType::Pre],
                ['label' => 'الاستبيان البعدي', 'type' => SurveyType::Post],
                ['label' => 'استبيان الرضا', 'type' => SurveyType::Satisfaction],
            ];

            $checkInLabel = $isInPersonToday ? 'رمز الحضور' : ($isRemoteToday ? 'تسجيل حضوري' : 'التحضير');
            $attendanceRounded = $effectiveAttendance === null ? null : (int) round(max(0, min(100, $effectiveAttendance)));
            $statusTone = match ($sv) {
                RegistrationStatus::Approved->value, RegistrationStatus::Completed->value => 'success',
                RegistrationStatus::Pending->value => 'warning',
                default => 'neutral',
            };
        @endphp

        <li>
            <article aria-label="{{ $program?->title ?? 'برنامج' }}">
                <div class="flex items-start gap-3 px-4 py-4 sm:gap-4 sm:px-5 sm:py-5">
                    <span class="mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#e9eff6] text-[#335483]" aria-hidden="true">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4.26 10.147a60.438 60.438 0 00-.491 6.347A48.627 48.627 0 0112 20.904a48.627 48.627 0 018.232-4.41 60.46 60.46 0 00-.491-6.347m-15.482 0a50.57 50.57 0 00-2.658-.813A59.906 59.906 0 0112 3.493a59.903 59.903 0 0110.399 5.84c-.896.248-1.783.52-2.658.814m-15.482 0A50.697 50.697 0 0112 13.489a50.702 50.702 0 017.74-3.342M6.75 15a.75.75 0 100-1.5.75.75 0 000 1.5zm0 0v-3.675A55.378 55.378 0 0112 8.443m-7.007 11.55A5.981 5.981 0 006.75 15.75v-1.5"/></svg>
                    </span>

                    <div class="min-w-0 flex-1 text-right">
                        <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-1.5">
                            @if ($programShowUrl)
                            <a href="{{ $programShowUrl }}" class="text-base font-bold leading-snug text-[#335483] transition hover:opacity-80">
                                {{ $program->title }}
                            </a>
                            @else
                            <h2 class="text-base font-bold leading-snug text-[#335483]">—</h2>
                            @endif
                            <span class="{{ $badgeBase }} {{ $badgeTones[$statusTone] }}" aria-label="حالة القبول: {{ $statusLabels[$sv] ?? $sv }}">
                                <span class="h-1.5 w-1.5 rounded-full bg-current" aria-hidden="true"></span>
                                {{ $statusLabels[$sv] ?? $sv }}
                            </span>
                        </div>

                        <dl class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-500">
                            <div class="flex items-center gap-1.5">
                                <svg class="h-3.5 w-3.5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"/></svg>
                                <dt>تاريخ البرنامج:</dt>
                                <dd class="font-semibold text-gray-700">{{ $programStartLabel }}</dd>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <svg class="h-3.5 w-3.5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 6.75V15m6-6v8.25m.503 3.498l4.875-2.437c.381-.19.622-.58.622-1.006V4.82c0-.836-.88-1.38-1.628-1.006l-3.869 1.934c-.317.159-.69.159-1.006 0L9.503 3.252a1.125 1.125 0 00-1.006 0L3.622 5.689C3.24 5.88 3 6.27 3 6.695V19.18c0 .836.88 1.38 1.628 1.006l3.869-1.934c.317-.159.69-.159 1.006 0l4.994 2.497c.317.158.69.158 1.006 0z"/></svg>
                                <dt>مسار الكفاءة:</dt>
                                <dd class="font-semibold text-gray-700">{{ $competencyLabel }}</dd>
                            </div>
                            @if ($programShowUrl)
                            <a href="{{ $programShowUrl }}" class="inline-flex items-center gap-1 font-semibold text-[#335483] transition hover:opacity-80">
                                تفاصيل البرنامج
                                <svg class="h-3.5 w-3.5 rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                            </a>
                            @endif
                        </dl>

                        <div class="mt-4 flex flex-wrap items-center gap-2">
                            @if ($whatsappUrl)
                            <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" class="{{ $actionBase }} text-white hover:opacity-95" style="background:#25D366">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.435 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
                                انضم لمجموعة البرنامج
                            </a>
                            @elseif ($isAccepted)
                            <span class="{{ $actionMuted }}"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.435 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg> رابط المجموعة غير متاح حاليًا</span>
                            @else
                            <span class="{{ $actionMuted }}"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.435 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg> رابط المجموعة يظهر بعد القبول</span>
                            @endif

                            @if ($canOpenAttendance && $showQrModal)
                            <button type="button" class="portal-attendance-open {{ $actionBase }} text-white hover:opacity-95" style="background:#335483" data-attendance-modal="{{ $attendanceModalId }}">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/></svg>
                                {{ $checkInLabel }}
                            </button>
                            @elseif ($canOpenAttendance && $isRemoteToday && $alreadyPresentToday)
                            <span class="{{ $actionBase }} bg-[#e6f5f6] text-[#16797e] ring-1 ring-inset ring-[#b8e0e2]">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.5 12.75l6 6 9-13.5"/></svg>
                                تم تسجيل حضورك{{ $markedAtLabel ? ' الساعة '.$markedAtLabel : '' }}
                            </span>
                            @elseif ($canOpenAttendance && $isRemoteToday && $canRemoteCheckIn)
                            <button type="button" class="portal-attendance-open {{ $actionBase }} text-white hover:opacity-95" style="background:#335483" data-attendance-modal="{{ $attendanceModalId }}">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.5 12.75l6 6 9-13.5"/></svg>
                                تسجيل حضوري
                            </button>
                            @elseif ($canOpenAttendance && $isRemoteToday && $sessionEndedToday)
                            <span class="{{ $actionMuted }}"><svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"/></svg> انتهت جلسة التحضير</span>
                            @elseif ($canOpenAttendance && $isRemoteToday)
                            <span class="{{ $actionMuted }}"><svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"/></svg> بانتظار فتح جلسة التحضير</span>
                            @elseif ($isAccepted)
                            <span class="{{ $actionMuted }}"><svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"/></svg> لا يوجد تحضير اليوم</span>
                            @endif

                            <button
                                type="button"
                                class="portal-card-toggle {{ $actionBase }} ms-auto text-[#335483] ring-1 ring-inset ring-[#c5d4e4] hover:bg-[#e9eff6]"
                                aria-expanded="false"
                                aria-controls="portal-card-extra-{{ $reg->id }}"
                                aria-label="تفاصيل التسجيل"
                            >
                                متابعة التقدّم
                                <svg data-chevron class="h-4 w-4 transition" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/></svg>
                            </button>
                        </div>

                        <div id="portal-card-extra-{{ $reg->id }}" class="mt-4 rounded-xl border border-[#e3eaf2] bg-[#f8fafc]" hidden>
                            <ul class="divide-y divide-[#e3eaf2] text-xs" role="list">
                                <li class="flex items-center justify-between gap-4 px-4 py-3">
                                    <span class="font-medium text-gray-600">الحضور</span>
                                    @if (($certificateProgress['total_links'] ?? 0) > 0)
                                    @php
                                        $linkAttended = $certificateProgress['attended_links'];
                                        $linkTotal = $certificateProgress['total_links'];
                                    @endphp
                                    <span class="flex items-center gap-2.5">
                                        <span class="hidden h-1.5 w-24 overflow-hidden rounded-full bg-[#e3eaf2] sm:block" aria-hidden="true">
                                            <span class="block h-full rounded-full bg-[#1a9399]" style="width: {{ (int) round($linkAttended / $linkTotal * 100) }}%"></span>
                                        </span>
                                        <span class="{{ $badgeBase }} {{ $badgeTones[$linkAttended === $linkTotal ? 'success' : 'info'] }}">حضرت {{ $linkAttended }} من {{ $linkTotal }}</span>
                                    </span>
                                    @elseif ($attendanceRounded === null)
                                    <span class="{{ $badgeBase }} {{ $badgeTones['neutral'] }}">لم يُرصد بعد</span>
                                    @else
                                    <span class="flex items-center gap-2.5">
                                        <span class="hidden h-1.5 w-24 overflow-hidden rounded-full bg-[#e3eaf2] sm:block" aria-hidden="true">
                                            <span class="block h-full rounded-full bg-[#1a9399]" style="width: {{ $attendanceRounded }}%"></span>
                                        </span>
                                        <span class="{{ $badgeBase }} {{ $badgeTones[$attendanceRounded >= 75 ? 'success' : 'info'] }} tabular-nums" title="{{ $attendanceOfHundred }}">{{ $attendanceRounded }}%</span>
                                    </span>
                                    @endif
                                </li>
                                @foreach ($surveySlots as $slot)
                                    @php
                                        $survey = $surveysByType->get($slot['type']->value);
                                        $surveyAnswered = $survey && ($answeredSurveyKeys ?? collect())->has($reg->id.':'.$survey->id);
                                        [$surveyText, $surveyTone] = match (true) {
                                            ! $survey => ['لا يوجد', 'neutral'],
                                            $surveyAnswered => ['مكتمل', 'success'],
                                            $slot['type'] !== SurveyType::Pre && $surveysBeforeDownload => ['قبل تحميل الشهادة', 'info'],
                                            default => ['غير مكتمل', 'warning'],
                                        };
                                    @endphp
                                    <li class="flex items-center justify-between gap-4 px-4 py-3">
                                        <span class="font-medium text-gray-600">{{ $slot['label'] }}</span>
                                        <span class="{{ $badgeBase }} {{ $badgeTones[$surveyTone] }}">{{ $surveyText }}</span>
                                    </li>
                                @endforeach
                                <li class="px-4 py-3">
                                    <div class="flex items-center justify-between gap-4">
                                        <span class="font-medium text-gray-600">الشهادة</span>
                                        <span class="flex items-center gap-2">
                                            @if ($reg->certificate?->downloadUrl())
                                            <a href="{{ $reg->certificate->downloadUrl() }}" target="_blank" rel="noopener noreferrer" class="inline-flex h-7 items-center rounded-lg px-3 text-[11px] font-semibold text-white transition hover:opacity-90" style="background:#335483">تحميل الشهادة</a>
                                            @endif
                                            <span class="{{ $badgeBase }} {{ $badgeTones[$certificateCopy['tone'] ?? 'neutral'] }}">{{ $certificateCopy['status'] }}</span>
                                        </span>
                                    </div>
                                    <p class="mt-1.5 text-[11px] leading-5 text-gray-500">{{ $certificateCopy['reason'] }}</p>
                                    @if (! empty($certificateCopy['items']))
                                    <ul class="mt-2 space-y-1.5" role="list">
                                        @foreach ($certificateCopy['items'] as $item)
                                        <li class="flex items-start gap-2 text-[11px] font-semibold leading-5 {{ $item['tone'] === 'warning' ? 'text-[#9a6a0b]' : 'text-gray-500' }}">
                                            <span class="mt-[7px] h-1.5 w-1.5 shrink-0 rounded-full bg-current" aria-hidden="true"></span>
                                            <span>{{ $item['text'] }}</span>
                                        </li>
                                        @endforeach
                                    </ul>
                                    @endif
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </article>
        </li>
        @endforeach
        </ul>
    </div>

    @if ($registrations->hasPages())
    <div class="mt-6 rounded-2xl border border-gray-100 bg-white px-5 py-4 shadow-sm">
        {{ $registrations->links() }}
    </div>
    @endif
@endif
</div>

@if ($registrations->isNotEmpty())
@push('styles')
<style>
    .portal-attendance-modal {
        position: fixed;
        inset: 0;
        z-index: 100;
        margin: auto;
        width: min(calc(100% - 2rem), 28rem);
        max-height: calc(100vh - 2rem);
        overflow: auto;
        border: 1px solid #c5d4e4;
        padding: 0;
        border-radius: 1rem;
        background: #fff;
        box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
    }

    .portal-attendance-modal::backdrop {
        background: rgba(15, 23, 42, 0.45);
    }
</style>
@endpush

@push('modals')
    @foreach ($registrations as $reg)
        @php
            $program = $reg->trainingProgram;
            if (! $program) {
                continue;
            }
            $sv = $reg->status->value;
            $isAccepted = in_array($sv, [
                \App\Enums\RegistrationStatus::Approved->value,
                \App\Enums\RegistrationStatus::Completed->value,
            ], true);
            if (! $isAccepted) {
                continue;
            }
            $isInPersonToday = ($reg->today_prep_type ?? null) === \App\Enums\ProgramPrepDayType::InPerson;
            $isRemoteToday = ($reg->today_prep_type ?? null) === \App\Enums\ProgramPrepDayType::Remote;
            $attendancePass = $reg->attendance_pass ?? [];
            $liveSession = $reg->live_session ?? null;
            $canRemoteCheckIn = $isRemoteToday
                && $liveSession !== null
                && $liveSession->isActive();
        @endphp
        @if ($isInPersonToday && ! empty($attendancePass['qr_data_uri']))
            <x-portal.program-attendance-qr-modal
                :program-id="$program->id"
                :qr-data-uri="$attendancePass['qr_data_uri']"
                :pass-code="$attendancePass['pass_code'] ?? null"
                :venue-label="$attendancePass['venue_label'] ?? null"
            />
        @elseif ($isRemoteToday)
            <x-portal.program-attendance-remote-modal
                :program-id="$program->id"
                :program-title="$program->title"
                :status-url="route('portal.programs.attendance.session', $program)"
                :check-in-url="route('portal.programs.attendance.check-in', $program)"
                :initial-active="$canRemoteCheckIn"
                :initial-expires-at-ms="$canRemoteCheckIn ? $liveSession->expires_at->getTimestamp() * 1000 : null"
            />
        @endif
    @endforeach
@endpush

@push('scripts')
<script>
(function () {
    function openPortalAttendanceModal(modalId) {
        var modal = document.getElementById(modalId);
        if (!modal || typeof modal.showModal !== 'function') {
            return;
        }
        modal.showModal();
    }

    document.querySelectorAll('.portal-attendance-open').forEach(function (button) {
        button.addEventListener('click', function () {
            openPortalAttendanceModal(button.dataset.attendanceModal);
        });
    });

    document.querySelectorAll('.portal-card-toggle').forEach(function (button) {
        button.addEventListener('click', function () {
            var panel = document.getElementById(button.getAttribute('aria-controls'));
            if (! panel) {
                return;
            }
            var open = button.getAttribute('aria-expanded') !== 'true';
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
            panel.hidden = ! open;
            var chevron = button.querySelector('[data-chevron]');
            if (chevron) {
                chevron.classList.toggle('rotate-180', open);
            }
        });
    });

    document.querySelectorAll('.portal-attendance-modal').forEach(function (modal) {
        modal.querySelectorAll('.portal-attendance-modal-close').forEach(function (closeBtn) {
            closeBtn.addEventListener('click', function () {
                modal.close();
            });
        });
        modal.addEventListener('click', function (event) {
            if (event.target === modal) {
                modal.close();
            }
        });

        var waiting = modal.querySelector('[data-portal-attendance-waiting]');
        var sessionBox = modal.querySelector('[data-portal-attendance-session]');
        if (waiting && sessionBox) {
            var observer = new MutationObserver(function () {
                waiting.hidden = !sessionBox.hidden;
            });
            observer.observe(sessionBox, { attributes: true, attributeFilter: ['hidden'] });
            waiting.hidden = !sessionBox.hidden;
        }
    });

    @if (! empty($openAttendanceProgramId))
    var qrModal = document.getElementById('program-attendance-qr-{{ $openAttendanceProgramId }}');
    var remoteModal = document.getElementById('program-attendance-remote-{{ $openAttendanceProgramId }}');
    if (qrModal && typeof qrModal.showModal === 'function') {
        qrModal.showModal();
    } else if (remoteModal && typeof remoteModal.showModal === 'function') {
        remoteModal.showModal();
    }
    @endif
})();
</script>
@endpush
@endif
@endsection
