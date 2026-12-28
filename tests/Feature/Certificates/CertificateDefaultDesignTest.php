<?php

namespace Tests\Feature\Certificates;

use App\Enums\CompetencyTrack;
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
            ->assertSee('شهادة إتمام')
            ->viewData('designer');

        $this->assertTrue($designer['official']['active']);
        $this->assertEquals(CertificateDefaultDesign::elements($program), $designer['elements']);
        $this->assertStringContainsString(CertificateDefaultDesign::ASSET, $designer['backgroundUrlImage']);
        $this->assertFileExists(public_path(CertificateDefaultDesign::ASSET));
        $this->assertSame(
            'قد أتمّ/ت بنجاح «برنامج القيادة»، المنعقد خلال الفترة من 2026/10/10 إلى 2026/10/12.',
            $designer['samples']['body'],
        );
        $this->assertSame(0, CertificateTemplate::query()->count());
    }

    public function test_the_body_only_mentions_what_the_program_has(): void
    {
        $program = $this->program(['start_date' => null, 'end_date' => null]);
        $this->assertSame('قد أتمّ/ت بنجاح «برنامج القيادة».', CertificateFieldValues::forPreview($program)['body']);

        $oneDay = $this->program(['end_date' => '2026-10-10']);
        $oneDay->certificateTemplate()->create(['elements' => [], 'hours' => 12]);
        $this->assertSame(
            'قد أتمّ/ت بنجاح «برنامج القيادة»، المنعقد بتاريخ 2026/10/10، بواقع 12 ساعة تدريبية.',
            CertificateFieldValues::forPreview($oneDay->fresh())['body'],
        );
    }

    public function test_changed_wording_is_saved_and_filled_for_each_beneficiary(): void
    {
        $program = $this->program();
        $elements = CertificateDefaultDesign::elements($program);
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
        $elements = CertificateDefaultDesign::elements($program);
        $elements['beneficiary_name']['text'] = 'اسم ثابت';
        $this->save($program, $elements)->assertStatus(422)->assertJsonValidationErrors(['elements.beneficiary_name']);

        $elements = CertificateDefaultDesign::elements($program);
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

        $this->save($program->fresh(), CertificateDefaultDesign::elements($program))->assertOk();
        $this->assertSame($custom, $program->fresh()->certificateTemplate->background_path);

        $this->save($program->fresh(), CertificateDefaultDesign::elements($program), official: true)->assertOk();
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

        $this->save($program, CertificateDefaultDesign::elements($program))->assertOk();
        $this->assertTrue($issuer->isActive($program->fresh()));
    }

    public function test_a_copied_program_keeps_the_official_design(): void
    {
        $program = $this->program();
        $this->save($program, CertificateDefaultDesign::elements($program))->assertOk();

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

    public function test_the_top_shape_follows_the_competency_track(): void
    {
        $seen = [];
        foreach ([
            [null, [26, 147, 153], '#ffffff'],
            [CompetencyTrack::Self, [26, 147, 153], '#ffffff'],
            [CompetencyTrack::Community, [251, 187, 46], '#335483'],
            [CompetencyTrack::Professional, [51, 84, 131], '#ffffff'],
        ] as [$track, $rgb, $title]) {
            $program = $this->program(['competency_track' => $track?->value]);
            $design = CertificateDefaultDesign::resolve($program);
            $file = CertificateDefaultDesign::backgroundFile($design, $program);

            $image = imagecreatefromjpeg($file);
            $pixel = imagecolorsforindex($image, imagecolorat($image, 1754, 400));
            foreach (['red', 'green', 'blue'] as $i => $channel) {
                $this->assertEqualsWithDelta($rgb[$i], $pixel[$channel], 2);
            }
            $this->assertSame([3508, 2480], [imagesx($image), imagesy($image)]);
            $this->assertSame($title, $design->elements['program_logo']['color']);
            $this->assertStringContainsString(basename($file), CertificateDefaultDesign::backgroundUrl(null, $program));
            $seen[] = basename($file);
        }

        $this->assertCount(3, array_unique($seen));
    }

    public function test_a_saved_design_follows_a_later_change_of_track(): void
    {
        $program = $this->program(['competency_track' => 'self']);
        $this->save($program, CertificateDefaultDesign::elements($program))->assertOk();

        $program = $program->fresh();
        $program->competency_track = CompetencyTrack::Community;
        $this->assertSame('#335483', CertificateDefaultDesign::resolve($program)->elements['program_logo']['color']);

        $template = $program->certificateTemplate;
        $elements = $template->elements;
        $elements['program_logo']['color'] = '#aa0000';
        $template->elements = $elements;
        $this->assertSame('#aa0000', CertificateDefaultDesign::resolve($program)->elements['program_logo']['color']);
    }

    public function test_completion_is_the_default_and_an_early_saved_default_moves_to_it(): void
    {
        $program = $this->program();
        $preset = CertificateDefaultDesign::presets($program, null)[CertificateDefaultDesign::DEFAULT_PRESET];
        $elements = CertificateDefaultDesign::elements($program);

        $this->assertSame('شهادة إتمام', CertificateFieldValues::forPreview($program)['certificate_type']);
        $this->assertEquals($preset['name']['x'], $elements['beneficiary_name']['x']);
        $this->assertEquals($preset['name']['width'], $elements['beneficiary_name']['width']);

        $elements['beneficiary_name'] = ['x' => 39.4, 'width' => 33, 'color' => '#475c84'] + $elements['beneficiary_name'];
        $elements['certificate_type']['color'] = '#4f9399';
        $program->certificateTemplate()->create(['background_path' => CertificateDefaultDesign::BACKGROUND, 'elements' => $elements]);
        $resolved = CertificateDefaultDesign::resolve($program->fresh())->elements;
        $name = $resolved['beneficiary_name'];
        $this->assertSame(['#335483', '#1a9399'], [$name['color'], $resolved['certificate_type']['color']]);
        $this->assertEquals([$preset['name']['x'], $preset['name']['width']], [$name['x'], $name['width']]);
    }

    public function test_the_program_name_is_always_in_shamel_on_the_official_design(): void
    {
        $program = $this->program();
        $elements = CertificateDefaultDesign::elements($program) + CertificateDefaultDesign::optionalElements();
        $this->assertSame('shamel', $elements['program_logo']['font']);
        $this->assertSame('shamel', $elements['program_title']['font']);
        $this->assertSame('diodrum', $elements['beneficiary_name']['font']);

        $elements['program_logo'] = ['font' => 'diodrum', 'weight' => 'semibold'] + $elements['program_logo'];
        $elements['program_title'] = ['font' => 'ibmplex', 'weight' => 'regular'] + $elements['program_title'];
        $this->save($program, $elements)->assertOk();

        $printed = CertificateDefaultDesign::resolve($program->fresh())->elements;
        $this->assertSame(['shamel', 'bold'], [$printed['program_logo']['font'], $printed['program_logo']['weight']]);
        $this->assertSame(['shamel', 'regular'], [$printed['program_title']['font'], $printed['program_title']['weight']]);
        $this->assertSame('diodrum', $printed['beneficiary_name']['font']);
    }

    public function test_the_sentence_agrees_with_the_title_and_the_hours(): void
    {
        foreach ([
            ['مهارات القيادة', 1, 'برنامج «مهارات القيادة»، المنعقد', 'بواقع ساعة تدريبية واحدة.'],
            ['ملتقى تحليل البيانات', 2, 'بنجاح «ملتقى تحليل البيانات»، المنعقد', 'بواقع ساعتين تدريبيتين.'],
            ['ورشة الكتابة', 8, 'بنجاح «ورشة الكتابة»، المنعقدة', 'بواقع 8 ساعات تدريبية.'],
            ['البرنامج التأسيسي', 24, 'بنجاح «البرنامج التأسيسي»، المنعقد', 'بواقع 24 ساعة تدريبية.'],
            ['القيادة', 7.5, 'برنامج «القيادة»، المنعقد', 'بواقع 7.5 ساعة تدريبية.'],
        ] as [$title, $hours, $start, $end]) {
            $program = $this->program(['title' => $title]);
            $program->certificateTemplate()->create(['elements' => [], 'hours' => $hours]);
            $body = CertificateFieldValues::forPreview($program->fresh())['body'];

            $this->assertStringContainsString($start.' خلال', $body);
            $this->assertStringEndsWith($end, $body);
        }
    }

    public function test_one_line_text_keeps_its_size_so_centered_lines_stay_centered(): void
    {
        $pdf = app(CertificatePdfService::class)->renderPreview($this->program());

        // mPDF writes a scaling matrix when it squeezes a block into a box that is too low.
        preg_match_all('/stream\r?\n(.*?)endstream/s', $pdf, $streams);
        $content = implode("\n", array_map(fn (string $stream): string => (string) @gzuncompress($stream), $streams[1]));
        $this->assertStringContainsString(' Tf', $content);
        $this->assertSame(0, preg_match('/^0\.\d+ 0(?:\.0+)? 0(?:\.0+)? 0\.\d+ .* cm$/m', $content));
    }
}
