<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Services\Surveys\ProgramSurveyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Stores the merged post + satisfaction popup answered before a certificate download.
 */
class PortalCertificateSurveyController extends Controller
{
    public function __invoke(Request $request, Certificate $certificate, ProgramSurveyService $surveys): RedirectResponse
    {
        abort_unless((int) $request->user()->id === (int) $certificate->user_id, 403);

        $pending = $surveys->pendingCertificateSurveys($certificate);
        $registration = $pending['registration'];

        if ($registration !== null) {
            $input = (array) $request->input('surveys', []);
            $packed = [];

            // Validate every survey first so nothing is saved when one part is incomplete.
            foreach ($pending['surveys'] as $survey) {
                $packed[$survey->getKey()] = $surveys->packAnswers(
                    $survey,
                    (array) ($input[$survey->getKey()] ?? []),
                    'surveys.'.$survey->getKey(),
                );
            }

            DB::transaction(function () use ($pending, $packed, $registration, $surveys): void {
                foreach ($pending['surveys'] as $survey) {
                    $surveys->recordFor($survey, $registration, $packed[$survey->getKey()]);
                }
            });
        }

        return redirect()
            ->route('portal.certificates')
            ->with('success', 'شكرًا لك، تم استلام إجاباتك. بدأ تحميل شهادتك.')
            ->with('certificate_download', $certificate->downloadUrl());
    }
}
