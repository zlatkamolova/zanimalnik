<?php

namespace App\Certificate;

use App\Entity\Certificate;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Environment;

/**
 * The certificate as a PDF: A4, turned the way the visitor chose, made by Dompdf from templates/certificate/pdf.html.twig
 * on every request; nothing is kept on disk except Dompdf's own font metrics (in the cache folder).
 *
 * The texts on it come from strangers, so Dompdf may read nothing but the fonts: no remote files,
 * no PHP or JavaScript in the document.
 */
final class CertificatePdf
{
    public function __construct(
        private readonly Environment $twig,
        private readonly QrCodeFactory $qr,
        private readonly CertificateLayout $layout,
        #[Autowire('%app.certificate_font_dir%')] private readonly string $fontDir,
        #[Autowire('%kernel.cache_dir%/dompdf')] private readonly string $cacheDir,
    ) {
    }

    /** @return string the PDF, as raw bytes */
    public function pdf(Certificate $certificate): string
    {
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0775, true);
        }

        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setChroot([$this->fontDir]);
        $options->setAllowedProtocols(['file://' => ['rules' => []], 'data://' => ['rules' => []]]);
        $options->setFontDir($this->cacheDir);
        $options->setFontCache($this->cacheDir);
        $options->setTempDir($this->cacheDir);
        $options->setDefaultFont('Manrope');
        $options->setDefaultPaperSize('a4');
        $options->setDefaultPaperOrientation(CertificateOrientation::Horizontal === $certificate->getOrientation() ? 'landscape' : 'portrait');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($this->twig->render('certificate/pdf.html.twig', [
            'certificate' => $certificate,
            // the fitted lines and their sizes: Dompdf cannot make text smaller until it fits
            'layout' => $this->layout->of($certificate),
            'leading' => CertificateLayout::LEADING,
            'legal_leading' => CertificateLayout::LEGAL_LEADING,
            'field_gap' => CertificateLayout::FIELD_GAP,
            'margin' => CertificateLayout::MARGIN,
            'landscape' => CertificateOrientation::Horizontal === $certificate->getOrientation(),
            'colors' => $certificate->getDesign()->colors(),
            'ornament' => 'data:image/svg+xml;base64,'.base64_encode(CertificateOrnament::svg($certificate->getDesign(), $certificate->getOrientation())),
            'font_dir' => $this->fontDir,
            'qr' => 'data:image/png;base64,'.base64_encode($this->qr->png($certificate)),
            'qr_url' => $this->qr->url($certificate),
        ]), 'UTF-8');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
