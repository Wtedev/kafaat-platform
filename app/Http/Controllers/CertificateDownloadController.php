<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Services\Surveys\ProgramSurveyService;
use App\Services\UserActivityLogger;
use App\Support\PublicDiskPath;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CertificateDownloadController extends Controller
{
    /**
     * Stream the certificate PDF from storage (no dependency on the public/storage symlink).
     */
    public function __invoke(Request $request, Certificate $certificate, ProgramSurveyService $surveys): StreamedResponse|RedirectResponse
    {
        $this->authorize('download', $certificate);

        // The owner answers the post + satisfaction surveys before downloading. Staff downloads are not gated.
        if ($request->user() !== null
            && (int) $request->user()->id === (int) $certificate->user_id
            && $surveys->pendingCertificateSurveys($certificate)['surveys']->isNotEmpty()) {
            return redirect()
                ->route('portal.certificates', ['survey' => $certificate->getKey()])
                ->with('error', ProgramSurveyService::CERTIFICATE_SURVEYS_REQUIRED_MESSAGE);
        }

        $relative = PublicDiskPath::normalize($certificate->file_path);
        if ($relative === null || str_starts_with($relative, 'http://') || str_starts_with($relative, 'https://')) {
            abort(404);
        }

        if (! Storage::disk('public')->exists($relative)) {
            abort(404);
        }

        $user = $request->user();
        if ($user !== null) {
            UserActivityLogger::logCertificateDownload($user, $certificate->certificate_number);
        }

        $filename = $certificate->certificate_number.'.pdf';

        return Storage::disk('public')->download($relative, $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }
}
