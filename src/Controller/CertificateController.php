<?php

namespace App\Controller;

use App\Certificate\CertificateDesign;
use App\Certificate\CertificateOrientation;
use App\Certificate\CertificateOrnament;
use App\Certificate\CertificateImage;
use App\Certificate\CertificateIssuer;
use App\Certificate\CertificateLegal;
use App\Certificate\CertificatePdf;
use App\Certificate\InvalidCertificate;
use App\Entity\Certificate;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use App\Form\CertificateType;
use App\Repository\CertificateRepository;
use App\Wall\FormStamp;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * "Бюро за удостоверения": anybody, without an account, gets a joke certificate as a PDF and a picture.
 *
 * The texts are taken on trust and the certificate is public at once: the page /u/{number} and the register.
 * The owner also gets a private page (number + secret key) that keeps working whatever happens.
 * The administrator can hide a certificate; a hidden one and a number that does not exist give one and
 * the same page of the Bureau at /u/{number}, so nothing can be learned from it.
 */
final class CertificateController extends AbstractController
{
    public const PER_PAGE = 20;

    private const NUMBER = ['number' => '\d+'];
    private const PRIVATE = ['number' => '\d+', 'secret' => '[^/]+'];

    public function __construct(
        private readonly CertificateRepository $certificates,
        private readonly TranslatorInterface $translator,
        #[Target('certificate_file.limiter')] private readonly RateLimiterFactoryInterface $fileLimiter,
    ) {
    }

