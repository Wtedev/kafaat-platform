@extends('layouts.portal')
@section('title', 'شهاداتي')
@section('content')
<h1 class="mb-6 text-2xl font-bold text-gray-900">شهاداتي</h1>

@if ($certificates->isEmpty())
<x-portal.empty-state
    title="لا توجد شهادات بعد"
    description="تُصدر الشهادات تلقائياً عند إكمال برنامج أو متطلبات تطوع حسب سياسة المنصة. أكمل تعلّمك أو حدّث ملفك ليتماشى مع المتطلبات."
>
    <a href="{{ route('home') }}#programs" class="inline-flex items-center justify-center rounded-xl px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:opacity-95" style="background:#335483">استكشف البرامج</a>
    <a href="{{ route('portal.competency') }}" class="inline-flex items-center justify-center rounded-xl px-5 py-2.5 text-sm font-semibold text-gray-700 ring-1 ring-gray-200 transition hover:bg-gray-50">طوّر صفحة الكفاءة</a>
</x-portal.empty-state>
@else
<div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
    @foreach ($certificates as $cert)
    @php
    $typeLabel = match(class_basename($cert->certificateable_type ?? '')) {
    'TrainingProgram' => 'برنامج تدريبي',
    'VolunteerOpportunity' => 'فرصة تطوعية',
    default => null,
    };
    $typeColor = match(class_basename($cert->certificateable_type ?? '')) {
    'TrainingProgram' => config('brand.classes.badge_secondary'),
    'VolunteerOpportunity' => config('brand.classes.badge_accent'),
    default => 'bg-gray-100 text-gray-600',
    };
    @endphp
    <div class="flex flex-col overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-sm">
        <x-portal.card-header variant="bar" />
        <div class="flex flex-col gap-3 p-5 pt-4">
        <div class="flex items-start justify-between gap-2">
            <div class="flex-1 min-w-0">
                @if ($typeLabel)
                <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium {{ $typeColor }} mb-1">
                    {{ $typeLabel }}
                </span>
                @endif
                <p class="text-sm font-semibold leading-snug text-[#335483]">
                    {{ optional($cert->certificateable)->title ?? 'شهادة' }}
                </p>
            </div>
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand-light text-brand" aria-hidden="true">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"/></svg>
            </span>
        </div>

        <div class="text-xs text-gray-500 space-y-1">
            <p>
                <span class="font-medium text-gray-600">رقم الشهادة:</span>
                <span class="font-mono">{{ $cert->certificate_number }}</span>
            </p>
            <p>
                <span class="font-medium text-gray-600">تاريخ الإصدار:</span>
                {{ $cert->issued_at?->format('Y/m/d') ?? '—' }}
            </p>
        </div>

        @if ($cert->downloadUrl() && isset($pendingSurveys[$cert->getKey()]))
        <button type="button" data-open-survey-popup="certificate-survey-{{ $cert->getKey() }}" class="mt-auto inline-flex items-center justify-center gap-1.5 rounded-xl px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:opacity-95" style="background:#335483">
            تحميل الشهادة
        </button>
        <x-surveys.popup
            :id="'certificate-survey-'.$cert->getKey()"
            :groups="$pendingSurveys[$cert->getKey()]->map(fn ($survey) => ['survey' => $survey, 'name' => 'surveys['.$survey->getKey().']'])->all()"
            kicker="تقييم البرنامج"
            :title="optional($cert->certificateable)->title ?? 'شهادتك'"
            intro="شهادتك جاهزة! قبل تحميلها، شاركنا رأيك في البرنامج وما أضافه لك."
            :action="route('portal.certificates.surveys', $cert)"
            submit-label="إرسال وتحميل الشهادة"
            :open="(int) $openSurveyFor === (int) $cert->getKey()"
        />
        @elseif ($cert->downloadUrl())
        <a href="{{ $cert->downloadUrl() }}" target="_blank" rel="noopener noreferrer" class="mt-auto inline-flex items-center justify-center gap-1.5 rounded-xl px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:opacity-95" style="background:#335483">
            تحميل الشهادة
        </a>
        @else
        <span class="mt-auto inline-flex items-center justify-center px-4 py-2 rounded-lg text-sm text-gray-400 border border-dashed border-gray-200">
            جاري إعداد الملف…
        </span>
        @endif

        <a href="{{ route('certificates.verify', $cert->verification_code) }}" target="_blank" class="text-center text-xs text-gray-400 hover:text-brand transition">
            رابط التحقق ↗
        </a>
        </div>
    </div>
    @endforeach
</div>

@if (session('certificate_download'))
<script>
document.addEventListener('DOMContentLoaded', function () {
    window.location.href = @json(session('certificate_download'));
});
</script>
@endif

@if ($certificates->hasPages())
<div class="mt-6">
    {{ $certificates->links() }}
</div>
@endif
@endif
@endsection
