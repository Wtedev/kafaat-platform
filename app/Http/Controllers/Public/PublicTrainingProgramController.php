<?php

namespace App\Http\Controllers\Public;

use App\Enums\CompetencyTrack;
use App\Exceptions\ProgramCapacityExceededException;
use App\Exceptions\RegistrationNotEligibleException;
use App\Exceptions\RegistrationWindowClosedException;
use App\Http\Controllers\Controller;
use App\Models\ProgramRegistration;
use App\Models\TrainingProgram;
use App\Services\ProgramAcceptanceConditionEvaluator;
use App\Services\ProgramRegistrationService;
use App\Services\Programs\ProgramSuccessStories;
use App\Services\Surveys\ProgramSurveyService;
use App\Support\ProgramAcceptanceConditions;
use App\Support\ProgramRegistrationQuestions;
use App\Support\ProgramRegistrationSuccessPresenter;
use Illuminate\Http\Request;

class PublicTrainingProgramController extends Controller
{
    public function __construct(
        private readonly ProgramRegistrationService $registrationService,
        private readonly ProgramAcceptanceConditionEvaluator $acceptanceEvaluator,
        private readonly ProgramSurveyService $surveys,
        private readonly ProgramSuccessStories $stories,
    ) {}

    public function index()
    {
        $programs = TrainingProgram::published()
            ->latest('published_at')
            ->paginate(12);

        return view('public.programs.index', [
            'programs' => $programs,
        ]);
    }

    public function track(CompetencyTrack $track)
    {
        $meta = config('competency_tracks.tracks.'.$track->value, []);

        $programs = TrainingProgram::published()
            ->forCompetencyTrack($track)
            ->latest('published_at')
            ->paginate(12);

        return view('public.programs.track', [
            'track' => $track,
            'meta' => $meta,
            'programs' => $programs,
        ]);
    }

    public function show(TrainingProgram $trainingProgram)
    {
        abort_if($trainingProgram->status->value !== 'published', 404);

        $userRegistration = null;
        $acceptanceEvaluation = null;
        if (auth()->check()) {
            $user = auth()->user();
            $userRegistration = $trainingProgram->registrations()
                ->where('user_id', $user->id)
                ->latest()
                ->first();

            if ($userRegistration === null
                && ProgramAcceptanceConditions::hasAny(
                    ProgramAcceptanceConditions::applicable($trainingProgram)
                )) {
                $acceptanceEvaluation = $this->acceptanceEvaluator->evaluate($trainingProgram, $user);
            }
        }

        $preSurvey = auth()->check() && $userRegistration === null
            ? $this->surveys->registrationPreSurvey($trainingProgram, auth()->user())
            : null;

        $successStories = $this->stories->publicFor($trainingProgram);
        $canWriteStory = $successStories->isNotEmpty()
            && auth()->check()
            && $this->stories->canWrite(auth()->user(), $trainingProgram)
            && $this->stories->storyOf(auth()->user(), $trainingProgram) === null;

        return view('public.programs.show', compact(
            'trainingProgram',
            'userRegistration',
            'acceptanceEvaluation',
            'preSurvey',
            'successStories',
            'canWriteStory',
        ));
    }

    public function register(Request $request, TrainingProgram $trainingProgram)
    {
        abort_if($trainingProgram->status->value !== 'published', 404);

        if (! $request->user()) {
            return redirect()->route('login');
        }

        if (! $request->user()->canRegisterForPublicOfferings()) {
            abort(403);
        }

        $inPerson = $trainingProgram->delivery_mode?->hasPhysicalComponent() ?? false;

        $missingProfile = ProgramAcceptanceConditions::missingProfileFieldsForRegistration(
            $trainingProgram,
            $request->user(),
        );
        if ($missingProfile !== []) {
            return redirect()->route('portal.profile.complete', [
                'return' => route('public.programs.show', $trainingProgram, false),
            ]);
        }

        $questions = ProgramRegistrationQuestions::forProgram($trainingProgram);
        $request->validate(
            [
                'attendance_acknowledgement' => ['accepted'],
                ...ProgramRegistrationQuestions::rules($questions),
            ],
            [
                'attendance_acknowledgement.accepted' => $inPerson
                    ? 'يلزم الإقرار بأنك قرأت تفاصيل البرنامج وتعرف موقع انعقاده وتستطيع الحضور.'
                    : 'يلزم الإقرار بأنك قرأت جميع تفاصيل البرنامج.',
                ...ProgramRegistrationQuestions::messages($questions),
            ],
        );

        // Pre survey popup: answering it is required to complete the registration request.
        $preSurvey = $this->surveys->registrationPreSurvey($trainingProgram, $request->user());
        $preAnswers = $preSurvey === null ? [] : $this->surveys->packAnswers(
            $preSurvey,
            (array) $request->input('pre_survey', []),
            'pre_survey',
        );

        try {
            $registration = $this->registrationService->register(
                $trainingProgram,
                $request->user(),
                ProgramRegistrationQuestions::answersFrom($request, $questions),
            );

            if ($preSurvey !== null) {
                $this->surveys->recordFor($preSurvey, $registration, $preAnswers);
            }

            return redirect()->route('public.programs.registered', [
                'trainingProgram' => $trainingProgram->slug,
                'registration' => $registration->getKey(),
            ]);
        } catch (RegistrationWindowClosedException) {
            return back()->with('error', $trainingProgram->publicRegistrationUnavailableHeading());
        } catch (ProgramCapacityExceededException) {
            return back()->with('error', 'البرنامج وصل إلى الحد الأقصى للمشتركين.');
        } catch (RegistrationNotEligibleException $e) {
            return back()->with('error', $e->userMessage());
        }
    }

    public function registered(Request $request, TrainingProgram $trainingProgram, ProgramRegistration $registration)
    {
        abort_if($trainingProgram->status->value !== 'published', 404);
        abort_unless((int) $registration->training_program_id === (int) $trainingProgram->id, 404);
        abort_unless($request->user() !== null && (int) $request->user()->id === (int) $registration->user_id, 403);

        $registration->loadMissing(['trainingProgram', 'user.profile']);
        $success = ProgramRegistrationSuccessPresenter::present(
            $trainingProgram,
            $registration,
            $request->user(),
        );

        return view('public.programs.registered', [
            'trainingProgram' => $trainingProgram,
            'registration' => $registration,
            'success' => $success,
        ]);
    }
}
