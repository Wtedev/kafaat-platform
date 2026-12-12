<?php

namespace App\Services\Certificates;

use App\Enums\SurveyType;
use App\Models\ProgramAttendanceLink;
use App\Models\ProgramAttendanceMark;
use App\Models\ProgramRegistration;
use App\Models\ProgramSurvey;
use App\Services\Surveys\ProgramSurveyService;
use Illuminate\Support\Carbon;

/**
 * What a registration still lacks against the certificate criteria staff saved
 * in the program's certificates tab (attendance links + required surveys).
 * Same rules as ProgramCertificateEligibility, but item by item for the portal.
 */
final class ProgramCertificateProgress
{
    public function __construct(
        private readonly ProgramCertificateAutoIssuer $issuer,
        private readonly ProgramSurveyService $surveys,
    ) {}

    /**
     * Null when the program has no saved criteria.
     *
     * @return array{missed_links: list<string>, upcoming_links: list<string>, missing_surveys: list<SurveyType>, attended_links: int, total_links: int}|null
     */
    public function for(ProgramRegistration $registration, ?Carbon $now = null): ?array
    {
        $program = $registration->trainingProgram;
        if ($program === null) {
            return null;
        }

        [$linkIds, $surveyTypes] = $this->issuer->criteria($program);
        if ($linkIds === [] && $surveyTypes === []) {
            return null;
        }

        $now ??= now();
        $missed = [];
        $upcoming = [];
        $attended = 0;
        $total = 0;

        if ($linkIds !== []) {
            $links = ProgramAttendanceLink::query()
                ->where('training_program_id', $program->getKey())
                ->whereNull('cancelled_at')
                ->whereIn('id', $linkIds)
                ->orderBy('id')
                ->get();
            $total = $links->count();

            $marked = ProgramAttendanceMark::query()
                ->where('program_registration_id', $registration->getKey())
                ->whereIn('program_attendance_link_id', $links->modelKeys())
                ->pluck('program_attendance_link_id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            foreach ($links as $link) {
                if (in_array((int) $link->getKey(), $marked, true)) {
                    $attended++;

                    continue;
                }

                $name = trim((string) $link->name) !== '' ? trim((string) $link->name) : 'تحضير '.$link->getKey();
                $started = $link->opens_at !== null && $link->opens_at->lte($now);

                if ($started) {
                    $missed[] = $name;
                } else {
                    $upcoming[] = $name;
                }
            }
        }

        $missingSurveys = [];
        if ($surveyTypes !== []) {
            $surveys = ProgramSurvey::query()
                ->where('training_program_id', $program->getKey())
                ->whereIn('type', array_map(fn (SurveyType $type): string => $type->value, $surveyTypes))
                ->get()
                ->keyBy(fn (ProgramSurvey $survey): string => $survey->type->value);

            foreach ([SurveyType::Pre, SurveyType::Post, SurveyType::Satisfaction] as $type) {
                if (! in_array($type, $surveyTypes, true)) {
                    continue;
                }

                $survey = $surveys->get($type->value);
                $answered = $survey !== null && $this->surveys
                    ->whereRegistrationAnswered(ProgramRegistration::query()->whereKey($registration->getKey()), $survey)
                    ->exists();

                if (! $answered) {
                    $missingSurveys[] = $type;
                }
            }
        }

        return [
            'missed_links' => $missed,
            'upcoming_links' => $upcoming,
            'missing_surveys' => $missingSurveys,
            'attended_links' => $attended,
            'total_links' => $total,
        ];
    }
}
