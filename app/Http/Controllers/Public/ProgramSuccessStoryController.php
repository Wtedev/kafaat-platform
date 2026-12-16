<?php

namespace App\Http\Controllers\Public;

use App\Enums\ProgramStatus;
use App\Enums\SuccessStoryStatus;
use App\Http\Controllers\Controller;
use App\Models\TrainingProgram;
use App\Services\Programs\ProgramSuccessStories;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The page behind the link staff send to beneficiaries: sign in, write the story, rate the program.
 */
class ProgramSuccessStoryController extends Controller
{
    public const MIN_LENGTH = 20;

    public const MAX_LENGTH = 1200;

    public function __construct(
        private readonly ProgramSuccessStories $stories,
    ) {}

    public function show(Request $request, TrainingProgram $trainingProgram): View
    {
        abort_if($trainingProgram->status !== ProgramStatus::Published, 404);

        $user = $request->user();
        $story = $user ? $this->stories->storyOf($user, $trainingProgram) : null;
        $canWrite = $user !== null && $this->stories->canWrite($user, $trainingProgram);
        $editable = $canWrite && $story?->status !== SuccessStoryStatus::Published;

        return view('public.programs.success-story', [
            'trainingProgram' => $trainingProgram,
            'story' => $story,
            'state' => match (true) {
                $user === null => 'guest',
                $editable && ($story === null || $request->boolean('edit') || $request->session()->has('errors')) => 'form',
                $story !== null => 'sent',
                default => 'not-allowed',
            },
            'editable' => $editable,
            'minLength' => self::MIN_LENGTH,
            'maxLength' => self::MAX_LENGTH,
        ]);
    }

    public function store(Request $request, TrainingProgram $trainingProgram): RedirectResponse
    {
        abort_if($trainingProgram->status !== ProgramStatus::Published, 404);
        abort_unless($this->stories->canWrite($request->user(), $trainingProgram), 403);

        // Not named «body»: the support widget on the same page refills its own field from old('body').
        // Browsers send line breaks as two characters; count each as one, like the counter on the page.
        $request->merge(['story' => trim(str_replace("\r\n", "\n", (string) $request->input('story')))]);

        // Own error bag: the support widget on every public page opens itself on default-bag errors.
        $data = $request->validateWithBag('story', [
            'story' => ['required', 'string', 'min:'.self::MIN_LENGTH, 'max:'.self::MAX_LENGTH],
            'rating' => ['required', 'integer', 'between:1,5'],
            'consent' => ['accepted'],
        ], [
            'story.required' => 'اكتب تعليقك أولاً.',
            'story.min' => 'التعليق قصير، اكتب '.self::MIN_LENGTH.' حرفاً على الأقل.',
            'story.max' => 'التعليق أطول من الحد المسموح ('.self::MAX_LENGTH.' حرف).',
            'rating.required' => 'اختر تقييمك للبرنامج من 5 نجوم.',
            'rating.*' => 'التقييم من نجمة إلى 5 نجوم.',
            'consent.accepted' => 'يلزم الموافقة على النشر لإرسال القصة.',
        ]);

        $story = $this->stories->submit($request->user(), $trainingProgram, $data['story'], (int) $data['rating']);
        $page = redirect()->route('public.programs.story', $trainingProgram->slug);

        return $story === null
            ? $page->with('error', 'نُشرت قصتك من قبل، ولا يمكن تعديلها.')
            : $page;
    }
}
