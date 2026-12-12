<?php

namespace App\Services\StaffUi;

use App\Enums\RegistrationStatus;
use App\Enums\SurveyType;
use App\Models\Certificate;
use App\Models\ProgramAttendanceLink;
use App\Models\ProgramAttendanceMark;
use App\Models\ProgramRegistration;
use App\Models\ProgramSurvey;
use App\Models\TrainingProgram;
use App\Services\Certificates\ProgramCertificateAutoIssuer;
use App\Services\Identity\IdentityNumberService;
use App\Support\ArabicText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The certificates tab: one row per accepted trainee with their check-in time on
 * every attendance day, their pre / post / satisfaction surveys, and their certificate.
 */
final class StaffProgramCertificates
{
    public const SURVEY_COLUMNS = [
        'pre' => 'استبيان قبلي',
        'post' => 'استبيان بعدي',
        'satisfaction' => 'استبيان الرضا',
    ];

    /**
     * @return Builder<ProgramRegistration>
     */
    public function rows(TrainingProgram $program, string $search = ''): Builder
    {
        $query = ProgramRegistration::query()
            ->where('training_program_id', $program->getKey())
            ->whereIn('program_registrations.status', [RegistrationStatus::Approved->value, RegistrationStatus::Completed->value])
            ->join('users', 'users.id', '=', 'program_registrations.user_id')
            ->orderBy('users.name')
            ->select('program_registrations.*')
            ->with('user:id,name');

        $search = trim($search);
        if ($search !== '') {
            $like = '%'.ArabicText::fold($search).'%';
            $digits = IdentityNumberService::normalize($search);
            $query->where(function (Builder $match) use ($like, $digits): void {
                foreach (['users.name', 'users.first_name', 'users.father_name', 'users.grandfather_name', 'users.family_name'] as $column) {
                    $match->orWhereRaw(ArabicText::sqlFoldColumn($column).' LIKE ?', [$like]);
                }
                // Identity numbers are stored hashed: a full 10-digit number matches exactly,
                // and four digits match the last four.
                if ($digits !== null && IdentityNumberService::isValidFormat($digits)) {
                    $match->orWhere('users.identity_number_lookup_hash', IdentityNumberService::generateLookupHash($digits));
                } elseif ($digits !== null && strlen($digits) === 4) {
                    $match->orWhere('users.identity_number_last4', $digits);
                }
            });
        }

        return $query;
    }

    /**
     * Attendance days in the order they were added.
     *
     * @return Collection<int, ProgramAttendanceLink>
     */
    public function days(TrainingProgram $program): Collection
    {
        return $program->attendanceLinks()->whereNull('cancelled_at')->orderBy('id')->get();
    }

    /**
     * Check-in time per registration and day: [registration_id][link_id] => Carbon.
     *
     * @param  list<int>  $registrationIds
     * @return array<int, array<int, Carbon>>
     */
    public function checkIns(Collection $days, array $registrationIds): array
    {
        if ($days->isEmpty() || $registrationIds === []) {
            return [];
        }

        $out = [];
        ProgramAttendanceMark::query()
            ->whereIn('program_attendance_link_id', $days->modelKeys())
            ->whereIn('program_registration_id', $registrationIds)
            ->get(['program_attendance_link_id', 'program_registration_id', 'attended_at'])
            ->each(function (ProgramAttendanceMark $mark) use (&$out): void {
                $out[(int) $mark->program_registration_id][(int) $mark->program_attendance_link_id] = $mark->attended_at;
            });

        return $out;
    }

    /**
     * The program's survey of each type, if it exists.
     *
     * @return array<string, ProgramSurvey|null>
     */
    public function surveys(TrainingProgram $program): array
    {
        $surveys = ProgramSurvey::query()->where('training_program_id', $program->getKey())->get()->keyBy(fn (ProgramSurvey $s) => $s->type?->value);

        return collect(array_keys(self::SURVEY_COLUMNS))
            ->mapWithKeys(fn (string $type) => [$type => $surveys->get($type)])
            ->all();
    }

