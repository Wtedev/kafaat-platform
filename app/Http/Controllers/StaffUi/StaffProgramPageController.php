<?php

namespace App\Http\Controllers\StaffUi;

use App\Enums\AttendanceLinkMode;
use App\Enums\ProgramActivityAction;
use App\Enums\ProgramStatus;
use App\Enums\RegistrationStatus;
use App\Enums\SuccessStoryStatus;
use App\Enums\SurveyQuestionType;
use App\Enums\SurveyType;
use App\Filament\Resources\TrainingProgramResource;
use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\ProgramActivity;
use App\Models\ProgramBroadcast;
use App\Models\ProgramSurvey;
use App\Models\SurveyCompletion;
use App\Models\SurveyTemplate;
use App\Models\TrainingProgram;
use App\Models\User;
use App\Services\Exports\ProgramRegistrationExportAuthorization;
use App\Services\Programs\ProgramSuccessStories;
use App\Services\StaffUi\StaffProgramBroadcasts;
use App\Services\StaffUi\StaffProgramCalendar;
use App\Services\StaffUi\StaffProgramCertificates;
use App\Services\StaffUi\StaffProgramRegistrations;
use App\Services\StaffUi\StaffProgramSettings;
use App\Services\StaffUi\StaffProgramStatus;
use App\Services\StaffUi\StaffProgramWizard;
use App\Services\Surveys\ProgramSurveyService;
use App\Support\CertificateAuthorization;
use App\Support\Exports\ProgramRegistrationExportColumns;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The program page in the new staff UI: one URL per tab.
 */
class StaffProgramPageController extends Controller
{
    /** Tab key => label, in working order. */
    public const TABS = [
        'about' => 'عن البرنامج',
        'registrations' => 'التسجيلات',
        'attendance' => 'التحضير',
        'surveys' => 'الاستبيانات',
        'certificates' => 'الشهادات',
        'stories' => 'قصص النجاح',
        'broadcasts' => 'الرسائل',
        'activity' => 'سجل النشاط',
        'settings' => 'الإعدادات',
    ];

    /** Tabs that are built in the new UI; the rest still live in the current admin panel. */
    private const BUILT_TABS = ['about', 'registrations', 'attendance', 'surveys', 'certificates', 'stories', 'broadcasts', 'activity', 'settings'];

    public function __construct(
        private readonly StaffProgramWizard $wizard,
        private readonly StaffProgramSettings $settings,
        private readonly StaffProgramStatus $status,
    ) {}

    public function show(Request $request, TrainingProgram $program, string $tab = 'about'): View
    {
        $actor = $this->actor($request);
        abort_unless($actor->can('view', $program), 403);
        abort_unless(array_key_exists($tab, self::TABS), 404);

        if ($tab === 'settings') {
            abort_unless($actor->can('update', $program), 403);
        }

        if (in_array($tab, ['registrations', 'attendance', 'surveys', 'certificates', 'stories', 'broadcasts'], true)) {
            abort_unless($actor->can('viewOperational', $program), 403);
        }

        $program->loadCount([
            'registrations',
            'registrations as pending_registrations_count' => fn ($q) => $q->where('status', RegistrationStatus::Pending->value),
            'registrations as approved_registrations_count' => fn ($q) => $q->whereIn('status', [
                RegistrationStatus::Approved->value,
                RegistrationStatus::Completed->value,
            ]),
            'prepDays',
            'successStories as pending_stories_count' => fn ($q) => $q->where('status', SuccessStoryStatus::Pending->value),
        ]);

        $data = [
            'staffName' => $actor->name,
            'staffEmail' => $actor->email,
            'program' => $program,
            'tab' => $tab,
            'tabs' => $this->tabs($actor, $program, $tab),
            'programStatus' => $this->status,
            'availability' => $this->status->registrationAvailability($program),
            'canUpdate' => $actor->can('update', $program),
            'canResumeWizard' => $program->status === ProgramStatus::Draft
                && $this->wizard->canContinue($actor, $program)
                && $this->wizard->firstInvalidStoredStep($program) !== null,
            'adminUrl' => TrainingProgramResource::getUrl('view', ['record' => $program]),
        ];

        return view('staff-ui.programs.show', $data + match ($tab) {
            'about' => $this->aboutData($program),
            'activity' => $this->activityData($request, $program),
            'registrations' => $this->registrationsData($request, $actor, $program),
            'attendance' => $this->attendanceData($request, $program),
            'certificates' => $this->certificatesData($request, $actor, $program),
            'surveys' => $this->surveysData($request, $actor, $program),
            'stories' => $this->storiesData($request, $actor, $program),
            'broadcasts' => $this->broadcastsData($request, $actor, $program),
            'settings' => $this->settingsData($actor, $program),
            default => [],
        });
    }

