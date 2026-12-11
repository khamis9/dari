<?php

namespace App\Pdf;

use Mpdf\Language\LanguageToFont;

/**
 * Arabic text found in a PDF (names, titles, notes typed in Arabic) is set in IBM Plex Sans Arabic,
 * the app's Arabic font, shaped by mPDF's OpenType engine. Everything else as mPDF decides.
 */
class ArabicFont extends LanguageToFont
{
    /**
     * @param  string  $llcc
     * @param  bool  $adobeCJK
     * @return array{0: bool, 1: string}
     */
    public function getLanguageOptions($llcc, $adobeCJK)
    {
        $tags = explode('-', strtolower(str_replace('_', '-', (string) $llcc)));

        if (in_array($tags[0], ['ar', 'ara'], true) || in_array('arab', $tags, true)) {
            return [false, PdfRenderer::ARABIC_FONT];
        }

        return parent::getLanguageOptions($llcc, $adobeCJK);
    }
}
