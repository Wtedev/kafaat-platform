<?php

namespace Tests\Unit\Support;

use App\Support\EmailRichText;
use App\Support\ProgramApprovalMail;
use PHPUnit\Framework\TestCase;

class EmailRichTextTest extends TestCase
{
    public function test_plain_text_keeps_line_breaks_and_paragraphs(): void
    {
        $html = EmailRichText::sanitize("تم قبولك في البرنامج التدريبي\nبوصلتك المهنية\n\nبانتظارك أربعة أيام!");

        $this->assertSame('<p>تم قبولك في البرنامج التدريبي<br />بوصلتك المهنية</p><p>بانتظارك أربعة أيام!</p>', $html);
    }

    public function test_empty_or_blank_html_is_null(): void
    {
        $this->assertNull(EmailRichText::sanitize(''));
        $this->assertNull(EmailRichText::sanitize('   '));
        $this->assertNull(EmailRichText::sanitize('<p><br></p>'));
    }

    public function test_keeps_formatting_and_strips_dangerous_markup(): void
    {
        $html = EmailRichText::sanitize(
            '<h2>عنوان</h2><p style="text-align:right;color:#ff0000;position:absolute">نص <strong>عريض</strong> <em>مائل</em> <u>مسطر</u></p>'
            .'<ul><li>أ</li></ul><a href="https://kafaat.org.sa" onclick="x()">رابط</a><a href="javascript:alert(1)">سيء</a><script>alert(1)</script><img src=x>'
        );

        $this->assertStringContainsString('<h2>عنوان</h2>', $html);
        $this->assertStringContainsString('<strong>عريض</strong>', $html);
        $this->assertStringContainsString('<em>مائل</em>', $html);
        $this->assertStringContainsString('<u>مسطر</u>', $html);
        $this->assertStringContainsString('text-align:right', $html);
        $this->assertStringContainsString('color:#ff0000', $html);
        $this->assertStringContainsString('<ul><li>أ</li></ul>', $html);
        $this->assertStringContainsString('href="https://kafaat.org.sa"', $html);
        $this->assertStringNotContainsString('position', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('javascript', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<img', $html);
    }

    public function test_group_button_marker_survives(): void
    {
        $marker = ProgramApprovalMail::GROUP_BUTTON_MARKER;
        $html = EmailRichText::sanitize('<p>قبل</p>'.$marker.'<p>بعد</p>');

        $this->assertStringContainsString($marker, $html);
        $this->assertStringContainsString($marker, EmailRichText::toEmailHtml($html));
    }

    public function test_email_html_inlines_styles_and_keeps_arabic(): void
    {
        $html = EmailRichText::toEmailHtml('<p style="text-align:right">مرحباً <span style="font-size:x-large">كبير</span></p><ul><li>بند</li></ul>');

        $this->assertStringContainsString('<p style="margin:0 0 16px;text-align:right', $html);
        $this->assertStringContainsString('font-size:23px', $html);
        $this->assertStringContainsString('<ul style="margin:0 0 16px;', $html);
        $this->assertStringContainsString('مرحباً', $html);
    }

    public function test_plain_text_summary(): void
    {
        $this->assertSame('سطر أول سطر ثاني بند', EmailRichText::toPlainText('<p>سطر أول<br>سطر ثاني</p><ul><li>بند</li></ul>'));
    }
}
