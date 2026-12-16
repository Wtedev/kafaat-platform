<?php

namespace App\Http\Controllers\StaffUi;

use App\Enums\SuccessStoryStatus;
use App\Http\Controllers\Controller;
use App\Models\ProgramSuccessStory;
use App\Models\TrainingProgram;
use App\Models\User;
use App\Services\Programs\ProgramSuccessStories;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The success stories tab: approve a beneficiary's story for the program page, or keep it off it.
 */
class StaffProgramStoryController extends Controller
{
    public function review(Request $request, TrainingProgram $program, ProgramSuccessStory $story, ProgramSuccessStories $stories): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $actor->canAccessFilamentAdmin() && $actor->can('update', $program), 403);
        abort_unless((int) $story->training_program_id === (int) $program->getKey(), 404);

        $data = $request->validate([
            'decision' => ['required', Rule::in([SuccessStoryStatus::Published->value, SuccessStoryStatus::Declined->value])],
            'fingerprint' => ['required', 'string', 'size:64'],
            'status' => ['nullable', Rule::enum(SuccessStoryStatus::class)],
        ]);

        $decision = SuccessStoryStatus::from($data['decision']);
        $back = redirect()->route('staff-ui.programs.tab', array_filter([$program, 'stories', 'status' => $data['status'] ?? null]));

        if (! $stories->review($actor, $story, $decision, $data['fingerprint'])) {
            return $back->withErrors(['status' => 'عدّل المستفيد قصته بعد فتح الصفحة. راجع النص الجديد ثم اتخذ القرار.']);
        }

        return $back->with('status', $decision === SuccessStoryStatus::Published
            ? 'نُشرت القصة في صفحة البرنامج.'
            : 'لن تظهر القصة في صفحة البرنامج.');
    }
}