    public function updateSettings(Request $request, TrainingProgram $program, string $section): RedirectResponse
    {
        $actor = $this->actor($request);
        abort_unless($actor->can('update', $program), 403);
        abort_unless(array_key_exists($section, StaffProgramSettings::SECTIONS), 404);

        $changed = $this->settings->updateSection($actor, $program, $section, $request->all(), $request->file('image'));

        return redirect()
            ->to(route('staff-ui.programs.tab', [$program, 'settings']).'#'.$section)
            ->with('status', $changed === []
                ? 'لا تغييرات في «'.StaffProgramSettings::SECTION_LABELS[$section].'».'
                : 'تم حفظ «'.StaffProgramSettings::SECTION_LABELS[$section].'».');
    }

    public function updateStatus(Request $request, TrainingProgram $program): RedirectResponse
    {
        $actor = $this->actor($request);
        $action = (string) $request->input('action');

        match ($action) {
            'publish' => $this->settings->publish($actor, $program),
            'unpublish' => $this->settings->unpublish($actor, $program),
            'archive' => $this->settings->archive($actor, $program),
            'restore' => $this->settings->restore($actor, $program),
            default => abort(422),
        };

        return redirect()
            ->to(route('staff-ui.programs.tab', [$program, 'settings']).'#status')
            ->with('status', match ($action) {
                'publish' => 'تم نشر البرنامج.',
                'unpublish' => 'أصبح البرنامج مسودة ولم يعد ظاهراً للزوار.',
                'archive' => 'تمت أرشفة البرنامج.',
                default => 'تمت استعادة البرنامج كمسودة.',
            });
    }

    public function previewMail(Request $request, TrainingProgram $program): RedirectResponse
    {
        $actor = $this->actor($request);
        abort_unless($actor->can('update', $program), 403);

        $this->settings->updateSection($actor, $program, 'message', $request->all());
        $this->wizard->sendPreview($actor, $program, $request->all());

        return redirect()
            ->to(route('staff-ui.programs.tab', [$program, 'settings']).'#message')
            ->with('status', 'تم حفظ الرسالة وإرسال نسخة تجريبية إلى بريدك.');
    }

    public function acceptancePreview(Request $request, TrainingProgram $program): JsonResponse
    {
        $actor = $this->actor($request);
        abort_unless($actor->can('update', $program), 403);

        return response()->json(['lines' => $this->wizard->acceptanceLinesFromInput($request->all())]);
    }

    /**
     * @return list<array{id: string, label: string, href: string, active: bool, built: bool, count?: string}>
     */
    private function tabs(User $actor, TrainingProgram $program, string $current): array
    {
        $tabs = [];
        foreach (self::TABS as $key => $label) {
            if ($key === 'settings' && ! $actor->can('update', $program)) {
                continue;
            }

            $tabs[] = [
                'id' => $key,
                'label' => $label,
                'href' => route('staff-ui.programs.tab', [$program, $key]),
                'active' => $key === $current,
                'built' => in_array($key, self::BUILT_TABS, true),
            ] + ($key === 'stories' && $program->pending_stories_count > 0
                ? ['count' => en_num($program->pending_stories_count)]
                : []);
        }

        return $tabs;
    }

