<?php

namespace App\Enums;

enum SuccessStoryStatus: string
{
    case Pending = 'pending';
    case Published = 'published';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'بانتظار الاعتماد',
            self::Published => 'منشورة',
            self::Declined => 'غير معتمدة',
        };
    }

    /** Tone of the staff UI status badge. */
    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Published => 'success',
            self::Declined => 'muted',
        };
    }
}
