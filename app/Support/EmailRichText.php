<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use HTMLPurifier;
use HTMLPurifier_Config;

/**
 * Rich text written by staff in the staff UI editor and sent inside emails
 * (e.g. a program's acceptance message).
 *
 * - sanitize(): what gets stored. Plain text (legacy) becomes paragraphs with
 *   line breaks; HTML is reduced to an email-safe allowlist.
 * - toEmailHtml(): what gets sent. Sanitizes again and inlines the styles
 *   email clients need (they ignore <style> blocks).
 */
final class EmailRichText
{
    private const MARKER_TOKEN = 'KAFAATGROUPBUTTONTOKEN';

    private const FONT_SIZES = [
        'x-small' => '12px', 'small' => '14px', 'medium' => '16px',
        'large' => '19px', 'x-large' => '23px', 'xx-large' => '28px', 'xxx-large' => '32px',
    ];

    private static ?HTMLPurifier $purifier = null;

    public static function sanitize(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $html = self::looksLikeHtml($value) ? $value : self::plainTextToHtml($value);

        $marker = ProgramApprovalMail::GROUP_BUTTON_MARKER;
        $html = str_replace($marker, self::MARKER_TOKEN, $html);
        $clean = self::purifier()->purify($html);
        $clean = str_replace(self::MARKER_TOKEN, $marker, $clean);

        $plain = trim(str_replace("\u{00A0}", ' ', html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if ($plain === '' && ! str_contains($clean, $marker) && ! str_contains($clean, '<hr')) {
            return null;
        }

        return trim($clean);
    }

    public static function toEmailHtml(?string $value): string
    {
        $clean = self::sanitize($value);
        if ($clean === null) {
            return '';
        }

        $marker = ProgramApprovalMail::GROUP_BUTTON_MARKER;
        $html = str_replace($marker, '<span data-marker="1"></span>', $clean);

        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="kafaat-root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($doc);
        $defaults = [
            'p' => 'margin:0 0 16px;',
            'div' => 'margin:0 0 16px;',
            'h2' => 'margin:0 0 12px;font-size:22px;line-height:1.5;font-weight:bold;color:#335483;',
            'h3' => 'margin:0 0 10px;font-size:18px;line-height:1.5;font-weight:bold;color:#335483;',
            'ul' => 'margin:0 0 16px;padding:0 24px 0 0;list-style-position:inside;',
            'ol' => 'margin:0 0 16px;padding:0 24px 0 0;list-style-position:inside;',
            'li' => 'margin:0 0 6px;',
            'a' => 'color:#179298;text-decoration:underline;',
            'blockquote' => 'margin:0 0 16px;padding:12px 16px;background-color:#f4f4f5;border-right:4px solid #179298;border-radius:4px;',
            'hr' => 'border:0;border-top:1px solid #e4e4e7;margin:20px 0;height:0;',
        ];

        foreach ($defaults as $tag => $style) {
            foreach ($xpath->query('//'.$tag) as $node) {
                if ($node instanceof DOMElement) {
                    // Defaults first so the writer's own styles (alignment, color) win.
                    $node->setAttribute('style', $style.self::emailFontSizes($node->getAttribute('style')));
                }
            }
        }

        foreach ($xpath->query('//span[@style]') as $node) {
            if ($node instanceof DOMElement) {
                $node->setAttribute('style', self::emailFontSizes($node->getAttribute('style')));
            }
        }

        $root = $doc->getElementById('kafaat-root') ?? $xpath->query('//div[@id="kafaat-root"]')->item(0);
        $out = '';
        if ($root) {
            foreach ($root->childNodes as $child) {
                $out .= $doc->saveHTML($child);
            }
        }

        $out = str_replace('<span data-marker="1"></span>', $marker, $out);

        // A paragraph holding only the group button marker → the button table
        // replaces the whole paragraph (a <table> inside <p> is invalid HTML).
        $filler = '(?:\s|&nbsp;|\x{00A0}|<br\s*\/?>)*';

        return preg_replace('/<p\b[^>]*>'.$filler.preg_quote($marker, '/').$filler.'<\/p>/u', $marker, $out) ?? $out;
    }

    /** Readable single-line text (inbox notifications, summaries). */
    public static function toPlainText(?string $value): string
    {
        $value = (string) $value;
        $value = str_replace(ProgramApprovalMail::GROUP_BUTTON_MARKER, ' ', $value);
        $value = preg_replace('/<(br|hr)\b[^>]*>|<\/(p|div|li|h[1-6]|blockquote)>/i', ' ', $value) ?? $value;
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $value)) ?? '');
    }

    public static function looksLikeHtml(string $value): bool
    {
        return (bool) preg_match('/<\s*\/?\s*(p|br|div|strong|b|em|i|u|s|span|h[1-6]|ul|ol|li|a|hr|blockquote)\b[^>]*>/i', $value);
    }

    private static function plainTextToHtml(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $paragraphs = preg_split('/\n\s*\n/u', $text) ?: [$text];

        $html = '';
        foreach ($paragraphs as $paragraph) {
            $paragraph = trim($paragraph, "\n");
            if (trim($paragraph) === '') {
                continue;
            }
            $html .= '<p>'.str_replace("\n", '<br>', e($paragraph)).'</p>';
        }

        return $html;
    }

    private static function emailFontSizes(string $style): string
    {
        return preg_replace_callback(
            '/font-size\s*:\s*(x-small|small|medium|large|x-large|xx-large|xxx-large)\b/i',
            fn (array $m) => 'font-size:'.self::FONT_SIZES[strtolower($m[1])],
            $style,
        ) ?? $style;
    }

    private static function purifier(): HTMLPurifier
    {
        if (self::$purifier instanceof HTMLPurifier) {
            return self::$purifier;
        }

        $config = HTMLPurifier_Config::createDefault();
        $config->set('Cache.DefinitionImpl', null);
        $config->set('Core.Encoding', 'UTF-8');
        $config->set('HTML.Doctype', 'XHTML 1.0 Transitional');
        $config->set('HTML.Allowed', implode(',', [
            'p[style]', 'div[style]', 'br', 'hr',
            'strong[style]', 'b[style]', 'em[style]', 'i[style]', 'u[style]', 's[style]', 'strike', 'del', 'sub', 'sup',
            'span[style]', 'h2[style]', 'h3[style]',
            'ul[style]', 'ol[style]', 'li[style]',
            'blockquote[style]', 'a[href|title|target|rel]',
        ]));
        $config->set('CSS.AllowedProperties', [
            'color', 'background-color', 'text-align', 'font-weight', 'font-style',
            'text-decoration', 'font-size', 'line-height',
        ]);
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);
        $config->set('HTML.TargetBlank', true);
        $config->set('HTML.TargetNoopener', true);
        $config->set('AutoFormat.RemoveEmpty', false);

        return self::$purifier = new HTMLPurifier($config);
    }
}
