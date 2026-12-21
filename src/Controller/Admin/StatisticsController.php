<?php

namespace App\Controller\Admin;

use App\Search\IndexNow;
use App\Statistics\ActivityReport;
use App\Tarot\Challenge;
use App\Tarot\Oracle;
use App\Tarot\Readings;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[AdminRoute('/statistics', name: 'statistics')]
final class StatisticsController extends AbstractController
{
    #[AdminRoute('/', name: 'index', options: ['methods' => ['GET']])]
    public function index(Request $request, ActivityReport $report, Oracle $oracle, IndexNow $indexNow,
        #[Autowire('%env(int:TAROT_DAILY_LIMIT)%')] int $limit,
    ): Response {
        $data = $report->build($request->query->getInt('days', 7));
        $metric = $request->query->getString('metric');
        if (!isset(ActivityReport::METRICS[$metric])) {
            $metric = 'questions';
            foreach (ActivityReport::METRICS as $key => $label) {
                if ($data['totals'][$key]) {
                    $metric = $key;
                    break;
                }
            }
        }

        return $this->render('admin/statistics.html.twig', $data + [
            'indexNow' => $indexNow->status(),
            'metric' => $metric, 'metrics' => ActivityReport::METRICS,
            'maximum' => max(array_column($data['series'], $metric)),
            'ratings' => Readings::RATINGS,
            'verdicts' => array_map(static fn ($r) => mb_ucfirst($r['who']), Challenge::RESULTS),
            'limit' => $limit, 'model' => $oracle->model,
        ], new Response(headers: ['Cache-Control' => 'private, no-store']));
    }
}
