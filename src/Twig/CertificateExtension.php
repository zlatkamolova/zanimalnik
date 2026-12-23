<?php

namespace App\Twig;

use App\Certificate\CertificateLayout;
use App\Certificate\QrCodeFactory;
use App\Entity\Certificate;
use Symfony\Component\String\TruncateMode;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

use function Symfony\Component\String\u;

/** What templates/certificate/_sheet.html.twig needs to show a certificate the way the PDF and the picture do. */
final class CertificateExtension
{
    public function __construct(
        private readonly CertificateLayout $layout,
        private readonly QrCodeFactory $qr,
    ) {
    }

    /** Leave room for the certificate number without changing the text on the sheet. */
    #[AsTwigFilter('certificate_headline')]
    public function headline(string $action): string
    {
        $text = u($action)->collapseWhitespace()->trim()->replaceMatches('/(?<!\.)\.$/u', '');

        return $text->truncate(42, '…', TruncateMode::WordBefore)->toString();
    }

    /**
     * The places on the sheet of a certificate, with the fitted lines and sizes of its texts.
     *
     * @return array<string, mixed>
     */
    #[AsTwigFunction('certificate_layout')]
    public function layout(Certificate $certificate): array
    {
        return $this->layout->of($certificate);
    }

    /**
     * The sizes and boxes the preview in the form fits its texts into.
     *
     * @return array<string, mixed>
     */
    #[AsTwigFunction('certificate_layout_rules')]
    public function rules(): array
    {
        return CertificateLayout::rules();
    }

    /** The QR code of a certificate, or (without one) of the form itself for the preview, as the address of a picture. */
    #[AsTwigFunction('certificate_qr')]
    public function qr(?Certificate $certificate = null): string
    {
        return 'data:image/png;base64,'.base64_encode($certificate ? $this->qr->png($certificate, 4) : $this->qr->sample(4));
    }
}