    /**
     * When each registration answered each survey: [registration_id][type] => Carbon|true.
     * Answers saved before completion times were kept show as true.
     *
     * @param  array<string, ProgramSurvey|null>  $surveys
     * @param  list<int>  $registrationIds
     * @return array<int, array<string, Carbon|true>>
     */
    public function surveyAnswers(array $surveys, array $registrationIds): array
    {
        $byId = collect($surveys)->filter()->mapWithKeys(fn (ProgramSurvey $s, string $type) => [$s->getKey() => $type]);
        if ($byId->isEmpty() || $registrationIds === []) {
            return [];
        }

        $out = [];
        // Named answers keep their time on the response; anonymous ones on the completion row.
        foreach (['survey_responses' => 'created_at', 'survey_completions' => 'completed_at'] as $table => $column) {
            DB::table($table)
                ->whereIn('program_survey_id', $byId->keys()->all())
                ->whereIn('registration_id', $registrationIds)
                ->get(['program_survey_id', 'registration_id', $column.' as answered_at'])
                ->each(function (object $row) use (&$out, $byId): void {
                    $type = $byId[(int) $row->program_survey_id] ?? null;
                    if ($type === null) {
                        return;
                    }
                    $out[(int) $row->registration_id][$type] ??= $row->answered_at !== null
                        ? Carbon::parse($row->answered_at)
                        : true;
                });
        }

        return $out;
    }

    /**
     * Issued certificates keyed by user id.
     *
     * @return Collection<int, Certificate>
     */
    public function certificates(TrainingProgram $program): Collection
    {
        return Certificate::query()
            ->where('certificateable_type', $program->getMorphClass())
            ->where('certificateable_id', $program->getKey())
            ->get()
            ->keyBy('user_id');
    }

    /**
     * The tab as a plain table for Excel / PDF: the same columns the staff see,
     * for the chosen registrations (or every matching row when none is chosen).
     *
     * @param  list<int>  $registrationIds
     * @return array{headings: list<string>, rows: list<list<string>>}
     */
    public function exportTable(TrainingProgram $program, array $registrationIds, string $search = ''): array
    {
        $query = $this->rows($program, $search)->with('user:id,name,first_name,father_name,grandfather_name,family_name');
        if ($registrationIds !== []) {
            $query->whereIn('program_registrations.id', $registrationIds);
        }
        $registrations = $query->get();
        $ids = $registrations->pluck('id')->map(fn ($id) => (int) $id)->all();

        $days = $this->days($program);
        $checkIns = $this->checkIns($days, $ids);
        $surveys = $this->surveys($program);
        $answers = $this->surveyAnswers($surveys, $ids);
        $issued = $this->certificates($program);
        $criteria = $this->criteria($program);

        $tz = (string) config('app.timezone');
        $time = static fn (Carbon $at): string => en_digits(ar_date($at->copy()->timezone($tz), 'd MMM y')).' '.$at->copy()->timezone($tz)->format('H:i');

        $headings = ['المتدرب'];
        foreach ($days as $day) {
            $headings[] = (string) $day->name;
        }
        foreach (self::SURVEY_COLUMNS as $type => $label) {
            if ($surveys[$type] !== null) {
                $headings[] = $label;
            }
        }
        array_push($headings, 'الشهادة', 'رقم الشهادة', 'تاريخ الإصدار');

        $rows = [];
        foreach ($registrations as $registration) {
            $row = [(string) ($registration->user?->fullName() ?: $registration->user?->name ?: '—')];
            foreach ($days as $day) {
                $at = $checkIns[(int) $registration->id][(int) $day->id] ?? null;
                $row[] = $at instanceof Carbon ? $time($at) : 'لم يحضر';
            }
            foreach (array_keys(self::SURVEY_COLUMNS) as $type) {
                if ($surveys[$type] === null) {
                    continue;
                }
                $answer = $answers[(int) $registration->id][$type] ?? null;
                $row[] = match (true) {
                    $answer instanceof Carbon => $time($answer),
                    $answer === true => 'تمّت التعبئة',
                    default => 'لم يُعبَّأ',
                };
            }
            $certificate = $issued->get($registration->user_id);
            $row[] = $certificate ? 'مُصدرة' : self::notIssuedText($this->notIssuedReasons(
                $days,
                $checkIns[(int) $registration->id] ?? [],
                $surveys,
                $answers[(int) $registration->id] ?? [],
                $criteria,
            ));
            $row[] = (string) ($certificate?->certificate_number ?? '');
            $row[] = $certificate?->issued_at ? $time(Carbon::parse($certificate->issued_at)) : '';
            $rows[] = $row;
        }

        return ['headings' => $headings, 'rows' => $rows];
    }

