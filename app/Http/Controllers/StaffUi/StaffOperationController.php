<?php

namespace App\Http\Controllers\StaffUi;

use App\Http\Controllers\Controller;
use App\Models\StaffOperation;
use App\Models\User;
use App\Services\StaffOperations\StaffOperationCatalog;
use App\Support\StaffOperationsAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Throwable;

/**
 * سجل العمليات: read-only, and opened only by the accounts in config/staff_operations.php.
 */
class StaffOperationController extends Controller
{
    private const PER_PAGE = 50;

    public function __invoke(Request $request): View
    {
        $viewer = $request->user();
        // 404, not 403: other accounts get no sign that the page exists.
        abort_unless($viewer instanceof User && StaffOperationsAccess::allows($viewer), 404);

        $filters = [
            'q' => mb_substr(trim((string) $request->query('q', '')), 0, 100),
            'actor' => (int) $request->query('actor', 0),
            'action' => $this->known($request->query('action'), StaffOperationCatalog::ACTIONS),
            'section' => $this->known($request->query('section'), StaffOperationCatalog::SECTIONS),
            'from' => $this->date($request->query('from')),
            'to' => $this->date($request->query('to')),
        ];

        $operations = StaffOperation::query()
            ->with(['targetUser:id,name'])
            ->when($filters['actor'] > 0, fn (Builder $query) => $query->where('actor_id', $filters['actor']))
            ->when($filters['action'] !== '', fn (Builder $query) => $query->where('action', $filters['action']))
            ->when($filters['section'] !== '', fn (Builder $query) => $query->where('section', $filters['section']))
            ->when($filters['from'], fn (Builder $query, Carbon $from) => $query->where('occurred_at', '>=', $from->copy()->startOfDay()))
            ->when($filters['to'], fn (Builder $query, Carbon $to) => $query->where('occurred_at', '<=', $to->copy()->endOfDay()))
            ->when($filters['q'] !== '', function (Builder $query) use ($filters): void {
                $term = '%'.mb_strtolower(addcslashes($filters['q'], '%_\\')).'%';
                $query->where(function (Builder $query) use ($term): void {
                    $query->whereRaw("lower(subject_label) like ? escape '\\'", [$term])
                        ->orWhereHas('targetUser', fn (Builder $user) => $user->whereRaw("lower(name) like ? escape '\\'", [$term]));
                });
            })
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('staff-ui.operations.index', [
            'staffName' => $viewer->name,
            'staffEmail' => $viewer->email,
            'operations' => $operations,
            'filters' => $filters,
            'filtered' => array_filter($filters) !== [],
            'actors' => User::query()
                ->whereIn('id', StaffOperation::query()->select('actor_id')->whereNotNull('actor_id')->distinct())
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all(),
        ]);
    }

    /**
     * @param  array<string, string>  $options
     */
    private function known(mixed $value, array $options): string
    {
        return is_string($value) && isset($options[$value]) ? $value : '';
    }

    private function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        try {
            return Carbon::createFromFormat('!Y-m-d', $value) ?: null;
        } catch (Throwable) {
            return null;
        }
    }
}
