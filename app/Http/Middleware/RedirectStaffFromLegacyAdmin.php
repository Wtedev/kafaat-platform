<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staff work only in the new staff pages. Every old admin-panel (Filament) page
 * sends them to its new equivalent, or to the new dashboard. The panel's
 * dashboard URL itself already renders the new shell, so it stays open, and so
 * does logging out. Admins keep the old panel for the sections not rebuilt yet.
 */
class RedirectStaffFromLegacyAdmin
{
    /** @var list<string> */
    private const OPEN_ROUTES = [
        'filament.admin.pages.dashboard',
        'filament.admin.auth.logout',
    ];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->isAdmin() || $user->hasRole('super_admin')) {
            return $next($request);
        }

        $name = (string) $request->route()?->getName();

        if (in_array($name, self::OPEN_ROUTES, true)) {
            return $next($request);
        }

        // Livewire updates from an old page that was already open: refuse rather than redirect.
        if ($request->hasHeader('X-Livewire') || $name === 'livewire.update') {
            abort(403);
        }

        return redirect()->to($this->target($request, $name));
    }

    private function target(Request $request, string $name): string
    {
        $record = $request->route('record');
        $record = is_object($record) && method_exists($record, 'getKey') ? $record->getKey() : $record;
        $hasRecord = is_scalar($record) && (string) $record !== '';

        return match (true) {
            str_starts_with($name, 'filament.admin.resources.training-programs.') => $hasRecord && ! str_ends_with($name, '.create')
                ? route('staff-ui.programs.show', $record)
                : route('staff-ui.programs.index'),
            str_starts_with($name, 'filament.admin.resources.program-registrations.'),
            str_starts_with($name, 'filament.admin.resources.certificates.') => route('staff-ui.programs.index'),
            str_starts_with($name, 'filament.admin.resources.volunteer-opportunities.') => route('staff-ui.volunteering.index'),
            str_starts_with($name, 'filament.admin.resources.profiles.') => route('staff-ui.users.index'),
            str_starts_with($name, 'filament.admin.resources.users.') => $hasRecord && ! str_ends_with($name, '.create')
                ? route('staff-ui.users.show', $record)
                : route('staff-ui.users.index'),
            $name === 'filament.admin.pages.profile' => route('staff-ui.profile'),
            default => route('filament.admin.pages.dashboard'),
        };
    }
}
