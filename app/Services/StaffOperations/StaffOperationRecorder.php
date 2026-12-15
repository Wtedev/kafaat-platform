<?php

namespace App\Services\StaffOperations;

use App\Models\StaffOperation;
use App\Models\User;
use App\Services\Security\SensitiveDataRedactor;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Throwable;

/**
 * Records every operation a staff account performs: changes to tracked records
 * (whatever screen they came from), file downloads, and sign-ins.
 *
 * Recording must never break the operation it describes. Each write runs in its
 * own savepoint, and failures are reported and swallowed.
 */
final class StaffOperationRecorder
{
    private const COUNT_ATTRIBUTE = 'staff_operations.recorded';

    private const MAX_VALUE_LENGTH = 500;

    /** Deleted records keep more, so a mistaken delete can be rebuilt. */
    private const MAX_DELETED_VALUE_LENGTH = 5000;

    public static function register(): void
    {
        foreach (array_keys(StaffOperationCatalog::MODELS) as $class) {
            foreach (['created', 'updated', 'deleted', 'restored'] as $event) {
                Event::listen("eloquent.{$event}: {$class}", static function (Model $model) use ($event): void {
                    app(self::class)->recordModel($model, $event);
                });
            }
        }

        Event::listen(Login::class, static function (Login $event): void {
            if ($event->user instanceof User) {
                app(self::class)->write($event->user, 'login', 'account');
            }
        });

        Event::listen(Logout::class, static function (Logout $event): void {
            if ($event->user instanceof User) {
                app(self::class)->write($event->user, 'logout', 'account');
            }
        });
    }

