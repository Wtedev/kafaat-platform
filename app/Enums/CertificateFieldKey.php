<?php

namespace App\Enums;

enum CertificateFieldKey: string
{
    case ProgramLogo = 'program_logo';
    case CertificateType = 'certificate_type';
    case Intro = 'intro';
    case Greeting = 'greeting';
    case BeneficiaryName = 'beneficiary_name';
    case Body = 'body';
    case Closing = 'closing';
    case ProgramTitle = 'program_title';
    case IssueDate = 'issue_date';
    case StartDate = 'start_date';
    case EndDate = 'end_date';
    case Hours = 'hours';
    case CertificateNumber = 'certificate_number';
    case VerificationQr = 'verification_qr';

    public function label(): string
    {
        return match ($this) {
            self::ProgramLogo => 'شعار البرنامج',
            self::CertificateType => 'نوع الشهادة',
            self::Intro => 'الافتتاحية',
            self::Greeting => 'عبارة التقديم',
            self::Body => 'نص الشهادة',
            self::Closing => 'الخاتمة',
            self::BeneficiaryName => 'اسم المستفيد',
            self::ProgramTitle => 'اسم البرنامج',
            self::IssueDate => 'تاريخ الإصدار',
            self::StartDate => 'تاريخ البداية',
            self::EndDate => 'تاريخ النهاية',
            self::Hours => 'عدد الساعات',
            self::CertificateNumber => 'رقم الشهادة',
            self::VerificationQr => 'رمز التحقق',
        };
    }

    public function isQr(): bool
    {
        return $this === self::VerificationQr;
    }

    /** Wording staff can rewrite. Every other field prints stored data. */
    public function isEditableText(): bool
    {
        return in_array($this, [self::CertificateType, self::Intro, self::Greeting, self::Body, self::Closing], true);
    }

    /** Fields that print the program's name. The official design always sets it in Shamel. */
    public function printsProgramName(): bool
    {
        return in_array($this, [self::ProgramLogo, self::ProgramTitle], true);
    }

    /** Lines the text may wrap onto before it shrinks to fit. */
    public function maxLines(): int
    {
        return match ($this) {
            self::ProgramLogo, self::Body => 3,
            default => 1,
        };
    }

    public function lineHeight(): float
    {
        return $this === self::Body ? 1.5 : 1.2;
    }
}