    /** How each survey is named in a "not issued" reason. */
    public const SURVEY_NAMES = [
        'pre' => 'الاستبيان القبلي',
        'post' => 'الاستبيان البعدي',
        'satisfaction' => 'استبيان الرضا',
    ];

    /**
     * The certificate criteria saved in the program's certificates tab (auto
     * issuing), as [attendance day ids, survey type keys], or null when none are saved.
     *
     * @return array{0: list<int>, 1: list<string>}|null
     */
    public function criteria(TrainingProgram $program): ?array
    {
        [$links, $surveys] = app(ProgramCertificateAutoIssuer::class)->criteria($program);

        if ($links === [] && $surveys === []) {
            return null;
        }

        return [$links, array_map(fn (SurveyType $type): string => $type->value, $surveys)];
    }

    /**
     * Why a trainee's certificate has not been issued yet, from what the trainee
     * missed. When the program has saved certificate criteria, only those days and
     * surveys count. Otherwise every attendance day already held counts, plus the
     * pre-survey (post and satisfaction surveys are answered before downloading an
     * issued certificate). Days not held yet and a missing design are on the Kafaat
     * team's side, not the trainee's: an empty list means the trainee missed nothing
     * and the team has not issued the certificates yet.
     *
     * @param  Collection<int, ProgramAttendanceLink>  $days
     * @param  array<int, Carbon>  $marks  check-ins of this registration, keyed by day id
     * @param  array<string, ProgramSurvey|null>  $surveys
     * @param  array<string, Carbon|true>  $answers  this registration's answers, keyed by survey type
     * @param  array{0: list<int>, 1: list<string>}|null  $criteria
     * @return list<string>
     */
    public function notIssuedReasons(Collection $days, array $marks, array $surveys, array $answers, ?array $criteria = null): array
    {
        $reasons = [];
        $now = now();

        $absent = $days
            ->filter(fn (ProgramAttendanceLink $day): bool => ($criteria === null || in_array((int) $day->id, $criteria[0], true))
                && ! isset($marks[(int) $day->id])
                && $day->opens_at !== null
                && $day->opens_at->lessThanOrEqualTo($now))
            ->map(fn (ProgramAttendanceLink $day): string => (string) $day->name)
            ->values()
            ->all();

        if ($absent !== []) {
            $reasons[] = 'لم يحضر '.implode('، ', $absent);
        }

        $required = $criteria === null ? ['pre'] : $criteria[1];
        $missing = [];
        foreach (array_keys(self::SURVEY_NAMES) as $type) {
            if (in_array($type, $required, true) && ($surveys[$type] ?? null) !== null && ! isset($answers[$type])) {
                $missing[] = self::SURVEY_NAMES[$type];
            }
        }

        if ($missing !== []) {
            $reasons[] = 'لم يعبّئ '.implode(' و', $missing);
        }

        return $reasons;
    }

    public const TEAM_NOT_ISSUED = 'لم يتم إصدار الشهادات من فريق كفاءات بعد';

    /**
     * @param  list<string>  $reasons
     */
    public static function notIssuedText(array $reasons): string
    {
        return $reasons === []
            ? self::TEAM_NOT_ISSUED
            : 'لم تصدر بسبب: '.implode('، ', $reasons);
    }

    public function backgroundReady(TrainingProgram $program): bool
    {
        $path = $program->certificateTemplate()->value('background_path');

        return filled($path) && Storage::disk('public')->exists((string) $path);
    }

    public static function surveyType(string $key): ?SurveyType
    {
        return SurveyType::tryFrom($key);
    }
}