    #[Route(['bg' => '/udostoverenia', 'en' => '/en/certificates'], name: 'app_certificates', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        CertificateIssuer $issuer,
        FormStamp $stamp,
        ClockInterface $clock,
        #[Target('certificate_create.limiter')] RateLimiterFactoryInterface $limiter,
    ): Response {
        $now = $clock->now()->getTimestamp();
        $form = $this->createForm(CertificateType::class, [
            'ts' => $stamp->create($now),
            'legal' => CertificateLegal::DEFAULT->value,
            'design' => CertificateDesign::DEFAULT->value,
            'orientation' => CertificateOrientation::DEFAULT->value,
        ]);
        $form->handleRequest($request);
        $response = new Response();

        if ($form->isSubmitted() && $form->isValid()) {
            if ('' !== trim((string) $form->get('website')->getData())) {
                // a bot filled in the hidden field: it gets what looks like a success
                return $this->redirectToRoute('app_certificates', [], Response::HTTP_SEE_OTHER);
            }

            $age = $stamp->age((string) $form->get('ts')->getData(), $now);
            if (null === $age) {
                $form->addError(new FormError($this->text('error.invalid_request')));
            } elseif ($age < FormStamp::MIN_SECONDS) {
                // sent back within seconds: not filled in by a person
                $this->tooMany($form, $response, 'error.too_fast', FormStamp::MIN_SECONDS - $age);
            } else {
                try {
                    $texts = $issuer->clean(['name' => $form->get('name')->getData(), 'action' => $form->get('action')->getData()]);
                    // only a certificate that is really issued counts against the limit
                    $limit = $limiter->create((string) $request->getClientIp())->consume();
                    if ($limit->isAccepted()) {
                        $certificate = $issuer->issue($texts['name'], $texts['action'], $form->get('design')->getData(), $form->get('legal')->getData(), $form->get('orientation')->getData(), $this->owner());

                        return $this->redirectToRoute('app_certificate_private', ['number' => $certificate->getId(), 'secret' => $certificate->getSecret()], Response::HTTP_SEE_OTHER);
                    }
                    $this->tooMany($form, $response, 'error.too_many', $limit->getRetryAfter()->getTimestamp() - $now);
                } catch (InvalidCertificate $e) {
                    foreach ($e->fields as $field => [$key, $parameters]) {
                        $form->get($field)->addError(new FormError($this->text($key, $parameters)));
                    }
                }
            }
        }

        return $this->render('certificate/new.html.twig', ['form' => $form], $response);
    }

    #[Route(['bg' => '/udostoverenia/registar', 'en' => '/en/certificates/register'], name: 'app_certificate_register', methods: ['GET'])]
    public function register(Request $request): Response
    {
        $total = $this->certificates->countPublic();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $request->query->getInt('stranitsa', 1)), $pages);

        return $this->render('certificate/register.html.twig', [
            'certificates' => $this->certificates->findPublicPage($page, self::PER_PAGE),
            'page' => $page,
            'pages' => $pages,
        ]);
    }

    /** The owner's page: opens only with the secret key; a wrong one gets the same page of the Bureau as everybody else. */
    #[Route(['bg' => '/udostoverenie/{number}/{secret}', 'en' => '/en/certificate/{number}/{secret}'], name: 'app_certificate_private', requirements: self::PRIVATE, methods: ['GET'])]
    public function private(string $number, string $secret, EntityManagerInterface $em): Response
    {
        $certificate = $this->owned($number, $secret);
        if (!$certificate) {
            return $this->bureau();
        }

        // whoever opens it has the key: a certificate issued before logging in becomes theirs, unless it is somebody's already
        if ($this->owner() && null === $certificate->getUser()) {
            $certificate->setUser($this->owner());
            $em->flush();
        }

        return $this->secretResponse($this->render('certificate/private.html.twig', ['certificate' => $certificate]));
    }

    #[Route(['bg' => '/udostoverenie/{number}/{secret}/udostoverenie.pdf', 'en' => '/en/certificate/{number}/{secret}/certificate.pdf'], name: 'app_certificate_private_pdf', requirements: self::PRIVATE, methods: ['GET'])]
    public function privatePdf(string $number, string $secret, Request $request, CertificatePdf $pdf): Response
    {
        $certificate = $this->owned($number, $secret) ?? throw $this->createNotFoundException();

        return $this->secretResponse($this->document($request, $certificate, $pdf->pdf(...), 'pdf', 'application/pdf'));
    }

    #[Route(['bg' => '/udostoverenie/{number}/{secret}/kartinka.png', 'en' => '/en/certificate/{number}/{secret}/image.png'], name: 'app_certificate_private_image', requirements: self::PRIVATE, methods: ['GET'])]
    public function privateImage(string $number, string $secret, Request $request, CertificateImage $image): Response
    {
        $certificate = $this->owned($number, $secret) ?? throw $this->createNotFoundException();

        return $this->secretResponse($this->document($request, $certificate, $image->png(...), 'png', 'image/png'));
    }

    /** The permanent public address, also inside the QR code. */
    #[Route(['bg' => '/u/{number}', 'en' => '/en/u/{number}'], name: 'app_certificate_public', requirements: self::NUMBER, methods: ['GET'])]
    public function public(string $number): Response
    {
        $certificate = $this->certificates->findPublicByNumber($number);

        return $certificate ? $this->render('certificate/show.html.twig', ['certificate' => $certificate]) : $this->bureau();
    }

    #[Route(['bg' => '/u/{number}/udostoverenie.pdf', 'en' => '/en/u/{number}/certificate.pdf'], name: 'app_certificate_public_pdf', requirements: self::NUMBER, methods: ['GET'])]
    public function publicPdf(string $number, Request $request, CertificatePdf $pdf): Response
    {
        $certificate = $this->certificates->findPublicByNumber($number) ?? throw $this->createNotFoundException();

        return $this->document($request, $certificate, $pdf->pdf(...), 'pdf', 'application/pdf')->setPublic()->setMaxAge(3600);
    }

    /**
     * The frame and the ornaments of a design on a sheet turned one way: a picture drawn by our own code, the
     * same for every certificate, so browsers may keep it. The page and the preview in the form lay it under the texts.
     */
    #[Route(['bg' => '/udostoverenia/ramka/{design}/{orientation}.svg', 'en' => '/en/certificates/frame/{design}/{orientation}.svg'], name: 'app_certificate_ornament', methods: ['GET'])]
    public function ornament(string $design, string $orientation): Response
    {
        $design = CertificateDesign::tryFrom($design) ?? throw $this->createNotFoundException();
        $orientation = CertificateOrientation::tryFrom($orientation) ?? throw $this->createNotFoundException();

        return (new Response(CertificateOrnament::svg($design, $orientation), 200, ['Content-Type' => 'image/svg+xml']))->setPublic()->setMaxAge(86400);
    }

    /** The card shown when the public page is shared (og:image): the sheet on 1200×630. */
    #[Route(['bg' => '/u/{number}/spodelyane.png', 'en' => '/en/u/{number}/share.png'], name: 'app_certificate_public_share', requirements: self::NUMBER, methods: ['GET'])]
    public function publicShare(string $number, Request $request, CertificateImage $image): Response
    {
        $certificate = $this->certificates->findPublicByNumber($number) ?? throw $this->createNotFoundException();

        return $this->document($request, $certificate, $image->share(...), 'png', 'image/png')->setPublic()->setMaxAge(3600);
    }

    /** The A4 sheet as a picture. */
    #[Route(['bg' => '/u/{number}/kartinka.png', 'en' => '/en/u/{number}/image.png'], name: 'app_certificate_public_image', requirements: self::NUMBER, methods: ['GET'])]
    public function publicImage(string $number, Request $request, CertificateImage $image): Response
    {
        $certificate = $this->certificates->findPublicByNumber($number) ?? throw $this->createNotFoundException();

        return $this->document($request, $certificate, $image->png(...), 'png', 'image/png')->setPublic()->setMaxAge(3600);
    }

    private function owner(): ?User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : null;
    }

    private function owned(string $number, string $secret): ?Certificate
    {
        $certificate = $this->certificates->findByNumber($number);

        return $certificate && hash_equals($certificate->getSecret(), $secret) ? $certificate : null;
    }

    /**
     * Shown instead of every hidden certificate, every number that does not exist and every wrong secret key:
     * always the same page with the same status, so it does not tell which of the two it is.
     */
    private function bureau(): Response
    {
        return $this->render('certificate/bureau.html.twig', ['language_route' => 'app_certificates']);
    }

    /**
     * A PDF or a picture, made on the spot.
     *
     * @param callable(Certificate): string $make
     */
    private function document(Request $request, Certificate $certificate, callable $make, string $extension, string $type): Response
    {
        $limit = $this->fileLimiter->create((string) $request->getClientIp())->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException(max(1, $limit->getRetryAfter()->getTimestamp() - time()), $this->text('error.too_many_files'));
        }

        $name = $this->text('download.file_name', ['%number%' => $certificate->getNumber()]).'.'.$extension;

        return new Response($make($certificate), 200, [
            'Content-Type' => $type,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $name),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** The address holds the secret key: keep the page out of caches, search engines and Referer headers. */
    private function secretResponse(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    /** @param FormInterface<mixed> $form */
    private function tooMany(FormInterface $form, Response $response, string $key, int $retryAfter): void
    {
        $form->addError(new FormError($this->text($key)));
        $response->setStatusCode(Response::HTTP_TOO_MANY_REQUESTS);
        $response->headers->set('Retry-After', (string) max(1, $retryAfter));
    }

    /** @param array<string, string|int> $parameters */
    private function text(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'buro');
    }
}
