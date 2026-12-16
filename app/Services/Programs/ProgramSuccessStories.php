<?php

namespace App\Services\Programs;

use App\Enums\ProgramActivityAction;
use App\Enums\RegistrationStatus;
use App\Enums\SuccessStoryStatus;
use App\Models\ProgramSuccessStory;
use App\Models\TrainingProgram;
use App\Models\User;
use App\Services\ProgramActivity\ProgramActivityLog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Success stories: accepted beneficiaries write one per program, staff approve or
 * decline it, and only approved ones appear on the program page.
 */
final class ProgramSuccessStories
{
    public function __construct(
        private readonly ProgramActivityLog $activity,
    ) {}

    /** Only people accepted into the program may write about it. */
    public function canWrite(User $user, TrainingProgram $program): bool
    {
        return $program->registrations()
            ->where('user_id', $user->getKey())
            ->whereIn('status', [RegistrationStatus::Approved->value, RegistrationStatus::Completed->value])
            ->exists();
    }

    public function storyOf(User $user, TrainingProgram $program): ?ProgramSuccessStory
    {
        return $program->successStories()->where('user_id', $user->getKey())->first();
    }

    /**
     * Save a new story, or replace one that is not published yet. Either way it waits for approval.
     * Returns null when the story was published meanwhile and can no longer be edited.
     */
    public function submit(User $user, TrainingProgram $program, string $body, int $rating): ?ProgramSuccessStory
    {
        return DB::transaction(function () use ($user, $program, $body, $rating): ?ProgramSuccessStory {
            $story = $program->successStories()->where('user_id', $user->getKey())->lockForUpdate()->first();
            if ($story?->status === SuccessStoryStatus::Published) {
                return null;
            }

            $story ??= $program->successStories()->make(['user_id' => $user->getKey()]);
            $story->fill([
                'body' => $body,
                'rating' => $rating,
                'status' => SuccessStoryStatus::Pending,
                'consented_at' => now(),
                'submitted_at' => now(),
                'reviewed_by' => null,
                'reviewed_at' => null,
            ])->save();

            $this->activity->record($program, ProgramActivityAction::StorySubmitted, $story, (string) $user->name, ['rating' => $rating], $user);

            return $story;
        });
    }

    /**
     * Approve or decline a story. Returns false when its text changed after staff opened the page.
     */
    public function review(User $actor, ProgramSuccessStory $story, SuccessStoryStatus $decision, string $fingerprint): bool
    {
        return DB::transaction(function () use ($actor, $story, $decision, $fingerprint): bool {
            $fresh = ProgramSuccessStory::query()->whereKey($story->getKey())->lockForUpdate()->firstOrFail();
            if (! hash_equals($fresh->fingerprint(), $fingerprint)) {
                return false;
            }

            if ($fresh->status === $decision) {
                return true;
            }

            $fresh->update([
                'status' => $decision,
                'reviewed_by' => $actor->getKey(),
                'reviewed_at' => now(),
            ]);

            $this->activity->record(
                (int) $fresh->training_program_id,
                $decision === SuccessStoryStatus::Published ? ProgramActivityAction::StoryPublished : ProgramActivityAction::StoryDeclined,
                $fresh,
                (string) $fresh->user?->name,
                [],
                $actor,
            );

            return true;
        });
    }

    /**
     * @return Collection<int, ProgramSuccessStory>
     */
    public function publicFor(TrainingProgram $program): Collection
    {
        return $program->successStories()
            ->public()
            ->with('user:id,name,first_name,family_name')
            ->latest('reviewed_at')
            ->latest('id')
            ->get();
    }

    /**
     * @return array<string, int> status value => count, plus '' for all
     */
    public function counts(TrainingProgram $program): array
    {
        $counts = $program->successStories()->toBase()
            ->selectRaw('status, count(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status')
            ->map(fn ($c): int => (int) $c);

        $out = [];
        foreach (SuccessStoryStatus::cases() as $status) {
            $out[$status->value] = $counts->get($status->value, 0);
        }

        return $out + ['' => $counts->sum()];
    }

    /** Average over every rating received, not only the published ones. */
    public function averageRating(TrainingProgram $program): ?float
    {
        $average = $program->successStories()->avg('rating');

        return $average === null ? null : round((float) $average, 1);
    }
}
