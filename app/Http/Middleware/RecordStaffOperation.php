<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\StaffOperations\StaffOperationCatalog;
use App\Services\StaffOperations\StaffOperationRecorder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Covers staff operations that change no tracked record: exports, downloads, bulk jobs.
 */
class RecordStaffOperation
{
    public function __construct(
        private readonly StaffOperationRecorder $recorder,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        try {
            $name = (string) $request->route()?->getName();
            $relevant = ! $request->isMethodSafe() || in_array($name, StaffOperationCatalog::DOWNLOAD_ROUTES, true);
            $actor = $request->user();

            if ($relevant
                && $actor instanceof User
                && $response->getStatusCode() < 400
                && ! str_contains($name, 'preview')
                && ! str_contains($name, 'notifications')
                && ! ($request->hasSession() && $request->session()->has('errors'))) {
                $this->recorder->recordRequest($actor, $request);
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $response;
    }
}
