<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\ProgramSurvey;
use Illuminate\View\View;

/**
 * Old shared survey links (/s/{token}).
 *
 * Program surveys are no longer answered from a link: the pre survey appears
 * while the beneficiary requests registration, and the post + satisfaction
 * surveys appear before the certificate download. Links that were already
 * shared show a "not available" page instead of a form.
 */
class PublicSurveyController extends Controller
{
    public function show(string $publicToken): View
    {
        return $this->unavailable($publicToken);
    }

    public function identify(string $publicToken): View
    {
        return $this->unavailable($publicToken);
    }

    public function confirm(string $publicToken): View
    {
        return $this->unavailable($publicToken);
    }

    public function submit(string $publicToken): View
    {
        return $this->unavailable($publicToken);
    }

    private function unavailable(string $publicToken): View
    {
        ProgramSurvey::query()->where('public_token', $publicToken)->firstOrFail();

        return view('public.surveys.show', [
            'step' => 'unavailable',
            'survey' => null,
            'turnstileSiteKey' => null,
        ]);
    }
}
