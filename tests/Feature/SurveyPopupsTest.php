<?php

namespace Tests\Feature;

use App\Enums\ProgramStatus;
use App\Enums\RegistrationStatus;
use App\Enums\SurveyQuestionType;
use App\Enums\SurveyType;
use App\Models\Certificate;
use App\Models\Profile;
use App\Models\ProgramRegistration;
use App\Models\ProgramSurvey;
use App\Models\SurveyCompletion;
use App\Models\SurveyResponse;
use App\Models\TrainingProgram;
use App\Models\User;
use App\Services\Surveys\ProgramSurveyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ActsAsOtpVerifiedUser;
use Tests\Concerns\SeedsRbacRoles;
use Tests\TestCase;

class SurveyPopupsTest extends TestCase
{
    use ActsAsOtpVerifiedUser;
    use RefreshDatabase;
    use SeedsRbacRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbacRoles();
    }

    public function test_program_page_shows_the_pre_survey_popup_for_registration(): void
    {
        $user = $this->beneficiary();
        [$program] = $this->programWithSurveys();

        $this->actingAsOtpVerified($user)
            ->get(route('public.programs.show', $program))
            ->assertOk()
            ->assertSee('pre-survey-dialog', false)
            ->assertSee('data-gate-form="program-register-form"', false)
            ->assertSee('ما مستوى معرفتك؟');
    }

    public function test_pre_survey_popup_ignores_the_survey_window(): void
    {
        $user = $this->beneficiary();
        [$program, $pre] = $this->programWithSurveys();
        $pre->update(['opens_at' => now()->subDays(10), 'closes_at' => now()->subDay()]);

        $this->actingAsOtpVerified($user)
            ->get(route('public.programs.show', $program))
            ->assertOk()
            ->assertSee('pre-survey-dialog', false);
    }

    public function test_registration_requires_the_pre_survey_answers(): void
    {
        $user = $this->beneficiary();
        [$program, $pre] = $this->programWithSurveys();
        $question = $pre->questions()->firstOrFail();

        $this->actingAsOtpVerified($user)
            ->from(route('public.programs.show', $program))
            ->post(route('public.programs.register', $program), [
                'attendance_acknowledgement' => '1',
            ])
            ->assertSessionHasErrors('pre_survey.'.$question->id);

        $this->assertDatabaseCount('program_registrations', 0);
        $this->assertDatabaseCount('survey_responses', 0);
    }

    public function test_registration_saves_the_pre_survey_linked_to_the_pending_registration(): void
    {
        $user = $this->beneficiary();
        [$program, $pre] = $this->programWithSurveys();
        $question = $pre->questions()->firstOrFail();

        $this->actingAsOtpVerified($user)
            ->post(route('public.programs.register', $program), [
                'attendance_acknowledgement' => '1',
                'pre_survey' => [$question->id => 3],
            ])
            ->assertRedirect();

        $registration = ProgramRegistration::query()->firstOrFail();
        $response = SurveyResponse::query()->firstOrFail();
        $this->assertSame($pre->id, $response->program_survey_id);
        $this->assertSame($registration->id, $response->registration_id);
        $this->assertSame(3, $response->answers()->firstOrFail()->value['answer']);

        // The public pre link now reports it as already answered once the registration is approved.
        $registration->update(['status' => RegistrationStatus::Approved]);
        $this->assertTrue(app(ProgramSurveyService::class)->alreadyAnswered($pre, $registration));
    }

    public function test_program_without_pre_questions_registers_without_a_popup(): void
    {
        $user = $this->beneficiary();
        $program = $this->program();

        $this->actingAsOtpVerified($user)
            ->get(route('public.programs.show', $program))
            ->assertOk()
            ->assertDontSee('pre-survey-dialog', false);

        $this->actingAsOtpVerified($user)
            ->post(route('public.programs.register', $program), ['attendance_acknowledgement' => '1'])
            ->assertRedirect();

        $this->assertDatabaseCount('program_registrations', 1);
    }

    public function test_owner_must_answer_post_and_satisfaction_before_downloading(): void
    {
        Storage::fake('public');
        $user = $this->beneficiary();
        [$program, , $post, $satisfaction] = $this->programWithSurveys();
        $registration = $this->registration($program, $user, RegistrationStatus::Completed);
        $certificate = $this->certificate($program, $user);

        $this->actingAsOtpVerified($user)
            ->get(route('certificates.download', $certificate))
            ->assertRedirect(route('portal.certificates', ['survey' => $certificate->id]));

        $this->actingAsOtpVerified($user)
            ->get(route('portal.certificates', ['survey' => $certificate->id]))
            ->assertOk()
            ->assertSee('certificate-survey-'.$certificate->id, false)
            ->assertSee('ما مستوى معرفتك؟')
            ->assertSee('ما رأيك في البرنامج؟')
            ->assertSee('data-open-on-load', false);

        $postQuestion = $post->questions()->firstOrFail();
        $satisfactionQuestion = $satisfaction->questions()->firstOrFail();

        // Missing satisfaction answer: nothing is saved.
        $this->actingAsOtpVerified($user)
            ->from(route('portal.certificates'))
            ->post(route('portal.certificates.surveys', $certificate), [
                'surveys' => [$post->id => [$postQuestion->id => 5]],
            ])
            ->assertSessionHasErrors('surveys.'.$satisfaction->id.'.'.$satisfactionQuestion->id);
        $this->assertDatabaseCount('survey_responses', 0);

        $this->actingAsOtpVerified($user)
            ->post(route('portal.certificates.surveys', $certificate), [
                'surveys' => [
                    $post->id => [$postQuestion->id => 5],
                    $satisfaction->id => [$satisfactionQuestion->id => 'ممتاز'],
                ],
            ])
            ->assertRedirect(route('portal.certificates'))
            ->assertSessionHas('certificate_download', $certificate->downloadUrl());

        $this->assertSame($registration->id, SurveyResponse::query()->where('program_survey_id', $post->id)->value('registration_id'));
        // Satisfaction stays anonymous: response has no registration, completion is tracked separately.
        $this->assertNull(SurveyResponse::query()->where('program_survey_id', $satisfaction->id)->value('registration_id'));
        $this->assertTrue(SurveyCompletion::query()->where('program_survey_id', $satisfaction->id)->where('registration_id', $registration->id)->exists());

        $this->actingAsOtpVerified($user)
            ->get(route('certificates.download', $certificate))
            ->assertOk();
    }

    public function test_certificate_without_surveys_downloads_directly(): void
    {
        Storage::fake('public');
        $user = $this->beneficiary();
        $program = $this->program();
        $this->registration($program, $user, RegistrationStatus::Completed);
        $certificate = $this->certificate($program, $user);

        $this->actingAsOtpVerified($user)
            ->get(route('certificates.download', $certificate))
            ->assertOk();
    }

    /**
     * @return array{0: TrainingProgram, 1: ProgramSurvey, 2: ProgramSurvey, 3: ProgramSurvey}
     */
    private function programWithSurveys(): array
    {
        $program = $this->program();
        $service = app(ProgramSurveyService::class);
        $service->provisionFromScratch($program);
        $pre = $program->surveys()->where('type', SurveyType::Pre)->firstOrFail();
        $service->replaceQuestions($pre, [
            ['type' => SurveyQuestionType::Scale->value, 'prompt' => 'ما مستوى معرفتك؟', 'required' => true],
        ]);
        $satisfaction = $program->surveys()->where('type', SurveyType::Satisfaction)->firstOrFail();
        $service->replaceQuestions($satisfaction, [
            ['type' => SurveyQuestionType::Text->value, 'prompt' => 'ما رأيك في البرنامج؟', 'required' => true],
        ]);

        return [
            $program,
            $pre->fresh(),
            $program->surveys()->where('type', SurveyType::Post)->firstOrFail(),
            $satisfaction->fresh(),
        ];
    }

    private function program(): TrainingProgram
    {
        return TrainingProgram::query()->create([
            'title' => 'برنامج الاستبيانات',
            'slug' => 'popup-'.uniqid(),
            'status' => ProgramStatus::Published,
            'published_at' => now(),
            'start_date' => now()->addDays(5)->toDateString(),
            'end_date' => now()->addDays(10)->toDateString(),
            'registration_start' => now()->subDay()->toDateString(),
            'registration_end' => now()->addMonth()->toDateString(),
        ]);
    }

    private function beneficiary(): User
    {
        $user = User::factory()->create([
            'role_type' => 'beneficiary',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $user->assignRole('beneficiary');
        Profile::query()->firstOrCreate(['user_id' => $user->id]);

        return $user;
    }

    private function registration(TrainingProgram $program, User $user, RegistrationStatus $status): ProgramRegistration
    {
        return ProgramRegistration::query()->create([
            'training_program_id' => $program->id,
            'user_id' => $user->id,
            'status' => $status,
        ]);
    }

    private function certificate(TrainingProgram $program, User $user): Certificate
    {
        Storage::disk('public')->put('certificates/test.pdf', '%PDF-1.4 test');

        return Certificate::query()->create([
            'user_id' => $user->id,
            'certificateable_type' => TrainingProgram::class,
            'certificateable_id' => $program->id,
            'certificate_number' => 'KF-TEST-'.uniqid(),
            'verification_code' => uniqid('v'),
            'file_path' => 'certificates/test.pdf',
            'issued_at' => now(),
        ]);
    }
}
