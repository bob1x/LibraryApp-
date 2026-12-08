<?php
namespace App\Controller;

use App\Entity\User;
use App\Service\Ai\{LibraryAgents, ReminderMailer};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse, Request, Response};
use Symfony\Component\Routing\Attribute\Route;

class AiController extends AbstractController
{
    private const STAFF_ONLY = ['analyze', 'acquisition', 'audit', 'overdue'];

    #[Route('/ai', name: 'app_ai')]
    public function index(): Response
    {
        return $this->render('ai/index.html.twig');
    }

    #[Route('/ai/api/{agent}', name: 'app_ai_api', methods: ['POST'], requirements: ['agent' => 'recommend|assist|analyze|acquisition|audit|overdue'])]
    public function api(string $agent, Request $request, LibraryAgents $agents): JsonResponse
    {
        if (!$this->isCsrfTokenValid('ai', (string) $request->headers->get('X-CSRF-Token'))) {
            return new JsonResponse(['error' => 'Session expired. Reload the page.'], 419);
        }
        if (in_array($agent, self::STAFF_ONLY, true) && !$this->isGranted('ROLE_AGENT')) {
            return new JsonResponse(['error' => 'This agent is reserved for library staff.'], 403);
        }
        $in = json_decode($request->getContent(), true) ?: [];
        $text = trim((string) ($in['message'] ?? ''));
        if (in_array($agent, ['recommend', 'assist'], true) && $text === '') {
            return new JsonResponse(['error' => 'Please type a message first.'], 422);
        }
        try {
            $result = match ($agent) {
                'recommend' => $agents->recommend(mb_substr($text, 0, 600)),
                'assist' => ['answer' => $agents->assist(mb_substr($text, 0, 600), (array) ($in['history'] ?? []), $this->getUser())],
                'analyze' => $agents->analyze($text ?: 'Give me an overview of the catalogue: distribution by category, best-represented publishers and under-covered categories.'),
                'acquisition' => $agents->acquisition(),
                'audit' => $agents->audit(),
                'overdue' => ['drafts' => $agents->overdueDrafts()],
            };
            return new JsonResponse($result);
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => 'The AI service is unavailable: ' . $e->getMessage() . ' — check AI_BASE_URL / AI_API_KEY / AI_MODEL in .env.local (or that Ollama is running).'], 502);
        }
    }

    /** Human-in-the-loop: nothing is e-mailed until an agent clicks “Approve & send”. */
    #[Route('/staff/ai/overdue/send', name: 'staff_ai_overdue_send', methods: ['POST'])]
    public function send(Request $request, EntityManagerInterface $em, ReminderMailer $mailer): JsonResponse
    {
        if (!$this->isCsrfTokenValid('ai', (string) $request->headers->get('X-CSRF-Token'))) {
            return new JsonResponse(['error' => 'Session expired. Reload the page.'], 419);
        }
        $in = json_decode($request->getContent(), true) ?: [];
        $student = $em->getRepository(User::class)->find((int) ($in['studentId'] ?? 0));
        $subject = trim((string) ($in['subject'] ?? ''));
        $body = trim((string) ($in['body'] ?? ''));
        if (!$student || $student->isAgent() || !$subject || !$body) {
            return new JsonResponse(['error' => 'Invalid reminder.'], 422);
        }
        try {
            $mailer->send($student->email, $subject, $body);
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => 'Could not send: ' . $e->getMessage()], 502);
        }
        return new JsonResponse(['ok' => true, 'to' => $student->email]);
    }
}
