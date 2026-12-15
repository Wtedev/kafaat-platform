<?php

namespace App\Services\StaffOperations;

use App\Models\BoardMember;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\EntityNote;
use App\Models\GovernanceCommittee;
use App\Models\GovernanceCommitteeMember;
use App\Models\GovernanceDocument;
use App\Models\InvestmentDecisionItem;
use App\Models\InvestmentDecisionYear;
use App\Models\MediaPhoto;
use App\Models\News;
use App\Models\NewsImage;
use App\Models\Partner;
use App\Models\Profile;
use App\Models\ProfileRecommendation;
use App\Models\ProgramAttendance;
use App\Models\ProgramAttendanceChecker;
use App\Models\ProgramAttendanceLink;
use App\Models\ProgramAttendanceMark;
use App\Models\ProgramBroadcast;
use App\Models\ProgramPrepDay;
use App\Models\ProgramRegistration;
use App\Models\ProgramSurvey;
use App\Models\ProgramSurveyQuestion;
use App\Models\Regulation;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\SurveyTemplate;
use App\Models\TrainingProgram;
use App\Models\User;
use App\Models\UserDocument;
use App\Models\VolunteerOpportunity;
use Illuminate\Support\Str;

/**
 * What the staff operations log records and how it names it.
 *
 * `personal` marks records about a person: the log keeps which fields changed,
 * never their values, and links to the account instead of copying the name.
 */
final class StaffOperationCatalog
{
    public const ACTIONS = [
        'created' => 'إضافة',
        'updated' => 'تعديل',
        'deleted' => 'حذف',
        'restored' => 'استعادة',
        'export' => 'تصدير أو تنزيل',
        'request' => 'إجراء',
        'login' => 'تسجيل دخول',
        'logout' => 'تسجيل خروج',
    ];

    public const SECTIONS = [
        'programs' => 'البرامج',
        'registrations' => 'التسجيلات',
        'attendance' => 'التحضير',
        'surveys' => 'الاستبيانات',
        'certificates' => 'الشهادات',
        'broadcasts' => 'الرسائل',
        'volunteering' => 'الفرص التطوعية',
        'users' => 'المستخدمون',
        'content' => 'محتوى الموقع',
        'governance' => 'الحوكمة',
        'support' => 'الدعم',
        'account' => 'الدخول والحساب',
        'other' => 'أخرى',
    ];

