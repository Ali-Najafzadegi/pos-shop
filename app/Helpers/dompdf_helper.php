<?php

/**
 * PDF helper
 *
 * dompdf renders left-to-right documents. It cannot join the letters of
 * right-to-left scripts such as Persian, so for those languages mPDF is used
 * when it is installed (composer require mpdf/mpdf).
 */
function create_pdf(string $html, string $filename = ''): string
{
    $html = str_replace(['\n', '\r'], '', $html);

    if (is_rtl() && can_create_rtl_pdf()) {
        return create_rtl_pdf($html, $filename);
    }

    // Security: Disable PHP execution in PDFs to prevent RCE attacks
    // Security: Disable remote file access to prevent SSRF attacks
    // Only local files referenced in HTML are allowed
    $dompdf = new Dompdf\Dompdf([
        'isRemoteEnabled' => false,
        'isPhpEnabled' => false
    ]);
    $dompdf->loadHtml($html);
    $dompdf->render();

    if ($filename != '') {
        $dompdf->stream($filename . '.pdf');
    } else {
        return $dompdf->output();
    }

    return '';
}

/**
 * True when PDFs can be produced for right-to-left languages.
 */
function can_create_rtl_pdf(): bool
{
    return class_exists(\Mpdf\Mpdf::class);
}

/**
 * Renders a right-to-left document with mPDF and the Vazirmatn font.
 */
function create_rtl_pdf(string $html, string $filename = ''): string
{
    $digits = use_persian_digits() ? '-FD' : '';
    $tempDir = WRITEPATH . 'cache/mpdf';

    if (!is_dir($tempDir)) {
        mkdir($tempDir, 0750, true);
    }

    $defaultConfig = (new \Mpdf\Config\ConfigVariables())->getDefaults();
    $defaultFonts = (new \Mpdf\Config\FontVariables())->getDefaults();

    $mpdf = new \Mpdf\Mpdf([
        'mode'                    => 'utf-8',
        'format'                  => 'A4',
        'tempDir'                 => $tempDir,
        'directionality'          => 'rtl',
        'fontDir'                 => array_merge($defaultConfig['fontDir'], [FCPATH . 'fonts/vazirmatn']),
        'fontdata'                => $defaultFonts['fontdata'] + [
            'vazirmatn' => [
                'R'          => "Vazirmatn{$digits}-Regular.ttf",
                'B'          => "Vazirmatn{$digits}-Bold.ttf",
                'useOTL'     => 0xFF,
                'useKashida' => 75,
            ],
        ],
        'default_font'            => 'vazirmatn',
        'autoScriptToLang'        => true,
        'autoLangToFont'          => false,
        // Security: only local files may be loaded (no http/https), like the dompdf setup above
        'whitelistStreamWrappers' => ['file'],
    ]);

    $mpdf->SetTitle(app_brand());
    $mpdf->WriteHTML($html);

    if ($filename != '') {
        $mpdf->Output($filename . '.pdf', \Mpdf\Output\Destination::DOWNLOAD);

        return '';
    }

    return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
}
