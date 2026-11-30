<?php

namespace App\Services\StaffUi;

use App\Models\TrainingProgram;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * The certificates tab as a portrait Arabic PDF table.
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
            'format' => 'A4',
            'margin_left' => 10,
            'margin_right' => 10,
            'margin_top' => 12,
            'margin_bottom' => 16,
            'margin_footer' => 7,
            'tempDir' => $tempDir,
            'directionality' => 'rtl',
            'autoScriptToLang' => true,
            'autoLangToFont' => false,
            'fontDir' => array_merge([resource_path('fonts/certificates')], (new ConfigVariables)->getDefaults()['fontDir']),
            'fontdata' => (new FontVariables)->getDefaults()['fontdata'] + [
                'shamel' => ['R' => 'FFShamelFamily-SansOneBook.ttf', 'B' => 'FFShamelFamily-SansOneBold.ttf', 'useOTL' => 0xFF, 'useKashida' => 75],
                // FF Shamel has no full Latin set (names typed in English, certificate numbers): fill gaps from IBM Plex.
                'ibmplexsansarabic' => ['R' => 'IBMPlexSansArabic-Regular.ttf', 'B' => 'IBMPlexSansArabic-Bold.ttf', 'useOTL' => 0xFF, 'useKashida' => 75],
            ],
            'default_font' => 'shamel',
            'useSubstitutions' => true,
            'backupSubsFont' => ['ibmplexsansarabic'],
        ]);
        $mpdf->SetTitle('الشهادات — '.$program->title);
        $mpdf->SetHTMLFooter(
            '<table width="100%" style="border-collapse:collapse;font-family:shamel;font-size:7.5pt;color:#6d6e71;border-top:0.3pt solid #c9d3df;">'
            .'<tr>'
            .'<td style="border:0;padding-top:2mm;text-align:right;">'
            .'<span style="color:#335483;font-weight:bold;">منصة كفاءات</span>'
            .' &nbsp;|&nbsp; تقرير صادر إلكترونياً من منصة جمعية كفاءات الأهلية'
            .'</td>'
            .'<td style="border:0;padding-top:2mm;text-align:left;">صفحة {PAGENO} من {nbpg}</td>'
            .'</tr></table>'
        );
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', Destination::STRING_RETURN);
    }
}
