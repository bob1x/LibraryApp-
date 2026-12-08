<?php
namespace App\Controller\Staff;

use App\Entity\{AgentDecision as D, AgentNotification, AgentRun};
use App\Repository\{AgentDecisionRepository, AgentNotificationRepository, AgentRunRepository};
use App\Scheduler\AgentSchedule;
use App\Service\Agent\ReminderAgent;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_AGENT')]
class ReminderAgentController extends AbstractController
{
    #[Route('/staff/agent', name: 'staff_agent')]
    public function index(Request $request, AgentDecisionRepository $decisions, AgentRunRepository $runs, AgentNotificationRepository $notes, AgentSchedule $schedule, ReminderAgent $agent, EntityManagerInterface $em): Response
    {
        $agent->abandonStuckRuns();
        $now = new \DateTimeImmutable();

        // To handle: real "flag" decisions whose book is still not returned (one line per loan)
        $toHandle = [];
        foreach ($decisions->createQueryBuilder('d')->join('d.run', 'r')->join('d.loan', 'l')->addSelect('l')
            ->where("d.action = 'flag' AND r.simulation = false AND l.returnedAt IS NULL")
            ->orderBy('d.createdAt', 'DESC')->getQuery()->getResult() as $d) {
            $toHandle[$d->loan->id] ??= $d;
        }

        // Review later: latest real decision per unreturned loan with a future follow-up
        $later = [];
        foreach ($decisions->createQueryBuilder('d')->join('d.run', 'r')->join('d.loan', 'l')->addSelect('l')
            ->where('r.simulation = false AND l.returnedAt IS NULL')
            ->orderBy('d.createdAt', 'DESC')->getQuery()->getResult() as $d) {
            if (isset($later[$d->loan->id]) || array_key_exists($d->loan->id, $later)) { continue; }
            $later[$d->loan->id] = ($d->followUpAt && $d->followUpAt > $now) ? $d : null;
        }
        $later = array_values(array_filter($later));
        usort($later, fn ($a, $b) => $a->followUpAt <=> $b->followUpAt);

        $recent = $decisions->createQueryBuilder('d')->join('d.run', 'r')->addSelect('r')->join('d.loan', 'l')->addSelect('l')
            ->orderBy('d.createdAt', 'DESC')->setMaxResults(60)->getQuery()->getResult();
        $prepared = count(array_filter($recent, fn (D $d) => $d->action === D::RELANCER && $d->createdAt > $now->modify('-7 days')));

        $tab = (string) $request->query->get('tab', 'overview');
        if ($tab === 'handle') {
            foreach ($notes->findBy(['readAt' => null]) as $n) { $n->readAt = $now; }
            $em->flush();
        }

        $lastAuto = $runs->findOneBy(['trigger' => 'auto'], ['createdAt' => 'DESC']);
        return $this->render('agent/index.html.twig', [
            'tab' => $tab,
            'toHandle' => array_values($toHandle),
            'later' => $later,
            'decisions' => $recent,
            'runs' => $runs->findBy([], ['createdAt' => 'DESC'], 30),
            'prepared' => $prepared,
            'cron' => $schedule->cron(),
            'nextRun' => $schedule->next(),
            'lastAuto' => $lastAuto,
            'simulationAuto' => filter_var($_SERVER['AGENT_SIMULATION_AUTO'] ?? $_ENV['AGENT_SIMULATION_AUTO'] ?? '1', FILTER_VALIDATE_BOOL),
        ]);
    }

    #[Route('/staff/agent/run', name: 'staff_agent_run', methods: ['POST'])]
    public function run(Request $request, ReminderAgent $agent): Response
    {
        if (!$this->isCsrfTokenValid('agent-run', (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Session expired. Reload the page.');
            return $this->redirectToRoute('staff_agent');
        }
        set_time_limit(300);
        $real = $request->request->getBoolean('real');
        $run = $agent->run(!$real, 'platform');
        if ($run->status === AgentRun::DONE) {
            $s = $run->summary;
            $this->addFlash('success', sprintf('%s finished: %d loan(s) handled — %d reminder(s), %d wait(s), %d flag(s).',
                $real ? 'Run' : 'Simulation', $s['handled'] ?? 0, $s['remind'] ?? 0, $s['wait'] ?? 0, $s['flag'] ?? 0));
        } else {
            $this->addFlash('danger', 'Run #' . $run->id . ': ' . ($run->error ?? $run->status));
        }
        return $this->redirectToRoute('staff_agent', ['tab' => 'decisions']);
    }
}
