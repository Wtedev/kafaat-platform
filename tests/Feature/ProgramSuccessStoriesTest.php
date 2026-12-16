<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\ProgramActivityAction;
use App\Enums\ProgramStatus;
use App\Enums\RegistrationStatus;
use App\Enums\SuccessStoryStatus;
use App\Enums\TrainingProgramKind;
use App\Models\ProgramActivity;
use App\Models\ProgramRegistration;
use App\Models\ProgramSuccessStory;
use App\Models\TrainingProgram;
use App\Models\User;
use App\Services\Rbac\RbacCatalog;
use App\Support\Auth\SafeLoginReturnUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsOtpVerifiedUser;
use Tests\Concerns\SeedsRbacRoles;
use Tests\TestCase;

class ProgramSuccessStoriesTest extends TestCase
{
    use ActsAsOtpVerifiedUser;
    use RefreshDatabase;
    use SeedsRbacRoles;

    private const BODY = 'تعلمت في البرنامج تحليل البيانات وطبقته في عملي من أول أسبوع.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbacRoles();
        config([
            'staff_ui.maintenance' => false,
            'staff_ui.ready_modules' => ['training'],
        ]);
    }

    // ─── Writing ──────────────────────────────────────────────────────────────

    public function test_visitor_is_asked_to_sign_in_and_comes_back_to_the_story_page(): void
    {
        $program = $this->program();
        $path = route('public.programs.story', $program->slug, false);

        $this->get($path)
            ->assertOk()
            ->assertSee('تسجيل الدخول لكتابة قصتي')
            ->assertSee(route('login', ['return' => $path]), false)
            ->assertDontSee('data-story-form', false);

        $this->get(route('login', ['return' => $path]))->assertOk();
        $this->assertSame($path, session(SafeLoginReturnUrl::SESSION_KEY));
    }

    public function test_return_url_accepts_only_the_story_page_of_a_published_program(): void
    {
        $published = $this->program();
        $draft = $this->program(['status' => ProgramStatus::Draft]);

        $this->assertNotNull(SafeLoginReturnUrl::sanitize('/programs/'.$published->slug.'/success-story'));
        $this->assertNull(SafeLoginReturnUrl::sanitize('/programs/'.$draft->slug.'/success-story'));
        $this->assertNull(SafeLoginReturnUrl::sanitize('/programs/'.$published->slug.'/register'));
        $this->assertNull(SafeLoginReturnUrl::sanitize('/programs/'.$published->slug.'/success-story/more'));
    }

    public function test_visitor_cannot_submit_a_story(): void
    {
        $this->post(route('public.programs.story.store', $this->program()->slug), $this->input())
            ->assertRedirect(route('login'));

        $this->assertDatabaseCount('program_success_stories', 0);
    }

    public function test_accepted_beneficiary_submits_a_story_that_waits_for_approval(): void
    {
        $program = $this->program();
        $user = $this->accepted($program);

        $this->actingAsOtpVerified($user)
            ->get(route('public.programs.story', $program->slug))
            ->assertOk()
            ->assertSeeInOrder(['ماذا أضاف لك البرنامج؟', 'تقييمك للبرنامج', 'إرسال القصة']);

        $this->actingAsOtpVerified($user)
            ->post(route('public.programs.story.store', $program->slug), $this->input(['rating' => 4]))
            ->assertRedirect(route('public.programs.story', $program->slug));

        $story = ProgramSuccessStory::query()->firstOrFail();
        $this->assertSame(SuccessStoryStatus::Pending, $story->status);
        $this->assertSame(4, $story->rating);
        $this->assertNotNull($story->consented_at);

        $this->actingAsOtpVerified($user)
            ->get(route('public.programs.story', $program->slug))
            ->assertSee('وصلتنا قصتك');

        $this->get(route('public.programs.show', $program->slug))
            ->assertOk()
            ->assertDontSee(self::BODY)
            ->assertDontSee('قصص نجاح المستفيدين');

        $this->assertTrue(ProgramActivity::query()->where('action', ProgramActivityAction::StorySubmitted->value)->exists());
    }

    public function test_comment_rating_and_consent_are_required(): void
    {
        $program = $this->program();
        $user = $this->accepted($program);

        foreach ([
            'story' => ['story' => ''],
            'rating' => ['rating' => null],
            'consent' => ['consent' => null],
        ] as $field => $override) {
            $this->actingAsOtpVerified($user)
                ->post(route('public.programs.story.store', $program->slug), $this->input($override))
                ->assertSessionHasErrorsIn('story', $field);
        }

        foreach ([0, 6, 'five'] as $rating) {
            $this->actingAsOtpVerified($user)
                ->post(route('public.programs.story.store', $program->slug), $this->input(['rating' => $rating]))
                ->assertSessionHasErrorsIn('story', 'rating');
        }

        $this->assertDatabaseCount('program_success_stories', 0);
    }

    public function test_form_errors_show_on_the_form_and_not_in_the_support_widget(): void
    {
        $program = $this->program();
        $url = route('public.programs.story', $program->slug);
        $message = 'اختر تقييمك للبرنامج من 5 نجوم.';

        $html = $this->actingAsOtpVerified($this->accepted($program))
            ->from($url)
            ->followingRedirects()
            ->post(route('public.programs.story.store', $program->slug), $this->input(['rating' => null]))
            ->assertOk()
            ->assertSee(self::BODY)
            ->getContent();

        $this->assertSame(1, substr_count((string) $html, $message));
        $this->assertSame(1, substr_count((string) $html, self::BODY));
    }

    public function test_only_accepted_registrants_may_write(): void
    {
        $program = $this->program();

        foreach ([null, RegistrationStatus::Pending, RegistrationStatus::Rejected, RegistrationStatus::Cancelled] as $status) {
            $user = $this->beneficiary();
            if ($status !== null) {
                $this->register($program, $user, $status);
            }

            $this->actingAsOtpVerified($user)
                ->get(route('public.programs.story', $program->slug))
                ->assertOk()
                ->assertSee('كتابة القصة للمقبولين في البرنامج')
                ->assertDontSee('data-story-form', false);

            $this->actingAsOtpVerified($user)
                ->post(route('public.programs.story.store', $program->slug), $this->input())
                ->assertForbidden();
        }
    }

    public function test_declined_story_can_be_rewritten_but_a_published_one_cannot(): void
    {
        $program = $this->program();
        $user = $this->accepted($program);
        $story = $this->story($program, $user, SuccessStoryStatus::Declined);

        $this->actingAsOtpVerified($user)
            ->post(route('public.programs.story.store', $program->slug), $this->input(['story' => 'نص جديد أوضح عن أثر البرنامج عليّ.']))
            ->assertRedirect();

        $story->refresh();
        $this->assertSame(SuccessStoryStatus::Pending, $story->status);
        $this->assertNull($story->reviewed_by);
        $this->assertDatabaseCount('program_success_stories', 1);

        $story->update(['status' => SuccessStoryStatus::Published]);
        $this->actingAsOtpVerified($user)
            ->post(route('public.programs.story.store', $program->slug), $this->input(['story' => 'محاولة تعديل بعد النشر في الصفحة.']))
            ->assertSessionHas('error');

        $this->assertSame('نص جديد أوضح عن أثر البرنامج عليّ.', $story->refresh()->body);
    }

    public function test_story_page_is_missing_for_unpublished_programs(): void
    {
        $this->get(route('public.programs.story', $this->program(['status' => ProgramStatus::Draft])->slug))->assertNotFound();
    }

    // ─── Public program page ──────────────────────────────────────────────────

    public function test_program_page_shows_published_stories_with_a_short_name_and_escaped_text(): void
    {
        $program = $this->program();
        $writer = $this->accepted($program, ['name' => 'ريما سعد محمد السلامة', 'first_name' => 'ريما', 'father_name' => 'سعد', 'grandfather_name' => 'محمد', 'family_name' => 'السلامة']);
        $this->story($program, $writer, SuccessStoryStatus::Published, ['body' => 'قصة منشورة <script>alert(1)</script>']);
        $this->story($program, $this->accepted($program), SuccessStoryStatus::Pending, ['body' => 'قصة تنتظر']);
        $this->story($program, $this->accepted($program), SuccessStoryStatus::Declined, ['body' => 'قصة مرفوضة']);

        $this->get(route('public.programs.show', $program->slug))
            ->assertOk()
            ->assertSee('قصص نجاح المستفيدين')
            ->assertSee('ريما السلامة')
            ->assertDontSee('ريما سعد محمد السلامة')
            ->assertSee('قصة منشورة &lt;script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('قصة تنتظر')
            ->assertDontSee('قصة مرفوضة')
            ->assertDontSee('اكتب قصتك');
    }

    public function test_cards_say_how_long_ago_the_story_was_written(): void
    {
        $program = $this->program();
        $story = $this->story($program, $this->accepted($program), SuccessStoryStatus::Published, ['submitted_at' => now()->subDays(3)]);

        $this->get(route('public.programs.show', $program->slug))->assertSee('منذ 3 أيام');

        $story->update(['submitted_at' => now()]);
        $this->get(route('public.programs.show', $program->slug))->assertSee('الآن')->assertDontSee('منذ 0');
    }

    public function test_write_button_shows_only_to_accepted_people_without_a_story(): void
    {
        $program = $this->program();
        $writer = $this->accepted($program);
        $this->story($program, $writer, SuccessStoryStatus::Published);

        $this->actingAsOtpVerified($this->accepted($program))
            ->get(route('public.programs.show', $program->slug))
            ->assertSee('اكتب قصتك');

        $this->actingAsOtpVerified($writer)
            ->get(route('public.programs.show', $program->slug))
            ->assertDontSee('اكتب قصتك');
    }

    public function test_stories_of_closed_accounts_disappear_from_the_page(): void
    {
        $program = $this->program();
        $writer = $this->accepted($program);
        $this->story($program, $writer, SuccessStoryStatus::Published);
        $writer->forceFill(['account_status' => AccountStatus::Inactive])->saveQuietly();

        $this->get(route('public.programs.show', $program->slug))
            ->assertOk()
            ->assertDontSee(self::BODY);
    }

    // ─── Staff tab ────────────────────────────────────────────────────────────

    public function test_staff_tab_shows_the_link_stories_and_pending_count(): void
    {
        $program = $this->program();
        $this->story($program, $this->accepted($program), SuccessStoryStatus::Pending);

        $this->actingAsOtpVerified($this->admin())
            ->get(route('staff-ui.programs.tab', [$program, 'stories']))
            ->assertOk()
            ->assertSee(route('public.programs.story', $program->slug), false)
            ->assertSee('https://wa.me/?text=', false)
            ->assertSee(self::BODY)
            ->assertSee('اعتماد ونشر')
            ->assertSee('عدم الاعتماد')
            ->assertSee('sui-count', false);
    }

    public function test_staff_publish_then_unpublish_a_story(): void
    {
        $program = $this->program();
        $story = $this->story($program, $this->accepted($program), SuccessStoryStatus::Pending);
        $admin = $this->admin();

        $this->actingAsOtpVerified($admin)
            ->post(route('staff-ui.programs.stories.review', [$program, $story]), ['decision' => 'published', 'fingerprint' => $story->fingerprint()])
            ->assertRedirect(route('staff-ui.programs.tab', [$program, 'stories']))
            ->assertSessionHas('status');

        $this->assertSame(SuccessStoryStatus::Published, $story->refresh()->status);
        $this->assertSame($admin->id, $story->reviewed_by);
        $this->get(route('public.programs.show', $program->slug))->assertSee(self::BODY);

        $this->actingAsOtpVerified($admin)
            ->post(route('staff-ui.programs.stories.review', [$program, $story]), ['decision' => 'declined', 'fingerprint' => $story->fingerprint()])
            ->assertRedirect();

        $this->get(route('public.programs.show', $program->slug))->assertDontSee(self::BODY);
        $this->assertTrue(ProgramActivity::query()->where('action', ProgramActivityAction::StoryPublished->value)->where('actor_id', $admin->id)->exists());
        $this->assertTrue(ProgramActivity::query()->where('action', ProgramActivityAction::StoryDeclined->value)->exists());
    }

    public function test_a_story_edited_after_staff_read_it_is_not_published(): void
    {
        $program = $this->program();
        $story = $this->story($program, $this->accepted($program), SuccessStoryStatus::Pending);
        $seen = $story->fingerprint();
        $story->update(['body' => 'نص مختلف لم يقرأه الموظف بعد.']);

        $this->actingAsOtpVerified($this->admin())
            ->post(route('staff-ui.programs.stories.review', [$program, $story]), ['decision' => 'published', 'fingerprint' => $seen])
            ->assertSessionHasErrors('status');

        $this->assertSame(SuccessStoryStatus::Pending, $story->refresh()->status);
    }

    public function test_review_needs_update_permission_and_the_right_program(): void
    {
        $program = $this->program();
        $story = $this->story($program, $this->accepted($program), SuccessStoryStatus::Pending);
        $input = ['decision' => 'published', 'fingerprint' => $story->fingerprint()];

        $viewer = $this->staff(['programs.view']);
        $this->actingAsOtpVerified($viewer)
            ->get(route('staff-ui.programs.tab', [$program, 'stories']))
            ->assertOk()
            ->assertDontSee('اعتماد ونشر');
        $this->actingAsOtpVerified($viewer)
            ->post(route('staff-ui.programs.stories.review', [$program, $story]), $input)
            ->assertForbidden();
        $this->actingAsOtpVerified($this->admin())
            ->post(route('staff-ui.programs.stories.review', [$this->program(), $story]), $input)
            ->assertNotFound();

        $this->assertSame(SuccessStoryStatus::Pending, $story->refresh()->status);
    }

    public function test_email_button_opens_a_ready_message_without_sending(): void
    {
        $program = $this->program();

        $this->actingAsOtpVerified($this->admin())
            ->get(route('staff-ui.programs.tab', [$program, 'broadcasts']).'?compose=story')
            ->assertOk()
            ->assertSee('شاركنا قصة نجاحك في '.$program->title)
            ->assertSee(route('public.programs.story', $program->slug), false);

        $this->assertDatabaseCount('program_broadcasts', 0);
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function input(array $override = []): array
    {
        return array_merge(['story' => self::BODY, 'rating' => 5, 'consent' => '1'], $override);
    }

    /** @param  array<string, mixed>  $attributes */
    private function program(array $attributes = []): TrainingProgram
    {
        static $n = 0;
        $n++;

        return TrainingProgram::query()->create(array_merge([
            'title' => 'برنامج القصص '.$n,
            'slug' => 'stories-program-'.$n,
            'program_kind' => TrainingProgramKind::Course,
            'status' => ProgramStatus::Published,
            'published_at' => now()->subDay(),
            'notify_on_publish' => false,
        ], $attributes));
    }

    /** @param  array<string, mixed>  $attributes */
    private function beneficiary(array $attributes = []): User
    {
        $user = User::factory()->create(['role_type' => 'beneficiary', 'is_active' => true, ...$attributes]);
        $user->assignRole(RbacCatalog::ROLE_BENEFICIARY);

        return $user;
    }

    /** @param  array<string, mixed>  $attributes */
    private function accepted(TrainingProgram $program, array $attributes = []): User
    {
        $user = $this->beneficiary($attributes);
        $this->register($program, $user, RegistrationStatus::Approved);

        return $user;
    }

    private function register(TrainingProgram $program, User $user, RegistrationStatus $status): ProgramRegistration
    {
        return ProgramRegistration::query()->create([
            'training_program_id' => $program->id,
            'user_id' => $user->id,
            'status' => $status,
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function story(TrainingProgram $program, User $user, SuccessStoryStatus $status, array $attributes = []): ProgramSuccessStory
    {
        return $program->successStories()->create(array_merge([
            'user_id' => $user->id,
            'body' => self::BODY,
            'rating' => 5,
            'status' => $status,
            'consented_at' => now(),
            'submitted_at' => now(),
        ], $attributes));
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['role_type' => 'admin', 'is_active' => true]);
        $admin->assignRole(RbacCatalog::ROLE_ADMIN);

        return $admin;
    }

    /** @param  list<string>  $permissions */
    private function staff(array $permissions): User
    {
        $staff = User::factory()->create(['role_type' => 'staff', 'is_active' => true]);
        $staff->assignRole(RbacCatalog::ROLE_STAFF);
        $staff->givePermissionTo($permissions);

        return $staff;
    }
}