    public function recordModel(Model $model, string $event): void
    {
        try {
            $actor = Auth::user();
            // Opening a page can refresh system state; that is not something the person did.
            if (! $actor instanceof User || ! $actor->isAdminOrStaff() || request()->isMethodSafe() || $this->isOutOfScope(request())) {
                return;
            }

            $definition = StaffOperationCatalog::MODELS[$model::class] ?? null;
            if ($definition === null) {
                return;
            }

            $personal = $definition['personal'] ?? false;
            $changes = $this->changes($model, $event, $personal);
            if ($event === 'updated' && $changes === []) {
                return;
            }

            $title = $definition['title'] ?? null;

            $this->write(
                $actor,
                $event,
                $definition['section'],
                $model,
                $title !== null ? $this->stringify($model->getAttribute($title)) : null,
                $personal ? $this->targetUserId($model, $event) : null,
                $changes,
            );
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * A staff request that succeeded without touching a tracked record: exports,
     * downloads, bulk jobs, role changes.
     */
    public function recordRequest(User $actor, Request $request): void
    {
        if ((int) $request->attributes->get(self::COUNT_ATTRIBUTE, 0) > 0 || $this->isOutOfScope($request)) {
            return;
        }

        $definition = StaffOperationCatalog::route($request->route()?->getName());
        if ($definition === null) {
            return;
        }

        [$action, $section, $label] = $definition;

        $models = array_filter($request->route()?->parameters() ?? [], static fn ($value): bool => $value instanceof Model);
        $target = array_filter($models, static fn (Model $model): bool => $model instanceof User);
        $subject = array_filter($models, static fn (Model $model): bool => ! $model instanceof User);
        $subject = $subject === [] ? null : reset($subject);
        $target = $target === [] ? null : reset($target);

        $title = $subject !== null ? (StaffOperationCatalog::MODELS[$subject::class]['title'] ?? null) : null;
        $subjectTitle = $title !== null ? $this->stringify($subject->getAttribute($title)) : null;

        $this->write(
            $actor,
            $action,
            $section,
            $subject,
            $subjectTitle !== null ? $label.': '.$subjectTitle : $label,
            $target?->getKey(),
        );
    }

    /**
     * @param  list<array{field: string, old?: ?string, new?: ?string, hidden?: bool}>  $changes
     */
    public function write(
        User $actor,
        string $action,
        string $section,
        ?Model $subject = null,
        ?string $subjectLabel = null,
        ?int $targetUserId = null,
        array $changes = [],
    ): void {
        try {
            if (! $actor->isAdminOrStaff()) {
                return;
            }

            $request = request();

            DB::transaction(static fn () => StaffOperation::query()->create([
                'actor_id' => $actor->getKey(),
                'actor_name' => mb_substr((string) $actor->name, 0, 255),
                'action' => $action,
                'section' => $section,
                'subject_type' => $subject !== null ? class_basename($subject) : null,
                'subject_id' => $subject?->getKey(),
                'subject_label' => $subjectLabel !== null ? mb_substr($subjectLabel, 0, 255) : null,
                'target_user_id' => $targetUserId,
                'changes' => $changes === [] ? null : $changes,
                'route' => $request->route()?->getName(),
                'method' => $request->method(),
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
                'request_id' => is_string($id = $request->attributes->get('request_id')) ? mb_substr($id, 0, 64) : null,
                'occurred_at' => now(),
            ]));

            $request->attributes->set(
                self::COUNT_ATTRIBUTE,
                (int) $request->attributes->get(self::COUNT_ATTRIBUTE, 0) + 1,
            );
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Staff use the beneficiary portal as themselves, and Experience Houses is a
     * separate system. Neither belongs in this log.
     */
    private function isOutOfScope(Request $request): bool
    {
        return $request->routeIs('portal.*', 'experience-houses.*', 'public.*');
    }

    /**
     * @return list<array{field: string, old?: ?string, new?: ?string, hidden?: bool}>
     */
    private function changes(Model $model, string $event, bool $personal): array
    {
        if ($event === 'restored') {
            return [];
        }

        $fields = $event === 'updated' ? array_keys($model->getChanges()) : array_keys($model->getAttributes());
        $changes = [];

        // Read previous values through the same casts as the new ones.
        $previous = $event === 'updated' ? $model->newInstance()->setRawAttributes($model->getPrevious()) : null;
        $limit = $event === 'deleted' ? self::MAX_DELETED_VALUE_LENGTH : self::MAX_VALUE_LENGTH;

        foreach ($fields as $field) {
            if (in_array($field, StaffOperationCatalog::IGNORED_FIELDS, true)) {
                continue;
            }

            $new = $event === 'deleted' ? null : $this->stringify($model->getAttribute($field), $limit);
            $old = match ($event) {
                'updated' => $this->stringify($previous?->getAttribute($field), $limit),
                'deleted' => $this->stringify($model->getAttribute($field), $limit),
                default => null,
            };

            $hidden = ($personal && ! in_array($field, StaffOperationCatalog::PERSONAL_VISIBLE_FIELDS, true))
                || ($field !== 'subject' && SensitiveDataRedactor::isForbiddenKey($field));

            // A new or deleted record lists its filled fields only, and never the private ones.
            if ($event !== 'updated' && ($hidden || ($old === null && $new === null))) {
                continue;
            }

            $changes[] = $hidden
                ? ['field' => $field, 'hidden' => true]
                : ['field' => $field, 'old' => $old, 'new' => $new];
        }

        return $changes;
    }

    private function targetUserId(Model $model, string $event): ?int
    {
        if ($model instanceof User) {
            return $event === 'deleted' ? null : (int) $model->getKey();
        }

        $id = $model->getAttribute('user_id');

        if ($id === null && method_exists($model, 'registration')) {
            $relation = $model->registration();
            $id = $relation instanceof BelongsTo ? $relation->value('user_id') : null;
        }

        if ($id === null && $model->getAttribute('noteable_type') === (new User)->getMorphClass()) {
            $id = $model->getAttribute('noteable_id');
        }

        return $id !== null ? (int) $id : null;
    }

    private function stringify(mixed $value, int $limit = self::MAX_VALUE_LENGTH): ?string
    {
        $text = match (true) {
            $value === null, $value === '', $value === [] => null,
            is_bool($value) => $value ? 'نعم' : 'لا',
            $value instanceof BackedEnum => method_exists($value, 'label') ? (string) $value->label() : (string) $value->value,
            $value instanceof DateTimeInterface => $value->format('H:i:s') === '00:00:00' ? $value->format('Y-m-d') : $value->format('Y-m-d H:i'),
            is_scalar($value) => trim(html_entity_decode(strip_tags((string) $value))),
            default => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        };

        return $text === null || $text === '' ? null : Str::limit($text, $limit, '…');
    }
}
