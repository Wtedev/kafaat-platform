<?php

namespace App\Models;

use App\Enums\SuccessStoryStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a beneficiary wrote about a program, with a rating out of five.
 */
class ProgramSuccessStory extends Model
{
    protected $fillable = [
        'training_program_id',
        'user_id',
        'body',
        'rating',
        'status',
        'consented_at',
        'submitted_at',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'status' => SuccessStoryStatus::class,
            'consented_at' => 'datetime',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /** Approved stories whose writer still has an active account. */
    public function scopePublic(Builder $query): void
    {
        $query->where('status', SuccessStoryStatus::Published->value)
            ->whereHas('user', fn (Builder $q) => $q->operational());
    }

    /** First and family name only: the full name is never shown to visitors. */
    public function publicName(): string
    {
        $short = trim(trim((string) $this->user?->first_name).' '.trim((string) $this->user?->family_name));

        return $short !== '' ? $short : trim((string) $this->user?->name);
    }

    /** Changes whenever the writer edits the text or rating, so staff approve exactly what they read. */
    public function fingerprint(): string
    {
        return hash('sha256', $this->rating.'|'.$this->body);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(TrainingProgram::class, 'training_program_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
