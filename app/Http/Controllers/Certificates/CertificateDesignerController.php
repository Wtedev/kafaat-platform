<?php

namespace App\Http\Controllers\Certificates;

use App\Enums\CertificateFieldKey;
use App\Filament\Resources\TrainingProgramResource\RelationManagers\ProgramRegistrationCertificatesRelationManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Certificates\SaveCertificateDesignRequest;
use App\Http\Requests\Certificates\StoreCertificateBackgroundRequest;
use App\Http\Requests\Certificates\StoreCertificateLogoRequest;
use App\Models\TrainingProgram;
use App\Services\CertificatePdfService;
use App\Services\Certificates\CertificateDefaultDesign;
use App\Services\Certificates\CertificateDesignService;
use App\Services\Certificates\CertificateFieldValues;
use App\Services\Certificates\CertificateQr;
use App\Support\PublicDiskPath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class CertificateDesignerController extends Controller
{
    public function __construct(
        private readonly CertificateDesignService $designs,
    ) {}

    public function edit(Request $request, TrainingProgram $program): View
    {
        $this->authorizeDesigner($request, $program);
        $program->loadMissing('certificateTemplate');
        $template = $program->certificateTemplate;
        $elements = CertificateDefaultDesign::resolve($program)?->elements ?? $template?->elements ?? [];
        $samples = CertificateFieldValues::forPreview($program);

        return view('certificate-designer.edit', [
            'program' => $program,
            'backUrl' => $this->certificatesTabUrl($program),
            'designer' => [
                'saveUrl' => route('certificate-designer.update', $program),
                'backgroundUrl' => route('certificate-designer.background', $program),
                'previewUrl' => route('certificate-designer.preview', $program),
                'previewPageUrl' => route('certificate-designer.preview-page', $program),
                'samples' => $samples,
                'qrDataUri' => CertificateQr::dataUri($samples[CertificateFieldKey::VerificationQr->value]),
                'elements' => $elements,
                'official' => [
                    'active' => CertificateDefaultDesign::usesOfficialBackground($template),
                    'backgroundUrl' => CertificateDefaultDesign::backgroundUrl(null, $program),
                    'elements' => CertificateDefaultDesign::elements($program),
                    'optionalElements' => CertificateDefaultDesign::optionalElements(),
                    // Without the hours, which the designer adds itself as staff type them.
                    'presets' => CertificateDefaultDesign::presets($program, null),
                    'defaultPreset' => CertificateDefaultDesign::DEFAULT_PRESET,
                    'hoursDetails' => CertificateDefaultDesign::HOURS_DETAILS,
                ],
                'tokens' => CertificateFieldValues::tokens(),
                'logoStoreUrl' => route('certificate-designer.logo', $program),
                'logoUrl' => PublicDiskPath::url($template?->logo_path),
                'logoHeightMm' => CertificatePdfService::LOGO_HEIGHT_MM,
                'hours' => $template?->hours,
                'programDates' => [
                    'start_date' => $program->start_date?->toDateString(),
                    'end_date' => $program->end_date?->toDateString(),
                ],
                'backgroundUrlImage' => CertificateDefaultDesign::backgroundUrl($template, $program),
                'fields' => array_map(
                    fn (CertificateFieldKey $field): array => [
                        'key' => $field->value,
                        'label' => $field->label(),
                        'qr' => $field->isQr(),
                        'editable' => $field->isEditableText(),
                        'programName' => $field->printsProgramName(),
                        'lines' => $field->maxLines(),
                        'lineHeight' => $field->lineHeight(),
                    ],
                    CertificateFieldKey::cases(),
                ),
            ],
        ]);
    }

    public function update(SaveCertificateDesignRequest $request, TrainingProgram $program): JsonResponse
    {
        $this->authorizeDesigner($request, $program);

        $template = $this->designs->save(
            $program,
            $request->user(),
            $request->input('hours'),
            $request->input('elements', []),
            $request->boolean('official_background'),
        );

        return response()->json([
            'message' => 'تم حفظ تصميم الشهادة.',
            'hours' => $template->hours,
        ]);
    }

    public function background(StoreCertificateBackgroundRequest $request, TrainingProgram $program): JsonResponse
    {
        $this->authorizeDesigner($request, $program);

        $template = $this->designs->storeBackground(
            $program,
            $request->user(),
            $request->file('background'),
        );

        return response()->json([
            'message' => 'تم رفع خلفية الشهادة.',
            'backgroundUrl' => PublicDiskPath::url($template->background_path),
        ]);
    }

    public function storeLogo(StoreCertificateLogoRequest $request, TrainingProgram $program): JsonResponse
    {
        $this->authorizeDesigner($request, $program);

        $template = $this->designs->storeLogo($program, $request->user(), $request->file('logo'));

        return response()->json([
            'message' => 'تم رفع شعار البرنامج.',
            'logoUrl' => PublicDiskPath::url($template->logo_path),
        ]);
    }

    public function removeLogo(Request $request, TrainingProgram $program): JsonResponse
    {
        $this->authorizeDesigner($request, $program);
        $this->designs->removeLogo($program, $request->user());

        return response()->json(['message' => 'أُزيل الشعار، ويظهر اسم البرنامج مكانه.']);
    }

    public function preview(Request $request, TrainingProgram $program): Response
    {
        $this->authorizeDesigner($request, $program);

        return app(CertificatePdfService::class)->previewResponse($program);
    }

    public function previewPage(Request $request, TrainingProgram $program): View
    {
        $this->authorizeDesigner($request, $program);

        return view('certificate-designer.preview', [
            'program' => $program,
            'pdfUrl' => route('certificate-designer.preview', $program),
        ]);
    }

    private function authorizeDesigner(Request $request, TrainingProgram $program): void
    {
        abort_unless($request->user()?->can('designCertificate', $program) ?? false, 403);
    }

    private function certificatesTabUrl(TrainingProgram $program): string
    {
        return url('/admin/training-programs/'.$program->getKey())
            .'?relation='.ProgramRegistrationCertificatesRelationManager::TAB_KEY;
    }
}
