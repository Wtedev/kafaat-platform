<?php

use App\Models\TrainingProgram;
use App\Models\User;
use App\Models\VolunteerOpportunity;
use App\Support\StaffOperationsAccess;

return [

    /*
    | When true, staff/admin routes show the maintenance page.
    | Super Admin (role `admin` or `super_admin`) still gets through.
    | Modules listed in ready_modules stay open for every staff user.
    |
    | A missing STAFF_UI_MAINTENANCE variable is off in every environment,
    | including testing. Tests that need the page turn this flag on themselves.
    */
    'maintenance' => (bool) env('STAFF_UI_MAINTENANCE', false),

    /*
    | Staff invitations send a real set-password email. Off everywhere unless
    | STAFF_UI_INVITES_ENABLED is set. Staging turns this on; production stays off.
    */
    'invites_enabled' => (bool) env('STAFF_UI_INVITES_ENABLED', false),

    /*
    | Module names attached to staff route groups, for example:
    | shell, users, training, certificates, volunteering,
    | content, governance, access, support.
    */
    'ready_modules' => [],

    /*
    | Top-bar tools kept in the layout and switched off until each one is built.
    | Set a flag to true to show it again.
    */
    'topbar' => [
        'search' => false,
        'help' => false,
        'settings' => false,
    ],

    /*
    | Sidebar entries for the live staff shell. Preview mode keeps its own menu.
    */
    'nav' => [
        [
            'label' => 'لوحة التحكم',
            'icon' => 'layout-dashboard',
            'route' => 'filament.admin.pages.dashboard',
            'key' => 'dashboard',
        ],
        [
            'label' => 'المستخدمين',
            'icon' => 'users',
            'route' => 'staff-ui.users.index',
            'key' => 'users',
            'ability' => 'viewAny',
            'model' => User::class,
        ],
        [
            'label' => 'البرامج',
            'icon' => 'graduation-cap',
            'route' => 'staff-ui.programs.index',
            'key' => 'programs',
            'ability' => 'viewAny',
            'model' => TrainingProgram::class,
        ],
        [
            'label' => 'الفرص التطوعية',
            'icon' => 'hand-heart',
            'route' => 'staff-ui.volunteering.index',
            'key' => 'volunteering',
            'ability' => 'viewAny',
            'model' => VolunteerOpportunity::class,
        ],
        [
            'label' => 'سجل العمليات',
            'icon' => 'scroll-text',
            'route' => 'staff-ui.operations.index',
            'key' => 'operations',
            'visible' => [StaffOperationsAccess::class, 'allows'],
        ],
    ],

];
