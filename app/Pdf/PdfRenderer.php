<?php

namespace App\Pdf;

use App\Support\Locales;
use Illuminate\Support\Facades\File;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Turns a Blade view into an A4 PDF with mPDF: pure PHP (no browser on the server), with OpenType
 * shaping, so Arabic letters join and right-to-left text runs the right way.
 *
 * Fonts are the app's own (resources/fonts, SIL Open Font License): Plus Jakarta Sans for Latin text,
 * IBM Plex Sans Arabic for Arabic. Any Arabic run is detected and set in the Arabic font (ArabicFont).
 */
class PdfRenderer
{
    public const LATIN_FONT = 'jakarta';

    public const ARABIC_FONT = 'plexarabic';

    /**
     * @param  view-string  $view
     * @param  array<string, mixed>  $data
     */
    public function render(string $view, array $data, string $title): string
    {
        $mpdf = $this->make();
        $mpdf->SetDirectionality(Locales::dir());
        $mpdf->SetTitle($title);
        $mpdf->SetAuthor(__(config('app.name')));
        $mpdf->SetCreator(__(config('app.name')));
        $mpdf->WriteHTML(view($view, $data)->render());

        return $mpdf->Output('', Destination::STRING_RETURN);
    }

    private function make(): Mpdf
    {
        $tempDir = storage_path('framework/cache/mpdf');
        File::ensureDirectoryExists($tempDir);

        $fontDirs = (new ConfigVariables)->getDefaults()['fontDir'];
        $fontData = (new FontVariables)->getDefaults()['fontdata'];

        return new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_left' => 16,
            'margin_right' => 16,
            'margin_top' => 14,
            'margin_bottom' => 22,
            'margin_footer' => 8,
            'tempDir' => $tempDir,
            'fontDir' => [...$fontDirs, resource_path('fonts')],
            'fontdata' => $fontData + [
                self::LATIN_FONT => [
                    'R' => 'PlusJakartaSans-Regular.ttf',
                    'B' => 'PlusJakartaSans-Bold.ttf',
                ],
                'jakartaxb' => ['R' => 'PlusJakartaSans-ExtraBold.ttf'],
                'jakartasb' => ['R' => 'PlusJakartaSans-SemiBold.ttf'],
                // Bold Arabic is the SemiBold cut: it sits with Jakarta's SemiBold and Bold.
                self::ARABIC_FONT => [
                    'R' => 'IBMPlexSansArabic-Regular.ttf',
                    'B' => 'IBMPlexSansArabic-SemiBold.ttf',
                    // Full OpenType layout: joining forms, ligatures, marks; kashida for justified text.
                    'useOTL' => 0xFF,
                    'useKashida' => 75,
                ],
            ],
            'default_font' => self::LATIN_FONT,
            // Mark each run of Arabic letters as Arabic, and give it the Arabic font.
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'languageToFont' => new ArabicFont,
            'useSubstitutions' => false,
            // No remote files: images come from public/ by path.
            'whitelistStreamWrappers' => [],
        ]);
    }
}
