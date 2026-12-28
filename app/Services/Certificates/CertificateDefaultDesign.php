<?php

namespace App\Services\Certificates;

use App\Enums\CertificateFieldKey;
use App\Enums\CompetencyTrack;
use App\Models\CertificateTemplate;
use App\Models\TrainingProgram;
use App\Support\PublicDiskPath;
use Illuminate\Support\Facades\Storage;

/**
 * The official Kafaat certificate. Every program uses it, filled from the program's
 * own data, until staff upload another background in the designer.
 *
 * The background is Certificate.ai without its editable text. Positions, sizes and
 * widths are measured in that file. Colours are the association's brand colours.
 */
final class CertificateDefaultDesign
{
    /**
     * Stored in background_path once staff save the official design. A blank path means
     * nobody has saved a design yet, which automatic issuing still refuses.
     */
    public const BACKGROUND = 'default:kafaat';

    public const ASSET = 'images/certificates/kafaat-default.jpg';

    /** Raise it whenever an artwork file changes. */
    private const ASSET_VERSION = 3;

    public const DEFAULT_PRESET = 'completion';

    private const NAVY = '#335483';

    private const WHITE = '#ffffff';

    /** Where the name sits after the default greeting. */
    private const NAME_BOX = ['x' => 44.95, 'width' => 44.1];

    private const NAME_FONT = 'shamel';

    /** Left edge of the text column, in percent of the page. */
    private const TEXT_LEFT = 22.9;

    private const TEAL = '#1a9399';

    /** The first release measured the print colours too dull. Designs saved then still hold them. */
    private const FIRST_COLORS = ['#475c84' => self::NAVY, '#4f9399' => self::TEAL];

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
            $design->elements = blank($saved?->background_path) || blank($saved->elements)
                ? self::elements($program)
                : self::withNameFont(self::withCurrentName(self::withReadableTitle(self::withBrandColors($saved->elements), $program)));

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

    /** The official artwork, with its top shape in the colour of the program's competency track. */
    public static function asset(TrainingProgram $program): string
    {
        return match ($program->competency_track) {
            CompetencyTrack::Community => 'images/certificates/kafaat-default-community.jpg',
            CompetencyTrack::Professional => 'images/certificates/kafaat-default-professional.jpg',
            // Green is the Self track, and the original artwork for programs without a track.
            default => self::ASSET,
        };
    }

    public static function backgroundFile(CertificateTemplate $design, TrainingProgram $program): string
    {
        return self::usesOfficialBackground($design)
            ? public_path(self::asset($program))
            : Storage::disk('public')->path((string) $design->background_path);
    }

    public static function backgroundUrl(?CertificateTemplate $template, TrainingProgram $program): ?string
    {
        return self::usesOfficialBackground($template)
            // The version makes browsers drop the artwork they cached before it changed.
            ? asset(self::asset($program)).'?v='.self::ASSET_VERSION
            : PublicDiskPath::url($template?->background_path);
    }

