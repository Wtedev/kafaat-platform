<?php

namespace App\Support;

class RegistrationEligibilitySupport
{
    public const CERTIFICATE_MIN_AVERAGE = 75.0;

    public static function averageScore(?float $attendancePercentage, ?float $score): ?float
    {
        if ($attendancePercentage === null || $score === null) {
            return null;
        }

        return round(((float) $attendancePercentage + (float) $score) / 2, 2);
    }

    public static function isEligible(?float $attendancePercentage, ?float $score): bool
    {
        $average = self::averageScore($attendancePercentage, $score);

        return $average !== null && $average >= self::CERTIFICATE_MIN_AVERAGE;
    }

    public static function eligibilityLabel(?float $attendancePercentage, ?float $score): string
    {
        if ($attendancePercentage === null || $score === null) {
            return 'بانتظار البيانات';
        }

        return self::isEligible($attendancePercentage, $score) ? 'مؤهل' : 'غير مؤهل حتى الآن';
    }

    /**
     * Beneficiary-facing certificate status and the reason behind it.
     *
     * @return array{status: string, reason: string}
     */
    public static function beneficiaryCertificateCopy(
        ?float $attendancePercentage,
        ?float $score,
        bool $accepted,
        bool $issued,
    ): array {
        if ($issued) {
            return [
                'status' => 'صادرة',
                'tone' => 'success',
                'reason' => 'شهادتك جاهزة، ويمكنك تحميلها الآن.',
            ];
        }

        if (! $accepted) {
            return [
                'status' => 'بعد القبول',
                'tone' => 'neutral',
                'reason' => 'تتضح أهلية الشهادة بعد قبول تسجيلك في البرنامج.',
            ];
        }

        $average = self::averageScore($attendancePercentage, $score);
        $minimum = self::plainAmount(self::CERTIFICATE_MIN_AVERAGE);

        if ($average === null) {
            return [
                'status' => 'قيد الاحتساب',
                'tone' => 'neutral',
                'reason' => 'تُحتسب الأهلية بعد رصد الحضور والتقييم، ويُشترط ألا يقل المتوسط عن '.self::ltr($minimum.'%').'.',
            ];
        }

        $shown = (string) (int) round($average);

        if ($average >= self::CERTIFICATE_MIN_AVERAGE) {
            return [
                'status' => 'مستحقة',
                'tone' => 'success',
                'reason' => 'استوفيت متطلبات الشهادة بمتوسط '.self::ltr($shown.'%').'، وستصدر قريبًا.',
            ];
        }

        return [
            'status' => 'غير مستوفاة',
            'tone' => 'warning',
            'reason' => 'يُشترط لإصدار الشهادة ألا يقل متوسط الحضور والتقييم عن '.self::ltr($minimum.'%').'، ومتوسطك الحالي '.self::ltr($shown.'%').'.',
        ];
    }

    /** Keeps «75%» in reading order inside Arabic sentences. */
    private static function ltr(string $value): string
    {
        return "\u{2066}".$value."\u{2069}";
    }

    public static function plainAmount(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    public static function eligibilityColor(?float $attendancePercentage, ?float $score): string
    {
        $label = self::eligibilityLabel($attendancePercentage, $score);

        return match ($label) {
            'مؤهل' => 'success',
            'غير مؤهل حتى الآن', 'غير مؤهل' => 'danger',
            default => 'warning',
        };
    }
}
