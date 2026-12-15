<?php

namespace Tests\Feature;

use App\Enums\OpportunityStatus;
use App\Models\StaffOperation;
use App\Models\User;
use App\Models\VolunteerOpportunity;
use App\Services\Rbac\RbacCatalog;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsOtpVerifiedUser;
use Tests\Concerns\SeedsRbacRoles;
use Tests\TestCase;

class StaffOperationsLogTest extends TestCase
{
    use ActsAsOtpVerifiedUser;
    use RefreshDatabase;
    use SeedsRbacRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbacRoles();
        config(['staff_operations.viewers' => ['owner@example.com']]);
    }

    public function test_only_the_listed_account_sees_the_page_and_its_menu_entry(): void
    {
        $owner = $this->admin('owner@example.com');
        $otherAdmin = $this->admin('other@example.com');

        $this->actingAsOtpVerified($owner)
            ->get(route('staff-ui.operations.index'))
            ->assertOk()
            ->assertSee('سجل العمليات');

        $this->actingAsOtpVerified($otherAdmin)
            ->get(route('staff-ui.operations.index'))
            ->assertNotFound();

        $this->actingAsOtpVerified($otherAdmin)
            ->get(route('staff-ui.volunteering.index'))
            ->assertOk()
            ->assertDontSee('سجل العمليات');
    }

    public function test_create_status_change_and_delete_are_recorded_with_actor_and_values(): void
    {
        $owner = $this->admin('owner@example.com');
        $staff = $this->admin('staff@example.com');

        $this->actingAsOtpVerified($staff)->post(route('staff-ui.volunteering.store'), [
            'title' => 'مبادرة التشجير',
            'description' => 'زراعة مئة شجرة.',
            'publish' => '1',
        ])->assertRedirect();
        $opportunity = VolunteerOpportunity::query()->sole();

        $this->actingAsOtpVerified($staff)->post(route('staff-ui.volunteering.status', $opportunity), ['action' => 'archive'])->assertRedirect();
        $this->actingAsOtpVerified($staff)->post(route('staff-ui.volunteering.delete', $opportunity))->assertRedirect();

        $operations = StaffOperation::query()->orderBy('id')->get();
        $this->assertSame(['created', 'updated', 'deleted'], $operations->pluck('action')->all());
        $this->assertSame([$staff->id], $operations->pluck('actor_id')->unique()->all());
        $this->assertSame(['volunteering'], $operations->pluck('section')->unique()->all());
        $this->assertContains(
            ['field' => 'status', 'old' => OpportunityStatus::Published->label(), 'new' => OpportunityStatus::Archived->label()],
            $operations[1]->changes,
        );
        $this->assertSame('زراعة مئة شجرة.', collect($operations[2]->changes)->firstWhere('field', 'description')['old']);
        $this->assertSame('staff-ui.volunteering.delete', $operations[2]->route);

        $this->actingAsOtpVerified($owner)
            ->get(route('staff-ui.operations.index', ['action' => 'deleted', 'q' => 'التشجير']))
            ->assertOk()
            ->assertSee('مبادرة التشجير')
            ->assertSee('زراعة مئة شجرة.')
            ->assertSee('1 عملية');
    }

    public function test_personal_records_keep_field_names_without_values(): void
    {
        $staff = $this->admin('staff@example.com');
        $person = User::factory()->create(['phone' => '0500000001']);

        $this->actingAs($staff);
        request()->setMethod('POST');
        $person->update(['phone' => '0555555555', 'password' => 'new-secret-value']);

        $operation = StaffOperation::query()->where('target_user_id', $person->id)->sole();
        $this->assertContains(['field' => 'phone', 'hidden' => true], $operation->changes);
        $this->assertContains(['field' => 'password', 'hidden' => true], $operation->changes);
        $raw = (string) json_encode($operation->getAttributes());
        $this->assertStringNotContainsString('0555555555', $raw);
        $this->assertStringNotContainsString('0500000001', $raw);
        $this->assertStringNotContainsString('new-secret-value', $raw);
        $this->assertNull($operation->subject_label);
    }

    public function test_beneficiary_activity_failed_requests_and_page_views_are_not_recorded(): void
    {
        $person = User::factory()->create(['role_type' => 'beneficiary']);
        event(new Login('web', $person, false));

        $staff = $this->admin('staff@example.com');
        $this->actingAsOtpVerified($staff)->get(route('staff-ui.volunteering.index'))->assertOk();
        $this->actingAsOtpVerified($staff)->post(route('staff-ui.volunteering.store'), ['title' => ''])->assertSessionHasErrors('title');

        $this->assertSame(0, StaffOperation::query()->count());
    }

    public function test_staff_login_is_recorded_and_rows_cannot_be_changed(): void
    {
        $staff = $this->admin('staff@example.com');
        event(new Login('web', $staff, false));

        $operation = StaffOperation::query()->sole();
        $this->assertSame('login', $operation->action);

        $operation->update(['action' => 'logout']);
        $operation->delete();
        $this->assertSame('login', StaffOperation::query()->sole()->action);
    }

    public function test_a_failing_log_never_blocks_the_operation(): void
    {
        $staff = $this->admin('staff@example.com');
        StaffOperation::creating(static fn () => throw new \RuntimeException('log down'));

        $this->actingAsOtpVerified($staff)
            ->post(route('staff-ui.volunteering.store'), ['title' => 'فرصة رغم تعطل السجل'])
            ->assertRedirect();

        $this->assertSame(1, VolunteerOpportunity::query()->count());
        $this->assertSame(0, StaffOperation::query()->count());
        StaffOperation::flushEventListeners();
        StaffOperation::clearBootedModels();
    }

    private function admin(string $email): User
    {
        $admin = User::factory()->create(['email' => $email, 'role_type' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);
        $admin->assignRole(RbacCatalog::ROLE_ADMIN);

        return $admin->fresh();
    }
}
