<?php

namespace Tests\Feature\Portal;

use App\Enums\AttendanceMarkSource;
use App\Enums\CompetencyTrack;
use App\Enums\ProfileGender;
use App\Enums\ProgramDeliveryMode;
use App\Enums\ProgramStatus;
use App\Enums\RegistrationStatus;
use App\Enums\SurveyType;
use App\Models\Profile;
use App\Models\ProgramAttendanceLink;
use App\Models\ProgramAttendanceMark;
use App\Models\ProgramRegistration;
use App\Models\ProgramSurvey;
use App\Models\SurveyCompletion;
use App\Models\TrainingProgram;
use App\Models\User;
use App\Services\Certificates\ProgramCertificateProgress;
use App\Support\RegistrationEligibilitySupport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\ActsAsOtpVerifiedUser;
use Tests\Concerns\SeedsRbacRoles;
use Tests\TestCase;

class PortalCertificateCriteriaTest extends TestCase
{
    use ActsAsOtpVerifiedUser;
    use RefreshDatabase;
    use SeedsRbacRoles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRbacRoles();
        config(['app.timezone' => 'Asia/Riyadh']);
        Carbon::setTestNow(Carbon::parse('2026-12-22 09:00:00', 'Asia/Riyadh'));
    }

    public function test_card_lists_missed_days_and_missing_surveys(): void
    {
        [$user, $registration] = $this->forumWithMissedSecondDay();

        $progress = app(ProgramCertificateProgress::class)->for($registration->fresh());
        $this->assertSame(['اليوم الثاني'], $progress['missed_links']);
        $this->assertSame(['اليوم الثالث'], $progress['upcoming_links']);
        $this->assertSame([SurveyType::Post, SurveyType::Satisfaction], $progress['missing_surveys']);

        $html = $this->actingAsOtpVerified($user)->get(route('portal.programs'))->assertOk()->getContent();
        if ($dump = env('DUMP_PORTAL_HTML')) {
            file_put_contents($dump, $html);
        }

        $this->assertStringContainsString('غير مكتملة', $html);
        $this->assertStringContainsString('لإصدار الشهادة يلزم استكمال التالي:', $html);
        $this->assertStringContainsString('تحضير غير مكتمل: اليوم الثاني', $html);
        $this->assertStringContainsString('استبيان غير مكتمل: البعدي والرضا', $html);
        $this->assertStringContainsString('تحضير قادم: اليوم الثالث', $html);
        $this->assertStringContainsString('حضرت 1 من 3', $html);
        $this->assertStringNotContainsString('قيد الاحتساب', $html);
    }

    public function test_before_download_label_only_for_programs_created_after_the_popup(): void
    {
        [$user, $registration] = $this->forumWithMissedSecondDay();

        $html = $this->actingAsOtpVerified($user)->get(route('portal.programs'))->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'قبل تحميل الشهادة'));

        $registration->trainingProgram->forceFill(['created_at' => '2026-11-20 10:00:00'])->saveQuietly();

        $html = $this->actingAsOtpVerified($user)->get(route('portal.programs'))->assertOk()->getContent();
        $this->assertStringNotContainsString('قبل تحميل الشهادة', $html);
        $this->assertSame(2, substr_count($html, '>غير مكتمل<'));
    }

    public function test_copy_when_everything_is_done_or_only_upcoming_remains(): void
    {
        $done = RegistrationEligibilitySupport::criteriaCertificateCopy(['missed_links' => [], 'upcoming_links' => [], 'missing_surveys' => [], 'attended_links' => 0, 'total_links' => 0], true, false);
        $this->assertSame('مستحقة', $done['status']);

        $upcoming = RegistrationEligibilitySupport::criteriaCertificateCopy(['missed_links' => [], 'upcoming_links' => ['اليوم الثاني', 'اليوم الثالث'], 'missing_surveys' => [], 'attended_links' => 1, 'total_links' => 3], true, false);
        $this->assertSame('قيد الاستكمال', $upcoming['status']);
        $this->assertSame('تحضير قادم: اليوم الثاني واليوم الثالث', $upcoming['items'][0]['text']);

        $three = RegistrationEligibilitySupport::criteriaCertificateCopy(['missed_links' => [], 'upcoming_links' => [], 'missing_surveys' => [SurveyType::Pre, SurveyType::Post, SurveyType::Satisfaction], 'attended_links' => 0, 'total_links' => 0], true, false);
        $this->assertSame('استبيان غير مكتمل: القبلي، البعدي والرضا', $three['items'][0]['text']);
    }

    /**
     * @return array{0: User, 1: ProgramRegistration}
     */
    private function forumWithMissedSecondDay(): array
    {
        $user = User::factory()->create(['name' => 'جود المذن', 'role_type' => 'beneficiary', 'is_active' => true, 'email_verified_at' => now(), 'notification_prefs_set_at' => now()]);
        $user->assignRole('beneficiary');
        Profile::query()->updateOrCreate(['user_id' => $user->id], ['gender' => ProfileGender::Female, 'membership_type' => 'beneficiary']);

        $program = TrainingProgram::query()->create([
            'title' => 'ملتقى تحليل البيانات 2', 'slug' => 'forum-'.uniqid(), 'status' => ProgramStatus::Published, 'published_at' => now(),
            'delivery_mode' => ProgramDeliveryMode::Remote, 'competency_track' => CompetencyTrack::cases()[0],
            'start_date' => '2026-12-20', 'end_date' => '2026-12-22',
            'whatsapp_groups_enabled' => true, 'whatsapp_group_male' => 'https://t.me/m', 'whatsapp_group_female' => 'https://t.me/f',
        ]);

        $day1 = ProgramAttendanceLink::query()->create(['training_program_id' => $program->id, 'name' => 'اليوم الأول', 'opens_at' => '2026-12-20 18:00:00', 'closes_at' => '2026-12-20 18:15:00']);
        $day2 = ProgramAttendanceLink::query()->create(['training_program_id' => $program->id, 'name' => 'اليوم الثاني', 'opens_at' => '2026-12-21 18:00:00', 'closes_at' => '2026-12-21 18:15:00']);
        $day3 = ProgramAttendanceLink::query()->create(['training_program_id' => $program->id, 'name' => 'اليوم الثالث']);

        $registration = ProgramRegistration::query()->create(['user_id' => $user->id, 'training_program_id' => $program->id, 'status' => RegistrationStatus::Approved]);
        ProgramAttendanceMark::query()->create(['program_attendance_link_id' => $day1->id, 'program_registration_id' => $registration->id, 'attended_at' => '2026-12-20 18:05:00', 'source' => AttendanceMarkSource::Self]);

        foreach ([SurveyType::Pre, SurveyType::Post, SurveyType::Satisfaction] as $type) {
            $survey = ProgramSurvey::query()->create(['training_program_id' => $program->id, 'type' => $type, 'is_anonymous' => true, 'opens_at' => now()->subDays(5), 'closes_at' => now()->addDays(5)]);
            if ($type === SurveyType::Pre) {
                SurveyCompletion::query()->create(['program_survey_id' => $survey->id, 'registration_id' => $registration->id]);
            }
        }

        $program->forceFill(['certificate_auto_criteria' => [
            'attendance_link_ids' => [$day1->id, $day2->id, $day3->id],
            'survey_types' => [SurveyType::Post->value, SurveyType::Satisfaction->value],
        ]])->save();

        return [$user, $registration];
    }
}
