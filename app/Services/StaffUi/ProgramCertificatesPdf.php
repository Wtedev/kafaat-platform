<?php

namespace App\Services\StaffUi;

use App\Models\TrainingProgram;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * The certificates tab as a landscape Arabic PDF table.
 */
final class ProgramCertificatesPdf
{
    /**
     * @param  array{headings: list<string>, rows: list<list<string>>}  $table
     */
    public function render(TrainingProgram $program, array $table): string
    {
        $html = view('exports.program-certificates-pdf', [
            'program' => $program,
            'headings' => $table['headings'],
            'rows' => $table['rows'],
            'generatedAt' => now()->timezone((string) config('app.timezone')),
        ])->render();

        $tempDir = storage_path('app/mpdf');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4-L',
            'margin_left' => 10,
            'margin_right' => 10,
            'margin_top' => 12,
            'margin_bottom' => 12,
            'tempDir' => $tempDir,
            'directionality' => 'rtl',
            'autoScriptToLang' => true,
            'autoLangToFont' => false,
            'fontDir' => array_merge([resource_path('fonts/certificates')], (new ConfigVariables)->getDefaults()['fontDir']),
            'fontdata' => (new FontVariables)->getDefaults()['fontdata'] + [
                'ibmplexsansarabic' => ['R' => 'IBMPlexSansArabic-Regular.ttf', 'B' => 'IBMPlexSansArabic-Bold.ttf', 'useOTL' => 0xFF, 'useKashida' => 75],
            ],
            'default_font' => 'ibmplexsansarabic',
        ]);
        $mpdf->SetTitle('الشهادات — '.$program->title);
        $mpdf->SetHTMLFooter(
            '<table width="100%" style="border-top:0.5pt solid #d5dde8;font-family:ibmplexsansarabic;font-size:8pt;color:#6b7280;"><tr>'
            .'<td style="border:0;background:none;text-align:right;padding-top:4pt;">صادر من منصة كفاءات · kafaat.org.sa</td>'
            .'<td style="border:0;background:none;text-align:left;padding-top:4pt;" dir="ltr">{PAGENO} / {nbpg}</td>'
            .'</tr></table>'
        );
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', Destination::STRING_RETURN);
    }
}