    /** @var array<class-string, array{section: string, label: string, title?: string, personal?: bool}> */
    public const MODELS = [
        TrainingProgram::class => ['section' => 'programs', 'label' => 'برنامج', 'title' => 'title'],
        ProgramPrepDay::class => ['section' => 'programs', 'label' => 'يوم تحضير', 'title' => 'prep_date'],
        ProgramRegistration::class => ['section' => 'registrations', 'label' => 'طلب تسجيل', 'personal' => true],
        ProgramAttendance::class => ['section' => 'attendance', 'label' => 'حضور متدرب', 'personal' => true],
        ProgramAttendanceMark::class => ['section' => 'attendance', 'label' => 'حضور متدرب', 'personal' => true],
        ProgramAttendanceLink::class => ['section' => 'attendance', 'label' => 'رابط تحضير', 'title' => 'name'],
        ProgramAttendanceChecker::class => ['section' => 'attendance', 'label' => 'مسؤول تحضير', 'personal' => true],
        ProgramSurvey::class => ['section' => 'surveys', 'label' => 'استبيان'],
        ProgramSurveyQuestion::class => ['section' => 'surveys', 'label' => 'سؤال استبيان', 'title' => 'prompt'],
        SurveyTemplate::class => ['section' => 'surveys', 'label' => 'نموذج استبيان', 'title' => 'title'],
        Certificate::class => ['section' => 'certificates', 'label' => 'شهادة', 'personal' => true],
        CertificateTemplate::class => ['section' => 'certificates', 'label' => 'تصميم شهادة'],
        ProgramBroadcast::class => ['section' => 'broadcasts', 'label' => 'رسالة', 'title' => 'subject'],
        VolunteerOpportunity::class => ['section' => 'volunteering', 'label' => 'فرصة تطوعية', 'title' => 'title'],
        User::class => ['section' => 'users', 'label' => 'حساب', 'personal' => true],
        Profile::class => ['section' => 'users', 'label' => 'ملف شخصي', 'personal' => true],
        ProfileRecommendation::class => ['section' => 'users', 'label' => 'توصية', 'personal' => true],
        UserDocument::class => ['section' => 'users', 'label' => 'مستند', 'personal' => true],
        EntityNote::class => ['section' => 'users', 'label' => 'ملاحظة', 'personal' => true],
        News::class => ['section' => 'content', 'label' => 'خبر', 'title' => 'title'],
        NewsImage::class => ['section' => 'content', 'label' => 'صورة خبر'],
        MediaPhoto::class => ['section' => 'content', 'label' => 'صورة', 'title' => 'title'],
        Partner::class => ['section' => 'content', 'label' => 'شريك', 'title' => 'name'],
        BoardMember::class => ['section' => 'governance', 'label' => 'عضو مجلس', 'title' => 'name'],
        GovernanceCommittee::class => ['section' => 'governance', 'label' => 'لجنة', 'title' => 'name'],
        GovernanceCommitteeMember::class => ['section' => 'governance', 'label' => 'عضو لجنة', 'title' => 'name'],
        GovernanceDocument::class => ['section' => 'governance', 'label' => 'وثيقة حوكمة', 'title' => 'title'],
        Regulation::class => ['section' => 'governance', 'label' => 'لائحة', 'title' => 'title'],
        InvestmentDecisionYear::class => ['section' => 'governance', 'label' => 'قرارات استثمارية', 'title' => 'title'],
        InvestmentDecisionItem::class => ['section' => 'governance', 'label' => 'قرار استثماري'],
        SupportTicket::class => ['section' => 'support', 'label' => 'تذكرة دعم', 'personal' => true],
        SupportTicketMessage::class => ['section' => 'support', 'label' => 'رد على تذكرة', 'personal' => true],
    ];

    /** Values that stay readable on personal records, because they describe a decision, not a person. */
    public const PERSONAL_VISIBLE_FIELDS = ['status', 'is_active', 'account_status', 'role_type', 'priority', 'training_date'];

    /** Fields the system touches on its own. */
    public const IGNORED_FIELDS = [
        'id', 'created_at', 'updated_at', 'deleted_at', 'remember_token', 'last_login_at', 'email_verified_at',
        'updated_by', 'created_by', 'notification_prefs_set_at', 'last_message_at', 'slug', 'request_id',
    ];

