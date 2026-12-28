<?php

namespace App\Services\Certificates;

use App\Enums\CertificateFieldKey;
use App\Models\CertificateTemplate;
use App\Models\TrainingProgram;
use App\Support\PublicDiskPath;
use Illuminate\Support\Facades\Storage;

/**
 * The official Kafaat certificate. Every program uses it, filled from the program's
 * own data, until staff upload another background in the designer.
 *
 * The background is Certificate.ai without its editable text. Positions, sizes and
 * colours below are the ones measured in that file.
 */
final class CertificateDefaultDesign
{
    /**
     * Stored in background_path once staff save the official design. A blank path means
     * nobody has saved a design yet, which automatic issuing still refuses.
     */
    public const BACKGROUND = 'default:kafaat';

    public const ASSET = 'images/certificates/kafaat-default.jpg';

    public const DEFAULT_PRESET = 'thanks';

    private const NAVY = '#475c84';

    /** Left edge of the text column, in percent of the page. */
    private const TEXT_LEFT = 22.9;

    private const TEAL = '#4f9399';

    /**
     * The design that will print: the saved one, or the official one when none is saved.
     * Null when a custom background was saved but its file is gone.
     */
    public static function resolve(TrainingProgram $program): ?CertificateTemplate
    {
        $program->loadMissing('certificateTemplate');
        $saved = $program->certificateTemplate;
        $design = $saved instanceof CertificateTemplate ? clone $saved : new CertificateTemplate(['elements' => []]);

        if (self::usesOfficialBackground($saved)) {
            // A draft that never had a background could not print, so it is not a finished design.
            if (blank($saved?->background_path) || blank($saved->elements)) {
                $design->elements = self::elements();
            }

            return $design;
        }

        return self::customFileExists($saved) ? $design : null;
    }

    public static function usesOfficialBackground(?CertificateTemplate $template): bool
    {
        return blank($template?->background_path) || $template->background_path === self::BACKGROUND;
    }

    /** Whether a certificate can be printed for the program right now. */
    public static function isPrintable(TrainingProgram $program): bool
    {
        return self::resolve($program) !== null;
    }

    /** Whether staff reviewed and saved a design. Automatic issuing needs this. */
    public static function isSaved(TrainingProgram $program): bool
    {
        $program->loadMissing('certificateTemplate');

        return filled($program->certificateTemplate?->background_path) && self::isPrintable($program);
    }

    public static function backgroundFile(CertificateTemplate $design): string
    {
        return self::usesOfficialBackground($design)
            ? public_path(self::ASSET)
            : Storage::disk('public')->path((string) $design->background_path);
    }

    public static function backgroundUrl(?CertificateTemplate $template): ?string
    {
        return self::usesOfficialBackground($template)
            ? asset(self::ASSET)
            : PublicDiskPath::url($template?->background_path);
    }

    /**
     * @return array<string, array<string, float|int|string>>
     */
    public static function elements(): array
    {
        return [
            CertificateFieldKey::ProgramLogo->value => self::text(50, 11.8, 16, 'bold', '#ffffff', 'center', 16),
            CertificateFieldKey::CertificateType->value => self::text(50, 32.7, 26, 'bold', self::TEAL, 'center', 60),
            CertificateFieldKey::Intro->value => self::text(50, 46.1, 16, 'semibold', self::NAVY, 'right', 54.8),
            CertificateFieldKey::Greeting->value => self::text(66.2, 51.5, 16, 'semibold', self::TEAL, 'right', 22.4),
            CertificateFieldKey::BeneficiaryName->value => self::text(39.4, 51.5, 16, 'bold', self::NAVY, 'right', 33),
            CertificateFieldKey::Body->value => self::text(50, 61.2, 13.5, 'medium', self::NAVY, 'right', 54.8),
            CertificateFieldKey::Closing->value => self::text(50, 70.4, 12, 'medium', self::NAVY, 'center', 50),
        ];
    }

