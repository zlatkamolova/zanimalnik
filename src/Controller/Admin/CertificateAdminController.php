<?php

namespace App\Controller\Admin;

use App\Certificate\CertificateStatus;
use App\Repository\CertificateRepository;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The certificates of the "Бюро за удостоверения". Every certificate is public from the moment it is issued;
 * this page is where the administrator hides one ("Скрий") or shows it again ("Покажи").
 * The check by a language model only advises: its answer and its reason are shown next to each certificate,
 * and the list opens on the ones it advises to hide or is unsure about.
 */
#[IsGranted('ROLE_ADMIN')]
#[AdminRoute('/certificates', name: 'certificates')]
final class CertificateAdminController extends AbstractController
{
    public const PER_PAGE = 50;

    private const ALL = [CertificateStatus::Pending, CertificateStatus::Approved, CertificateStatus::Rejected, CertificateStatus::Unsure];

    /**
     * Filter in the address => [advice of the check, hidden or not (null = both)].
     * "review" is what the check points at and is still public; it opens first.
     */
    private const FILTERS = [
        'review' => [[CertificateStatus::Rejected, CertificateStatus::Unsure], false],
        'rejected' => [[CertificateStatus::Rejected], false],
        'unsure' => [[CertificateStatus::Unsure], false],
        'pending' => [[CertificateStatus::Pending], false],
        'approved' => [[CertificateStatus::Approved], false],
        'hidden' => [self::ALL, true],
        'all' => [self::ALL, null],
    ];

    public function __construct(
        private readonly CertificateRepository $certificates,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[AdminRoute('/', name: 'index', options: ['methods' => ['GET']])]
    public function index(Request $request): Response
    {
        $filter = $this->filter($request->query->getString('status'));
        [$statuses, $hidden] = self::FILTERS[$filter];

        $total = $this->certificates->countForAdmin($statuses, $hidden);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $request->query->getInt('page', 1)), $pages);

        return $this->render('admin/certificates/index.html.twig', [
            'certificates' => $this->certificates->findForAdmin($statuses, $hidden, $page, self::PER_PAGE),
            'counts' => $this->certificates->countsForAdmin(),
            'filter' => $filter,
            'page' => $page,
            'pages' => $pages,
        ]);
    }

    /** "Скрий" and "Покажи". */
    #[AdminRoute('/hide', name: 'hide', options: ['methods' => ['POST']])]
    public function hide(Request $request): RedirectResponse
    {
        $back = $this->redirectToRoute('admin_certificates_index', [
            'status' => $this->filter($request->request->getString('status')),
            'page' => max(1, $request->request->getInt('page', 1)),
        ]);

        if (!$this->isCsrfTokenValid('certificate-hide', $request->request->getString('_token'))) {
            $this->addFlash('danger', 'Формулярът е изтекъл. Презаредете страницата.');

            return $back;
        }

        $certificate = $this->certificates->find($request->request->getInt('id'));
        if (!$certificate) {
            $this->addFlash('danger', 'Изборът не е валиден. Опитайте отново.');

            return $back;
        }

        $hide = $request->request->getBoolean('hide');
        $certificate->setIsHidden($hide);
        $this->em->flush();
        $this->addFlash('success', \sprintf('Удостоверение № %s: %s.', $certificate->getNumber(), $hide ? 'скрито' : 'показва се отново'));

        return $back;
    }

    private function filter(string $filter): string
    {
        return isset(self::FILTERS[$filter]) ? $filter : 'review';
    }
}
