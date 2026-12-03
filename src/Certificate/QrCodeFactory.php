<?php

namespace App\Certificate;

use App\Entity\Certificate;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** The QR code printed on a certificate: the full public address /u/{number}. */
final class QrCodeFactory
{
    public function __construct(private readonly UrlGeneratorInterface $urls)
    {
    }

    public function url(Certificate $certificate): string
    {
        return $this->urls->generate('app_certificate_public', ['number' => $certificate->getId()], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /** A black-on-white PNG, as raw bytes. */
    public function png(Certificate $certificate, int $scale = 10): string
    {
        return $this->render($this->url($certificate), $scale);
    }

    /** A code for the preview in the form, before there is a certificate: it leads to the form itself. */
    public function sample(int $scale = 10): string
    {
        return $this->render($this->urls->generate('app_certificates', [], UrlGeneratorInterface::ABSOLUTE_URL), $scale);
    }

    private function render(string $url, int $scale): string
    {
        $options = new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'scale' => $scale,
            'quietzoneSize' => 2,
            // square modules drawn at their final size: sharp in print and quick to make
            'gdImageUseUpscale' => false,
        ]);

        return (new QRCode($options))->render($url);
    }
}
