<?php

namespace App\Services;

use App\Enums\CertificateFieldKey;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\TrainingProgram;
use App\Services\Certificates\CertificateDefaultDesign;
use App\Services\Certificates\CertificateFieldValues;
use App\Services\Certificates\CertificateQr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class CertificatePdfService
{
    private const PAGE_WIDTH_MM = 297.0;

    private const PAGE_HEIGHT_MM = 210.0;

    /** Tallest program logo that stays inside the coloured shape. Also used by the designer. */
    public const LOGO_HEIGHT_MM = 34.0;

    /**
     * Generate a PDF for the given certificate and persist it to the public disk at
     * certificates/{certificate_number}.pdf (under storage/app/public).
     *
     * A training program uses its saved design, or the official Kafaat design when
     * none was saved. Every other certificate keeps the original IBM Plex template.
     *
     * @return string Path relative to the public disk root (e.g. certificates/CERT-....pdf).
     */
    public function generate(Certificate $certificate): string
    {
        $certificate->loadMissing(['user.profile', 'certificateable']);

        $storagePath = 'certificates/'.$certificate->certificate_number.'.pdf';
        Storage::disk('public')->makeDirectory('certificates');
        $fullPath = Storage::disk('public')->path($storagePath);

        try {
            $binary = $this->render($certificate);
            if (file_put_contents($fullPath, $binary) === false) {
                throw new RuntimeException('Unable to store the certificate PDF.');
            }
        } catch (\Throwable $e) {
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
            Log::error('Certificate PDF generation failed', [
                'certificate_id' => $certificate->getKey(),
                'certificate_number' => $certificate->certificate_number,
                'message' => $e->getMessage(),
            ]);
            throw $e;
        }

        return $storagePath;
    }

    /**
     * Re-generate the PDF for an already-issued certificate (e.g. after a template change).
     */
    public function regenerate(Certificate $certificate): string
    {
        $path = $this->generate($certificate);
        $certificate->update(['file_path' => $path]);

        return $path;
    }

    public function previewResponse(TrainingProgram $program): Response
    {
        try {
            $binary = $this->renderPreview($program);
        } catch (RuntimeException) {
            abort(422, 'ملف خلفية الشهادة مفقود. أعد رفعه أولاً.');
        }

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="certificate-preview.pdf"',
        ]);
    }

    /**
     * Write a sample preview PDF for visual comparison. No certificate row is created.
     */
    public function writeSample(TrainingProgram $program): string
    {
        $relative = 'certificate-samples/'.$program->getKey().'.pdf';
        Storage::disk('local')->put($relative, $this->renderPreview($program));

        return Storage::disk('local')->path($relative);
    }

    public function renderPreview(TrainingProgram $program): string
    {
        $template = CertificateDefaultDesign::resolve($program);
        if (! $template instanceof CertificateTemplate) {
            throw new RuntimeException('The certificate background file is missing.');
        }

        return $this->renderDesign($template, $program, CertificateFieldValues::forPreview($program));
    }

    private function render(Certificate $certificate): string
    {
        $program = $certificate->certificateable;
        if ($program instanceof TrainingProgram) {
            $template = CertificateDefaultDesign::resolve($program);
            if ($template instanceof CertificateTemplate) {
                return $this->renderDesign($template, $program, CertificateFieldValues::forCertificate($certificate));
            }
        }

        return $this->renderLegacy($certificate);
    }

    /**
     * @param  array<string, string>  $values
     */
    private function renderDesign(CertificateTemplate $template, TrainingProgram $program, array $values): string
    {
        $mpdf = $this->newMpdf(true);
        // Image() writes straight into the document buffer until a page is open,
        // which shifts the cross-reference table and makes the PDF unreadable.
        $mpdf->AddPage();
        $source = CertificateDefaultDesign::backgroundFile($template, $program);
        $background = $this->jpegForPdf($source);
        try {
            $mpdf->Image($background, 0, 0, self::PAGE_WIDTH_MM, self::PAGE_HEIGHT_MM, '', '', true, false);
        } finally {
            if ($background !== $source && is_file($background)) {
                unlink($background);
            }
        }

        foreach ($template->elements ?? [] as $key => $element) {
            if (! is_string($key) || ! is_array($element) || ! array_key_exists($key, $values)) {
                continue;
            }

            $field = CertificateFieldKey::tryFrom($key);
            if ($field === null || ($element['hidden'] ?? false) === true) {
                continue;
            }

            if ($field === CertificateFieldKey::ProgramLogo && $this->drawLogo($mpdf, $element, $template->logo_path)) {
                continue;
            }

            if ($field->isQr()) {
                $this->drawQr($mpdf, $element, $values[$key]);

                continue;
            }

            $this->drawText($mpdf, $element, $values[$key], $field);
        }

        return $this->binary($mpdf);
    }

    private function renderLegacy(Certificate $certificate): string
    {
        $mpdf = $this->newMpdf(false);
        $mpdf->WriteHTML(view('certificates.certificate', [
            'certificate' => $certificate,
        ])->render());

        return $this->binary($mpdf);
    }

    private function binary(Mpdf $mpdf): string
    {
        $binary = $mpdf->Output('', Destination::STRING_RETURN);
        if (! str_starts_with($binary, '%PDF')) {
            throw new RuntimeException('mPDF did not produce a PDF.');
        }

        return $binary;
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private function drawText(Mpdf $mpdf, array $element, string $text, CertificateFieldKey $field): void
    {
        if ($text === '') {
            return;
        }

        $width = self::PAGE_WIDTH_MM * $this->bounded($element['width'] ?? 70, 1, 100) / 100;
        $centerX = self::PAGE_WIDTH_MM * $this->bounded($element['x'] ?? 50, 0, 100) / 100;
        $centerY = self::PAGE_HEIGHT_MM * $this->bounded($element['y'] ?? 50, 0, 100) / 100;
        $size = $this->bounded($element['size'] ?? 16, 8, 96);
        [$font, $weight] = $this->fontFace($element);
        $align = in_array($element['align'] ?? 'center', ['right', 'center', 'left'], true)
            ? $element['align']
            : 'center';
        $color = is_string($element['color'] ?? null) && preg_match('/^#[0-9A-Fa-f]{6}$/', $element['color']) === 1
            ? $element['color']
            : '#1a1a1a';
        $safe = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $lineHeight = $field->lineHeight();
        $html = fn (float $points): string => '<div style="width: '.$width.'mm; font-family: '.$font.'; font-weight: '.$weight.'; font-size: '.$points.'pt; color: '.$color.'; text-align: '.$align.'; direction: rtl; line-height: '.$lineHeight.';">'.$safe.'</div>';

        // Same model as the designer canvas: the text block is centered on (x, y). Text keeps
        // its size up to the field's line limit, then shrinks until it fits. The slack covers
        // font metrics slightly taller than the line height: without it mPDF scales the whole
        // block down and moves centered text off its axis.
        $slack = 1.5;
        $limit = ($size * 25.4 / 72) * $lineHeight * $field->maxLines() + $slack;
        $boxHeight = $mpdf->_getHtmlHeight($html($size));
        while ($boxHeight > $limit && $size > 8) {
            $size = max(8, $size - 0.5);
            $boxHeight = $mpdf->_getHtmlHeight($html($size));
        }

        $mpdf->WriteFixedPosHTML(
            $html($size),
            $centerX - ($width / 2),
            $centerY - ($boxHeight / 2),
            $width,
            $boxHeight + $slack,
            // Only text that is still too long at the smallest size is scaled by mPDF.
            'auto',
        );
    }

    /**
     * Fits the uploaded program logo inside its box without stretching it. Returns false
     * when there is no logo file, so the program title prints in its place.
     *
     * @param  array<string, mixed>  $element
     */
    private function drawLogo(Mpdf $mpdf, array $element, ?string $path): bool
    {
        if (blank($path) || ! Storage::disk('public')->exists($path)) {
            return false;
        }

        $file = Storage::disk('public')->path($path);
        $pixels = @getimagesize($file);
        if ($pixels === false || $pixels[0] < 1 || $pixels[1] < 1) {
            return false;
        }

        $boxWidth = self::PAGE_WIDTH_MM * $this->bounded($element['width'] ?? 16, 1, 100) / 100;
        $scale = min($boxWidth / $pixels[0], self::LOGO_HEIGHT_MM / $pixels[1]);
        $width = $pixels[0] * $scale;
        $height = $pixels[1] * $scale;
        $centerX = self::PAGE_WIDTH_MM * $this->bounded($element['x'] ?? 50, 0, 100) / 100;
        $centerY = self::PAGE_HEIGHT_MM * $this->bounded($element['y'] ?? 50, 0, 100) / 100;
        $mpdf->Image($file, $centerX - ($width / 2), $centerY - ($height / 2), $width, $height, '', '', true, false);

        return true;
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private function drawQr(Mpdf $mpdf, array $element, string $url): void
    {
        if ($url === '') {
            return;
        }

        $size = $this->bounded($element['size'] ?? 28, 8, 96);
        $centerX = self::PAGE_WIDTH_MM * $this->bounded($element['x'] ?? 50, 0, 100) / 100;
        $centerY = self::PAGE_HEIGHT_MM * $this->bounded($element['y'] ?? 50, 0, 100) / 100;
        $tempDir = storage_path('app/mpdf');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }
        $temporary = $tempDir.'/qr-'.bin2hex(random_bytes(8)).'.png';
        file_put_contents($temporary, CertificateQr::png($url));

        try {
            $mpdf->Image($temporary, $centerX - ($size / 2), $centerY - ($size / 2), $size, $size, 'png', '', true, false);
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    /**
     * Chrome's PDF viewer paints a black page for a full-bleed PNG stored with
     * a PNG predictor. A JPEG uses DCTDecode, which that viewer can paint.
     */
    private function jpegForPdf(string $path): string
    {
        $mime = mime_content_type($path);
        if ($mime === 'image/jpeg') {
            return $path;
        }

        $image = @imagecreatefromstring((string) file_get_contents($path));
        if ($image === false) {
            return $path;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $flat = imagecreatetruecolor($width, $height);
        if ($flat === false) {
            imagedestroy($image);

            return $path;
        }

        $white = imagecolorallocate($flat, 255, 255, 255);
        imagefilledrectangle($flat, 0, 0, $width, $height, $white);
        imagecopy($flat, $image, 0, 0, 0, 0, $width, $height);
        imagedestroy($image);

        $temporary = storage_path('app/mpdf/bg-'.bin2hex(random_bytes(8)).'.jpg');
        if (! is_dir(dirname($temporary))) {
            mkdir(dirname($temporary), 0755, true);
        }
        imagejpeg($flat, $temporary, 90);
        imagedestroy($flat);

        return $temporary;
    }

    private function bounded(mixed $value, float $min, float $max): float
    {
        $number = is_numeric($value) ? (float) $value : $min;

        return min($max, max($min, $number));
    }

    /**
     * @param  array<string, mixed>  $element
     * @return array{0: string, 1: string}
     */
    private function fontFace(array $element): array
    {
        $fontKey = is_string($element['font'] ?? null) ? $element['font'] : 'shamel';
        $weightKey = is_string($element['weight'] ?? null) ? $element['weight'] : 'regular';

        if ($fontKey === 'diodrum') {
            $family = match ($weightKey) {
                'extralight' => 'diodrumarabicextralight',
                'light' => 'diodrumarabiclight',
                'medium' => 'diodrumarabicmedium',
                'semibold' => 'diodrumarabicsemibold',
                'bold' => 'diodrumarabicbold',
                'heavy' => 'diodrumarabicheavy',
                default => 'diodrumarabic',
            };

            // Each Diodrum cut is registered as its own regular face.
            return [$family, 'normal'];
        }

        $family = match ($fontKey) {
            'ibmplex' => 'ibmplexsansarabic',
            default => 'shamel',
        };

        return [$family, $weightKey === 'bold' ? 'bold' : 'normal'];
    }

    private function newMpdf(bool $fullBleed): Mpdf
    {
        $fontDir = resource_path('fonts/certificates');

        $defaultConfig = (new ConfigVariables)->getDefaults();
        $fontDirs = array_merge([$fontDir], $defaultConfig['fontDir']);

        $defaultFontConfig = (new FontVariables)->getDefaults();
        $fontdata = $defaultFontConfig['fontdata'];
        $fontdata['ibmplexsansarabic'] = [
            'R' => 'IBMPlexSansArabic-Regular.ttf',
            'B' => 'IBMPlexSansArabic-Bold.ttf',
            'useOTL' => 0xFF,
            'useKashida' => 75,
        ];
        $fontdata['shamel'] = [
            'R' => 'FFShamelFamily-SansOneBook.ttf',
            'B' => 'FFShamelFamily-SansOneBold.ttf',
            'useOTL' => 0xFF,
            'useKashida' => 75,
        ];
        foreach ([
            'diodrumarabic' => 'DiodrumArabic-Regular.ttf',
            'diodrumarabicextralight' => 'DiodrumArabic-Extralight.ttf',
            'diodrumarabiclight' => 'DiodrumArabic-Light.ttf',
            'diodrumarabicmedium' => 'DiodrumArabic-Medium.ttf',
            'diodrumarabicsemibold' => 'DiodrumArabic-Semibold.ttf',
            'diodrumarabicbold' => 'DiodrumArabic-Bold.ttf',
            'diodrumarabicheavy' => 'DiodrumArabic-Heavy.ttf',
        ] as $family => $file) {
            $fontdata[$family] = [
                'R' => $file,
                'useOTL' => 0xFF,
                'useKashida' => 75,
            ];
        }
        // Keep Bold as B on the regular family for older designs that only set weight=bold.
        $fontdata['diodrumarabic']['B'] = 'DiodrumArabic-Bold.ttf';

        $tempDir = storage_path('app/mpdf');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $margin = $fullBleed ? 0 : 10;

        return new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'orientation' => 'L',
            'margin_left' => $margin,
            'margin_right' => $margin,
            'margin_top' => $margin,
            'margin_bottom' => $margin,
            'fontDir' => $fontDirs,
            'fontdata' => $fontdata,
            'default_font' => 'ibmplexsansarabic',
            'directionality' => 'rtl',
            'autoScriptToLang' => true,
            'autoLangToFont' => false,
            // Shamel has no Latin letters, so a number like CERT-20261027-AB12CD34
            // borrows the missing glyphs from IBM Plex instead of printing boxes.
            'useSubstitutions' => true,
            'backupSubsFont' => ['ibmplexsansarabic'],
            'tempDir' => $tempDir,
        ]);
    }
}
