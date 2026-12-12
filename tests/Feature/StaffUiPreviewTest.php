<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Rbac\RbacCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsOtpVerifiedUser;
use Tests\Concerns\SeedsRbacRoles;
use Tests\TestCase;

class StaffUiPreviewTest extends TestCase
{
    use ActsAsOtpVerifiedUser;
    use RefreshDatabase;
    use SeedsRbacRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbacRoles();
        config([
            'staff_ui.ready_modules' => [],
        ]);
    }

    public function test_staff_see_the_new_ui_and_the_old_panel_sends_them_there(): void
    {
        config(['staff_ui.maintenance' => false]);
        $staff = $this->staff(['users.view', 'statistics.view', 'programs.view']);

        $this->actingAsOtpVerified($staff)
            ->get('/admin')
            ->assertOk()
            ->assertSee('id="dash-todo-title"', false)
            ->assertDontSee('fi-sidebar', false);

        $this->actingAsOtpVerified($staff)
            ->get(route('staff-ui.users.index'))
            ->assertOk();

        $this->actingAsOtpVerified($staff)
            ->get(route('staff-ui.profile'))
            ->assertOk();

        $this->actingAsOtpVerified($staff)
            ->get('/admin/training-programs')
            ->assertRedirect(route('staff-ui.programs.index'));

        $this->actingAsOtpVerified($staff)
            ->get('/admin/profile')
            ->assertRedirect(route('staff-ui.profile'));

        $this->actingAsOtpVerified($staff)
            ->get('/admin/news')
            ->assertRedirect(route('filament.admin.pages.dashboard'));
    }

    public function test_admins_keep_the_old_panel(): void
    {
        config(['staff_ui.maintenance' => false]);

        $this->actingAsOtpVerified($this->admin())
            ->get('/admin/news')
            ->assertOk();
    }

    public function test_admin_sees_the_new_dashboard_when_maintenance_is_off(): void
    {
        config(['staff_ui.maintenance' => false]);

        $this->actingAsOtpVerified($this->admin())
            ->get('/admin')
            ->assertOk()
            ->assertSee('id="dash-todo-title"', false)
            ->assertDontSee('إجمالي المستخدمين');
    }

    public function test_maintenance_on_still_blocks_staff_filament_and_forbids_the_new_ui(): void
    {
        config(['staff_ui.maintenance' => true]);
        $staff = $this->staff(['users.view', 'statistics.view']);

        $this->actingAsOtpVerified($staff)
            ->get('/admin')
            ->assertServiceUnavailable()
            ->assertSee('واجهة الموظفين قيد العمل حالياً')
            ->assertDontSee('إجمالي المستخدمين')
            ->assertDontSee('id="dash-todo-title"', false);

        $this->actingAsOtpVerified($staff)
            ->get(route('staff-ui.users.index'))
            ->assertServiceUnavailable();

        $this->actingAsOtpVerified($this->admin())
            ->get('/admin')
            ->assertOk()
            ->assertSee('id="dash-todo-title"', false);
    }

    public function test_staff_are_not_limited_to_ready_modules_any_more(): void
    {
        config([
            'staff_ui.maintenance' => false,
            'staff_ui.ready_modules' => ['users'],
        ]);
        $staff = $this->staff(['users.view']);

        $this->actingAsOtpVerified($staff)
            ->get(route('staff-ui.users.index'))
            ->assertOk();

        $this->actingAsOtpVerified($staff)
            ->get(route('staff-ui.profile'))
            ->assertOk();
    }

    /**
     * @param  list<string>  $permissions
     */
    private function staff(array $permissions): User
    {
        $staff = User::factory()->create([
            'role_type' => 'staff',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $staff->assignRole(RbacCatalog::ROLE_STAFF);
        $staff->givePermissionTo($permissions);

        return $staff->fresh();
    }

    private function admin(): User
    {
        $admin = User::factory()->create([
            'role_type' => 'admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $admin->assignRole(RbacCatalog::ROLE_ADMIN);

        return $admin->fresh();
    }
}
