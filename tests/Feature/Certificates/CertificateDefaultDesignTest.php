<?php

namespace Tests\Feature\Certificates;

use App\Enums\ProgramStatus;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\TrainingProgram;
use App\Models\User;
use App\Services\CertificatePdfService;
use App\Services\Certificates\CertificateDefaultDesign;
use App\Services\Certificates\CertificateFieldValues;
use App\Services\Certificates\ProgramCertificateAutoIssuer;
use App\Services\StaffUi\StaffProgramCopier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ActsAsOtpVerifiedUser;
use Tests\Concerns\SeedsRbacRoles;
use Tests\TestCase;

class CertificateDefaultDesignTest extends TestCase
{
    use ActsAsOtpVerifiedUser;
    use RefreshDatabase;
    use SeedsRbacRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedRbacRoles();
        Storage::fake('public');
    }

    public function test_the_designer_opens_on_the_official_design_filled_from_the_program(): void
    {
        $program = $this->program();

        $designer = $this->actingAsOtpVerified($this->staff())
            ->get(route('certificate-designer.edit', $program))
            ->assertOk()
            ->assertSee('استعادة القالب الرسمي')
            ->assertSee('شهادة شكر وتقدير')
            ->viewData('designer');

        $this->assertTrue($designer['official']['active']);
        $this->assertEquals(CertificateDefaultDesign::elements(), $designer['elements']);
        $this->assertStringEndsWith(CertificateDefaultDesign::ASSET, $designer['backgroundUrlImage']);
        $this->assertFileExists(public_path(CertificateDefaultDesign::ASSET));
        $this->assertSame(
            'وذلك نظير المشاركة في «برنامج القيادة»، خلال الفترة من 2026/10/10 إلى 2026/10/12.',
            $designer['samples']['body'],
        );
        $this->assertSame(0, CertificateTemplate::query()->count());
    }

    public function test_the_body_only_mentions_what_the_program_has(): void
    {
        $program = $this->program(['start_date' => null, 'end_date' => null]);
        $this->assertSame('وذلك نظير المشاركة في «برنامج القيادة».', CertificateFieldValues::forPreview($program)['body']);

        $oneDay = $this->program(['end_date' => '2026-10-10']);
        $oneDay->certificateTemplate()->create(['elements' => [], 'hours' => 12]);
        $this->assertSame(
            'وذلك نظير المشاركة في «برنامج القيادة»، بتاريخ 2026/10/10، بعدد ساعات: 12.',
            CertificateFieldValues::forPreview($oneDay->fresh())['body'],
        );
    }

    public function test_changed_wording_is_saved_and_filled_for_each_beneficiary(): void
    {
        $program = $this->program();
        $elements = CertificateDefaultDesign::elements();
        $elements['certificate_type']['text'] = 'شهادة تميز';
        $elements['body']['text'] = 'يشهد البرنامج {البرنامج} بتميز {الاسم}';
        $elements['closing']['text'] = CertificateDefaultDesign::texts($program, null)['closing'];
        $elements['start_date'] = [...$elements['intro'], 'value' => '2026-09-01', 'hidden' => true];

        $this->save($program, $elements)->assertOk();

        $template = $program->fresh()->certificateTemplate;
        $this->assertSame(CertificateDefaultDesign::BACKGROUND, $template->background_path);
        // Unchanged wording is not stored, so it keeps following the official text.
        $this->assertArrayNotHasKey('text', $template->elements['closing']);
        $this->assertTrue($template->elements['start_date']['hidden']);

        $certificate = $this->certificate($program);
        $values = CertificateFieldValues::forCertificate($certificate);
        $this->assertSame('شهادة تميز', $values['certificate_type']);
        $this->assertSame('يشهد البرنامج برنامج القيادة بتميز '.$values['beneficiary_name'], $values['body']);
        $this->assertSame('2026/09/01', $values['start_date']);
        $this->assertStringStartsWith('%PDF', Storage::disk('public')->get(app(CertificatePdfService::class)->generate($certificate)));
    }

    public function test_text_is_only_accepted_on_wording_fields_and_never_as_html(): void
    {
        $program = $this->program();
        $elements = CertificateDefaultDesign::elements();
        $elements['beneficiary_name']['text'] = 'اسم ثابت';
        $this->save($program, $elements)->assertStatus(422)->assertJsonValidationErrors(['elements.beneficiary_name']);

        $elements = CertificateDefaultDesign::elements();
        $elements['body']['text'] = '<b>نص</b>';
        $this->save($program, $elements)->assertStatus(422)->assertJsonValidationErrors(['elements.body']);

        $elements['body']['text'] = str_repeat('ن', 601);
        $this->save($program, $elements)->assertStatus(422)->assertJsonValidationErrors(['elements.body']);
    }

    public function test_a_custom_background_is_kept_until_the_official_design_is_restored(): void
    {
        $program = $this->program();
        $this->actingAsOtpVerified($this->staff())
            ->post(route('certificate-designer.background', $program), ['background' => UploadedFile::fake()->image('bg.jpg', 30, 20)], ['Accept' => 'application/json'])
            ->assertOk();
        $custom = $program->fresh()->certificateTemplate->background_path;

        $this->save($program->fresh(), CertificateDefaultDesign::elements())->assertOk();
        $this->assertSame($custom, $program->fresh()->certificateTemplate->background_path);

        $this->save($program->fresh(), CertificateDefaultDesign::elements(), official: true)->assertOk();
        $this->assertSame(CertificateDefaultDesign::BACKGROUND, $program->fresh()->certificateTemplate->background_path);
        Storage::disk('public')->assertMissing($custom);
    }

    public function test_the_program_logo_is_uploaded_printed_and_removed(): void
    {
        $program = $this->program();
        $staff = $this->staff();
        $withTitle = app(CertificatePdfService::class)->renderPreview($program);

        $this->actingAsOtpVerified($staff)
            ->post(route('certificate-designer.logo', $program), ['logo' => UploadedFile::fake()->createWithContent('logo.png', 'x')], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors(['logo']);

        $this->actingAsOtpVerified($staff)
            ->post(route('certificate-designer.logo', $program), ['logo' => UploadedFile::fake()->image('logo.png', 60, 30)], ['Accept' => 'application/json'])
            ->assertOk();
        $logo = $program->fresh()->certificateTemplate->logo_path;
        Storage::disk('public')->assertExists($logo);
        $this->assertSame(
            substr_count($withTitle, '/Subtype /Image') + 1,
            substr_count(app(CertificatePdfService::class)->renderPreview($program->fresh()), '/Subtype /Image'),
        );

        $this->actingAsOtpVerified($staff)->deleteJson(route('certificate-designer.logo.remove', $program))->assertOk();
        Storage::disk('public')->assertMissing($logo);

        $this->actingAsOtpVerified($this->staff(null))
            ->deleteJson(route('certificate-designer.logo.remove', $program))->assertForbidden();
    }

    /** Programs that never had a design must not start sending certificates by themselves. */
    public function test_automatic_issuing_waits_until_staff_save_the_design(): void
    {
        $program = $this->program();
        $program->forceFill([
            'certificate_auto_issue' => true,
            'certificate_auto_criteria' => ['attendance_link_ids' => [1], 'survey_types' => []],
        ])->save();
        $issuer = app(ProgramCertificateAutoIssuer::class);

        $this->assertTrue(CertificateDefaultDesign::isPrintable($program));
        $this->assertFalse($issuer->isActive($program->fresh()));

        $this->save($program, CertificateDefaultDesign::elements())->assertOk();
        $this->assertTrue($issuer->isActive($program->fresh()));
    }

    public function test_a_copied_program_keeps_the_official_design(): void
    {
        $program = $this->program();
        $this->save($program, CertificateDefaultDesign::elements())->assertOk();

        $copy = app(StaffProgramCopier::class)->copy($program->fresh(), $this->staff());

        $this->assertSame(CertificateDefaultDesign::BACKGROUND, $copy->certificateTemplate()->sole()->background_path);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function program(array $attributes = []): TrainingProgram
    {
        return TrainingProgram::query()->create([
            'title' => 'برنامج القيادة',
            'slug' => 'official-design-'.uniqid(),
            'status' => ProgramStatus::Published,
            'published_at' => now(),
            'start_date' => '2026-10-10',
            'end_date' => '2026-10-12',
            ...$attributes,
        ]);
    }

    private function certificate(TrainingProgram $program): Certificate
    {
        return Certificate::query()->create([
            'user_id' => User::factory()->create(['name' => 'نورة العبدالله'])->id,
            'certificateable_type' => $program->getMorphClass(),
            'certificateable_id' => $program->id,
            'certificate_number' => 'CERT-OFFICIAL-0001',
            'verification_code' => str_repeat('f', 32),
            'issued_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $elements
     */
    private function save(TrainingProgram $program, array $elements, bool $official = false)
    {
        return $this->actingAsOtpVerified($this->staff())
            ->postJson(route('certificate-designer.update', $program), [
                'hours' => null,
                'elements' => $elements,
                'official_background' => $official,
            ]);
    }

    private function staff(?string $permission = 'certificates.issue'): User
    {
        $user = User::factory()->create(['role_type' => 'staff', 'is_active' => true]);
        $user->assignRole('staff');
        if ($permission !== null) {
            $user->givePermissionTo($permission);
        }

        return $user;
    }

    public function test_every_type_places_the_name_inside_the_text_column_after_its_greeting(): void
    {
        $presets = CertificateDefaultDesign::presets($this->program(), null);

        foreach ($presets as $preset) {
            $name = $preset['name'];
            $this->assertEqualsWithDelta(22.9, $name['x'] - $name['width'] / 2, 0.02);
            $this->assertLessThan(77.4, $name['x'] + $name['width'] / 2);
        }

        $this->assertGreaterThan($presets['thanks']['name']['width'], $presets['attendance']['name']['width']);
    }
}