    /** Operations that can finish without changing a tracked record. Pattern => [action, section, label]. */
    public const ROUTES = [
        'verification.verify' => ['login', 'account', 'تأكيد رمز التحقق'],
        'certificates.download' => ['export', 'certificates', 'تنزيل شهادة'],
        'staff-ui.users.export' => ['export', 'users', 'طلب تصدير المستفيدين'],
        'staff-ui.users.export.download' => ['export', 'users', 'تنزيل ملف المستفيدين'],
        'staff-ui.programs.registrations.export' => ['export', 'registrations', 'تصدير التسجيلات'],
        'staff-ui.programs.certificates.export' => ['export', 'certificates', 'تصدير حالة الشهادات'],
        'staff-ui.programs.surveys.export' => ['export', 'surveys', 'تصدير الاستبيان'],
        'admin.beneficiaries.cv-pdf' => ['export', 'users', 'تنزيل ملخص مستفيد'],
        'admin.beneficiaries.cv-file.download' => ['export', 'users', 'تنزيل سيرة ذاتية'],
        'admin.beneficiaries.identity.reveal' => ['request', 'users', 'عرض رقم هوية كامل'],
        'staff-ui.users.staff.role' => ['request', 'users', 'تغيير دور موظف'],
        'staff-ui.users.staff.invitation' => ['request', 'users', 'إرسال دعوة موظف'],
        'staff-ui.users.staff.password-reset' => ['request', 'users', 'إرسال رابط تعيين كلمة المرور'],
        'staff-ui.users.identity.update' => ['request', 'users', 'تعديل رقم الهوية'],
        'staff-ui.users.activation' => ['request', 'users', 'تفعيل حساب أو إيقافه'],
        'staff-ui.users.*' => ['request', 'users', 'إجراء على المستخدمين'],
        'staff-ui.programs.registrations.bulk' => ['request', 'registrations', 'إجراء جماعي على التسجيلات'],
        'staff-ui.programs.registrations.*' => ['request', 'registrations', 'إجراء على التسجيلات'],
        'staff-ui.programs.certificates.issue' => ['request', 'certificates', 'إصدار شهادات'],
        'staff-ui.programs.attendance.*' => ['request', 'attendance', 'إجراء على التحضير'],
        'staff-ui.programs.surveys.*' => ['request', 'surveys', 'إجراء على الاستبيانات'],
        'staff-ui.programs.broadcasts.*' => ['request', 'broadcasts', 'إجراء على الرسائل'],
        'staff-ui.programs.*' => ['request', 'programs', 'إجراء على البرامج'],
        'staff-ui.volunteering.*' => ['request', 'volunteering', 'إجراء على الفرص التطوعية'],
        'staff-ui.profile.*' => ['request', 'account', 'تعديل بيانات حسابه'],
        'certificate-designer.*' => ['request', 'certificates', 'تعديل تصميم شهادة'],
    ];

    /** GET routes worth a record: files that leave the platform. */
    public const DOWNLOAD_ROUTES = [
        'certificates.download',
        'staff-ui.users.export.download',
        'staff-ui.programs.registrations.export',
        'staff-ui.programs.surveys.export',
        'admin.beneficiaries.cv-pdf',
        'admin.beneficiaries.cv-file.download',
    ];

    public const FIELDS = [
        'title' => 'العنوان',
        'name' => 'الاسم',
        'description' => 'الوصف',
        'status' => 'الحالة',
        'external_url' => 'رابط التسجيل',
        'capacity' => 'السعة',
        'hours_expected' => 'الساعات المتوقعة',
        'start_date' => 'تاريخ البداية',
        'end_date' => 'تاريخ النهاية',
        'published_at' => 'وقت النشر',
        'notify_on_publish' => 'إشعار عند النشر',
        'image' => 'الصورة',
        'is_active' => 'مفعّل',
        'account_status' => 'حالة الحساب',
        'role_type' => 'الدور',
        'email' => 'البريد',
        'phone' => 'الجوال',
        'first_name' => 'الاسم الأول',
        'father_name' => 'اسم الأب',
        'grandfather_name' => 'اسم الجد',
        'family_name' => 'اسم العائلة',
        'password' => 'كلمة المرور',
        'notes' => 'الملاحظات',
        'body' => 'النص',
        'content' => 'المحتوى',
        'subject' => 'العنوان',
        'rejected_reason' => 'سبب الرفض',
        'training_date' => 'يوم التحضير',
        'sort_order' => 'الترتيب',
    ];

    /**
     * @return array{0: string, 1: string, 2: string}|null
     */
    public static function route(?string $name): ?array
    {
        foreach (self::ROUTES as $pattern => $definition) {
            if ($name !== null && Str::is($pattern, $name)) {
                return $definition;
            }
        }

        return null;
    }

    public static function subjectTypeLabel(?string $type): ?string
    {
        foreach (self::MODELS as $class => $definition) {
            if (class_basename($class) === $type) {
                return $definition['label'];
            }
        }

        return null;
    }
}