    /**
     * @return array<string, array<string, float|int|string>>
     */
    public static function elements(TrainingProgram $program): array
    {
        return [
            CertificateFieldKey::ProgramLogo->value => self::text(50, 11.8, 16, 'bold', self::titleColor($program), 'center', 16, self::NAME_FONT),
            CertificateFieldKey::CertificateType->value => self::text(50, 32.7, 26, 'bold', self::TEAL, 'center', 60),
            CertificateFieldKey::Intro->value => self::text(50, 46.1, 16, 'semibold', self::NAVY, 'right', 54.8),
            CertificateFieldKey::Greeting->value => self::text(66.2, 51.5, 16, 'semibold', self::TEAL, 'right', 22.4),
            CertificateFieldKey::BeneficiaryName->value => self::text(self::NAME_BOX['x'], 51.5, 16, 'bold', self::NAVY, 'right', self::NAME_BOX['width']),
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
            CertificateFieldKey::ProgramTitle->value => self::text(50, 39, 14, 'bold', self::NAVY, 'center', 60, self::NAME_FONT),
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
     * beneficiary's name, and carries both genders where the grammar needs one.
     *
     * @return array<string, array{label: string, texts: array<string, string>, name: array{x: float, width: float}}>
     */
    public static function presets(TrainingProgram $program, mixed $hours): array
    {
        $association = 'جمعية كفاءات الأهلية لبناء قدرات الشباب بمنطقة القصيم';
        $noun = self::programNoun($program);
        $details = self::programDetails($program, $hours);
        $preset = fn (string $label, string $intro, string $greeting, string $body, float $nameStart): array => [
            'label' => $label,
            // The name follows the greeting on the same line and runs to the text's left edge.
            'name' => ['x' => round(($nameStart + self::TEXT_LEFT) / 2, 2), 'width' => round($nameStart - self::TEXT_LEFT, 2)],
            'texts' => [
                CertificateFieldKey::CertificateType->value => $label,
                CertificateFieldKey::Intro->value => sprintf($intro, $association),
                CertificateFieldKey::Greeting->value => $greeting,
                CertificateFieldKey::Body->value => $body.' '.$noun.'«{البرنامج}»'.$details.'.',
                CertificateFieldKey::Closing->value => 'سائلين الله دوام التوفيق والسداد.',
            ],
        ];

        return [
            self::DEFAULT_PRESET => $preset('شهادة إتمام', 'تشهد %s بأن', 'المتدرب/ـة:', 'قد أتمّ/ت بنجاح', 67),
            'attendance' => $preset('شهادة حضور', 'تشهد %s بأن', 'المتدرب/ـة:', 'قد حضر/ت', 67),
            'thanks' => $preset('شهادة شكر وتقدير', 'تتقدّم %s', 'بخالص الشكر الجزيل إلى/', 'وذلك نظير المشاركة في', 55.9),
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
        $held = self::programIsFeminine($program) ? 'المنعقدة' : 'المنعقد';
        $start = $program->start_date?->toDateString();
        $end = $program->end_date?->toDateString();

        if ($start !== null && $end !== null && $start !== $end) {
            $details .= '، '.$held.' خلال الفترة من {البداية} إلى {النهاية}';
        } elseif ($start !== null) {
            $details .= '، '.$held.' بتاريخ {البداية}';
        }

        if (is_numeric($hours) && (float) $hours > 0) {
            $details .= self::HOURS_DETAILS[self::hoursForm((float) $hours)];
        }

        return $details;
    }

    /** Also sent to the designer, which adds or drops one as staff type the hours. */
    public const HOURS_DETAILS = [
        'one' => '، بواقع ساعة تدريبية واحدة',
        'two' => '، بواقع ساعتين تدريبيتين',
        'few' => '، بواقع {الساعات} ساعات تدريبية',
        'many' => '، بواقع {الساعات} ساعة تدريبية',
    ];

    /** The Arabic noun form after a number. certificate-designer.js follows the same rule. */
    private static function hoursForm(float $hours): string
    {
        return match (true) {
            $hours === 1.0 => 'one',
            $hours === 2.0 => 'two',
            floor($hours) === $hours && $hours % 100 >= 3 && $hours % 100 <= 10 => 'few',
            default => 'many',
        };
    }

    /** Titles that already say what the program is, so the sentence does not say it twice. */
    private const TITLE_NOUNS = [
        'برنامج', 'ملتقى', 'ورشة', 'دورة', 'لقاء', 'فعالية', 'ندوة', 'محاضرة', 'مبادرة', 'معسكر', 'هاكاثون',
        'مؤتمر', 'منتدى', 'مسابقة', 'حملة', 'أمسية', 'جلسة', 'مخيم', 'رحلة', 'دبلوم', 'معرض', 'حفل',
    ];

    private static function programNoun(TrainingProgram $program): string
    {
        return self::titleNoun($program) === null ? 'برنامج ' : '';
    }

    private static function programIsFeminine(TrainingProgram $program): bool
    {
        return str_ends_with((string) self::titleNoun($program), 'ة');
    }

    private static function titleNoun(TrainingProgram $program): ?string
    {
        $first = preg_split('/\s+/u', trim((string) $program->title))[0] ?? '';
        $first = preg_replace('/^ال/u', '', $first);

        return in_array($first, self::TITLE_NOUNS, true) ? $first : null;
    }

    /**
     * @return array<string, float|int|string>
     */
    private static function text(float $x, float $y, float $size, string $weight, string $color, string $align, float $width, string $font = 'diodrum'): array
    {
        return [
            'x' => $x,
            'y' => $y,
            'font' => $font,
            'weight' => $weight,
            'size' => $size,
            'color' => $color,
            'align' => $align,
            'width' => $width,
        ];
    }

    /** White is unreadable on the yellow shape. */
    private static function titleColor(TrainingProgram $program): string
    {
        return $program->competency_track === CompetencyTrack::Community ? self::NAVY : self::WHITE;
    }

    /**
     * @param  array<string, mixed>  $elements
     * @return array<string, mixed>
     */
    private static function withBrandColors(array $elements): array
    {
        foreach ($elements as $key => $element) {
            $color = is_array($element) ? strtolower((string) ($element['color'] ?? '')) : '';
            if (isset(self::FIRST_COLORS[$color])) {
                $elements[$key]['color'] = self::FIRST_COLORS[$color];
            }
        }

        return $elements;
    }

    /**
     * A design saved before the program's track changed keeps the old default title colour.
     * A colour staff picked themselves is left alone.
     *
     * @param  array<string, mixed>  $elements
     * @return array<string, mixed>
     */
    private static function withReadableTitle(array $elements, TrainingProgram $program): array
    {
        $key = CertificateFieldKey::ProgramLogo->value;
        $color = $elements[$key]['color'] ?? null;

        if (is_string($color) && in_array(strtolower($color), [self::WHITE, self::NAVY], true)) {
            $elements[$key]['color'] = self::titleColor($program);
        }

        return $elements;
    }

    /**
     * Thanks was the default wording at first. A design saved then stored no wording of its
     * own, so it now prints completion, and its name moves up to the shorter greeting.
     *
     * @param  array<string, mixed>  $elements
     * @return array<string, mixed>
     */
    private static function withCurrentName(array $elements): array
    {
        $name = $elements[CertificateFieldKey::BeneficiaryName->value] ?? null;
        $greeting = $elements[CertificateFieldKey::Greeting->value] ?? null;

        if (is_array($name) && is_array($greeting) && ! isset($greeting['text'])
            && (float) ($name['x'] ?? 0) === 39.4 && (float) ($name['width'] ?? 0) === 33.0) {
            $elements[CertificateFieldKey::BeneficiaryName->value] = self::NAME_BOX + $name;
        }

        return $elements;
    }

    /**
     * The program's name is always in Shamel, which only has a regular and a bold weight.
     *
     * @param  array<string, mixed>  $elements
     * @return array<string, mixed>
     */
    private static function withNameFont(array $elements): array
    {
        foreach (CertificateFieldKey::cases() as $field) {
            $element = $elements[$field->value] ?? null;
            if ($field->printsProgramName() && is_array($element) && ($element['font'] ?? null) !== self::NAME_FONT) {
                $light = in_array($element['weight'] ?? 'regular', ['extralight', 'light', 'regular'], true);
                $elements[$field->value] = ['font' => self::NAME_FONT, 'weight' => $light ? 'regular' : 'bold'] + $element;
            }
        }

        return $elements;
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
