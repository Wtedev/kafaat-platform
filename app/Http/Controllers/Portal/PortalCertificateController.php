<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Services\Surveys\ProgramSurveyService;
use Illuminate\Http\Request;

class PortalCertificateController extends Controller
{
    public function __invoke(Request $request, ProgramSurveyService $surveys)
    {
        $user = $request->user();

        $certificates = $user->certificates()
            ->with('certificateable')
            ->latest('issued_at')
            ->paginate(15);

        // Certificates still waiting for the post + satisfaction popup, keyed by certificate id.
        $pendingSurveys = $certificates->getCollection()
            ->mapWithKeys(fn (Certificate $certificate): array => [
                $certificate->getKey() => $surveys->pendingCertificateSurveys($certificate)['surveys'],
            ])
            ->filter(fn ($list) => $list->isNotEmpty());

        $openSurveyFor = $request->integer('survey') ?: null;

        return view('portal.certificates', compact('certificates', 'pendingSurveys', 'openSurveyFor'));
    }
}