    /**
     * Where an optional field lands on the official design when staff switch it on,
     * clear of the fixed artwork.
     *
     * @return array<string, array<string, float|int|string>>
     */
    public static function optionalElements(): array
    {
        return [
            CertificateFieldKey::ProgramTitle->value => self::text(50, 39, 14, 'medium', self::NAVY, 'center', 60),
            CertificateFieldKey::Hours->value => self::text(14, 68, 11, 'regular', self::NAVY, 'center', 16),
            CertificateFieldKey::StartDate->value => self::text(14, 72, 11, 'regular', self::NAVY, 'center', 16),
            CertificateFieldKey::EndDate->value => self::text(14, 76, 11, 'regular', self::NAVY, 'center', 16),
            CertificateFieldKey::IssueDate->value => self::text(14, 80, 11, 'regular', self::NAVY, 'center', 16),
            CertificateFieldKey::CertificateNumber->value => self::text(50, 95.5, 9, 'regular', self::NAVY, 'center', 40),
            CertificateFieldKey::VerificationQr->value => ['x' => 87, 'y' => 75, 'size' => 22],
        ];
    }

    /**
     * Ready-made wording for each kind of certificate. The body carries on from the
     * beneficiary's name, and never depends on the beneficiary's gender.
     *
     * @return array<string, array{label: string, texts: array<string, string>, name: array{x: float, width: float}}>
     */
    public static function presets(TrainingProgram $program, mixed $hours): array
    {
        $association = 'جمعية كفاءات الأهلية لبناء قدرات الشباب بمنطقة القصيم';
        $details = self::programDetails($program, $hours);
        $preset = fn (string $label, string $intro, string $greeting, string $body, float $nameStart): array => [
            'label' => $label,
            // The name follows the greeting on the same line and runs to the text's left edge.
            'name' => ['x' => round(($nameStart + self::TEXT_LEFT) / 2, 2), 'width' => round($nameStart - self::TEXT_LEFT, 2)],
            'texts' => [
                CertificateFieldKey::CertificateType->value => $label,
                CertificateFieldKey::Intro->value => $intro.' '.$association,
                CertificateFieldKey::Greeting->value => $greeting,
                CertificateFieldKey::Body->value => $body.' «{البرنامج}»'.$details.'.',
                CertificateFieldKey::Closing->value => 'سائلين الله دوام التوفيق والسداد.',
            ],
        ];

        return [
            self::DEFAULT_PRESET => $preset('شهادة شكر وتقدير', 'تتقدّم', 'بخالص الشكر الجزيل إلى/', 'وذلك نظير المشاركة في', 55.9),
            'attendance' => $preset('شهادة حضور', 'تشهد', 'بحضور/', 'فعاليات', 69.8),
            'completion' => $preset('شهادة إتمام', 'تشهد', 'بإتمام/', 'متطلبات', 70.2),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function texts(TrainingProgram $program, mixed $hours): array
    {
        return self::presets($program, $hours)[self::DEFAULT_PRESET]['texts'];
    }

    /** Only the details the program really has, so no sentence prints with a gap in it. */
    private static function programDetails(TrainingProgram $program, mixed $hours): string
    {
        $details = '';
        $start = $program->start_date?->toDateString();
        $end = $program->end_date?->toDateString();

        if ($start !== null && $end !== null && $start !== $end) {
            $details .= '، خلال الفترة من {البداية} إلى {النهاية}';
        } elseif ($start !== null) {
            $details .= '، بتاريخ {البداية}';
        }

        if (is_numeric($hours) && (float) $hours > 0) {
            $details .= self::HOURS_DETAIL;
        }

        return $details;
    }

    /** Also sent to the designer, which adds or drops it as staff type the hours. */
    public const HOURS_DETAIL = '، بعدد ساعات: {الساعات}';

    /**
     * @return array<string, float|int|string>
     */
    private static function text(float $x, float $y, float $size, string $weight, string $color, string $align, float $width): array
    {
        return [
            'x' => $x,
            'y' => $y,
            'font' => 'diodrum',
            'weight' => $weight,
            'size' => $size,
            'color' => $color,
            'align' => $align,
            'width' => $width,
        ];
    }

    private static function customFileExists(?CertificateTemplate $template): bool
    {
        $relative = PublicDiskPath::normalize($template?->background_path);
        if ($relative === null || str_starts_with($relative, 'http://') || str_starts_with($relative, 'https://')) {
            return false;
        }

        return Storage::disk('public')->exists($relative);
    }
}