    /**
     * @return array<string, mixed>
     */
    private function aboutData(TrainingProgram $program): array
    {
        return [
            'certificatesCount' => Certificate::query()
                ->where('certificateable_type', $program->getMorphClass())
                ->where('certificateable_id', $program->getKey())
                ->count(),
            'surveyCompletionsCount' => SurveyCompletion::query()
                ->whereHas('survey', fn ($q) => $q->where('training_program_id', $program->getKey()))
                ->count(),
            'calendar' => app(StaffProgramCalendar::class)->build($program),
            'recentActivity' => $program->activities()->with('actor:id,name')->limit(5)->get(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function registrationsData(Request $request, User $actor, TrainingProgram $program): array
    {
        $service = app(StaffProgramRegistrations::class);
        $filters = $service->filters($request->query());

        return [
            'filters' => $filters,
            'statusCounts' => $service->statusCounts($program),
            'registrationRows' => $service->query($program, $filters)
                ->with(['user:id,name,email,phone,identity_category', 'user.profile:id,user_id,gender,birth_date'])
                ->latest('created_at')
                ->latest('id')
                ->paginate(25)
                ->withQueryString(),
            'canApprove' => $actor->hasPermissionTo('registrations.approve'),
            'canReject' => $actor->hasPermissionTo('registrations.reject'),
            'canExport' => ProgramRegistrationExportAuthorization::canExport($actor, $program),
            'exportColumns' => ProgramRegistrationExportColumns::groupedOptionLabels($actor, $program),
            'exportGroupTitles' => ProgramRegistrationExportColumns::groupTitles(),
            'exportDefaults' => ProgramRegistrationExportAuthorization::defaultColumnKeysFor($actor, $program),
            'previewTarget' => $service->query($program, $filters)->where('status', RegistrationStatus::Pending->value)->value('id'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function attendanceData(Request $request, TrainingProgram $program): array
    {
        return [
            'attendanceLinks' => $program->attendanceLinks()
                ->whereNull('cancelled_at')
                ->withCount('marks')
                ->orderBy('id')
                ->get(),
            'linkModes' => AttendanceLinkMode::cases(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function certificatesData(Request $request, User $actor, TrainingProgram $program): array
    {
        $service = app(StaffProgramCertificates::class);
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 60);
        $rows = $service->rows($program, $search)->paginate(50)->withQueryString();
        $ids = $rows->getCollection()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $days = $service->days($program);
        $surveys = $service->surveys($program);

        return [
            'certRows' => $rows,
            'certSearch' => $search,
            'certDays' => $days,
            'certCheckIns' => $service->checkIns($days, $ids),
            'certSurveys' => $surveys,
            'certSurveyAnswers' => $service->surveyAnswers($surveys, $ids),
            'certIssued' => $service->certificates($program),
            'certCanIssue' => CertificateAuthorization::canIssue($actor),
            'certCanExport' => $actor->can('exportRegistrants', $program),
            'certBackgroundReady' => $service->backgroundReady($program),
            'certDesignerUrl' => route('certificate-designer.edit', $program),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function storiesData(Request $request, User $actor, TrainingProgram $program): array
    {
        $service = app(ProgramSuccessStories::class);
        $status = SuccessStoryStatus::tryFrom((string) $request->query('status', ''));
        $url = route('public.programs.story', $program->slug);

        return [
            'storyUrl' => $url,
            'storyShareText' => 'شاركنا قصة نجاحك في «'.$program->title.'»: '.$url,
            'storyStatus' => $status->value ?? '',
            'storyCounts' => $service->counts($program),
            'storyAverage' => $service->averageRating($program),
            'storyRows' => $program->successStories()
                ->when($status !== null, fn ($q) => $q->where('status', $status->value))
                ->with(['user:id,name', 'reviewer:id,name'])
                ->orderByRaw('case when status = ? then 0 else 1 end', [SuccessStoryStatus::Pending->value])
                ->latest('submitted_at')
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
            'canSendBroadcasts' => $actor->can('create', [ProgramBroadcast::class, $program]),
        ];
    }

    /**
     * A ready message for the broadcasts tab; staff still choose who gets it and press send.
     *
     * @return array{subject: string, content: string}
     */
    private function storyInvitation(TrainingProgram $program): array
    {
        return [
            'subject' => 'شاركنا قصة نجاحك في '.$program->title,
            'content' => "يسعدنا أن نعرف ماذا أضاف لك البرنامج.\n\nسجّل دخولك من الرابط التالي، واكتب قصتك وقيّم البرنامج من 5 نجوم:\n"
                .route('public.programs.story', $program->slug),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function broadcastsData(Request $request, User $actor, TrainingProgram $program): array
    {
        $segments = app(StaffProgramBroadcasts::class);
        $canSend = $actor->can('create', [ProgramBroadcast::class, $program]);
        $editing = null;
        if ($canSend && $request->filled('edit')) {
            $editing = $program->broadcasts()->whereKey((int) $request->query('edit'))->where('status', 'draft')->first();
        }

        return [
            'messageLog' => $segments->log($program, max(1, (int) $request->query('page', 1)), route('staff-ui.programs.tab', [$program, 'broadcasts'])),
            'broadcastSegments' => $canSend ? $segments->segments($program) : [],
            'canSendBroadcasts' => $canSend,
            'editingBroadcast' => $editing,
            'editingSegment' => $editing ? $segments->keyFor($editing) : null,
            'composePrefill' => $request->query('compose') === 'story' ? $this->storyInvitation($program) : null,
            'composeOpen' => $editing !== null || $request->query('compose') === 'story' || $request->boolean('compose') || session()->hasOldInput('subject'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function surveysData(Request $request, User $actor, TrainingProgram $program): array
    {
        $service = app(ProgramSurveyService::class);
        $surveys = $program->surveys()->with(['questions' => fn ($q) => $q->orderBy('position')])->get()
            ->sortBy(fn (ProgramSurvey $s): int => array_search($s->type, SurveyType::cases(), true))
            ->values();
        $editing = $actor->can('update', $program)
            ? $surveys->firstWhere('id', (int) $request->query('edit'))
            : null;

        return [
            'surveys' => $surveys,
            'surveyStats' => $surveys->mapWithKeys(fn (ProgramSurvey $s): array => [$s->id => [
                'responses' => $service->responseCount($s),
                'eligible' => $service->eligibleCount($s),
                'locked' => $service->questionsLocked($s),
            ]])->all(),
            'surveyReports' => $surveys->mapWithKeys(fn (ProgramSurvey $s): array => [$s->id => $service->report($s)])->all(),
            'surveyTemplates' => SurveyTemplate::query()->orderBy('title')->pluck('title', 'id')->all(),
            'editingSurvey' => $editing,
            'questionTypes' => SurveyQuestionType::cases(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function activityData(Request $request, TrainingProgram $program): array
    {
        $groups = ProgramActivityAction::groupOptions();
        $group = (string) $request->query('group', '');
        if (! array_key_exists($group, $groups)) {
            $group = '';
        }

        $query = ProgramActivity::query()
            ->where('training_program_id', $program->getKey())
            ->with('actor:id,name')
            ->latest('created_at')
            ->latest('id');

        if ($group !== '') {
            $query->whereIn('action', ProgramActivityAction::valuesInGroup($group));
        }

        return [
            'activities' => $query->paginate(30)->withQueryString(),
            'activityGroups' => $groups,
            'activityGroup' => $group,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function settingsData(User $actor, TrainingProgram $program): array
    {
        return [
            ...StaffProgramWizard::formOptions(),
            'acceptancePreview' => $this->wizard->acceptancePreview($program),
            'sectionLabels' => StaffProgramSettings::SECTION_LABELS,
            'canPublish' => $actor->can('publish', $program),
            'canArchive' => $actor->can('archive', $program),
            'notifyOn' => $program->notify_on_publish && $program->notify_milestones && $program->notify_registrants_on_update,
        ];
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $actor->canAccessFilamentAdmin(), 403);

        return $actor;
    }
}
