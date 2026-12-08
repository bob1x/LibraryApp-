<?php
namespace App\Controller;

use App\Entity\User;
use App\Service\Ai\{AppAssistant, LibraryAgents};
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse, Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class AiController extends AbstractController
{
    private const STAFF_ONLY = ['analyze', 'acquisition', 'audit'];

    #[Route('/ai', name: 'app_ai')]
    public function index(): Response
    {
        return $this->render('ai/index.html.twig');
    }

    /** Chat bubble + "Ask the library": role-based assistant. */
    #[Route('/ai/chat', name: 'app_ai_chat', methods: ['POST'])]
    public function chat(Request $request, AppAssistant $assistant): JsonResponse
    {
        if (!$this->isCsrfTokenValid('ai', (string) $request->headers->get('X-CSRF-Token'))) {
            return new JsonResponse(['error' => 'Your session expired. Reload the page.'], 419);
        }
        $in = json_decode($request->getContent(), true) ?: [];
        $text = trim((string) ($in['message'] ?? ''));
        if ($text === '') { return new JsonResponse(['error' => 'Please type a message first.'], 422); }
        /** @var User $user */
        $user = $this->getUser();
        try {
            return new JsonResponse(['answer' => $assistant->answer(mb_substr($text, 0, 1000), (array) ($in['history'] ?? []), $user)]);
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => $this->aiError($e)], 502);
        }
    }

    #[Route('/ai/api/{agent}', name: 'app_ai_api', methods: ['POST'], requirements: ['agent' => 'recommend|analyze|acquisition|audit'])]
    public function api(string $agent, Request $request, LibraryAgents $agents): JsonResponse
    {
        if (!$this->isCsrfTokenValid('ai', (string) $request->headers->get('X-CSRF-Token'))) {
            return new JsonResponse(['error' => 'Your session expired. Reload the page.'], 419);
        }
        if (in_array($agent, self::STAFF_ONLY, true) && !$this->isGranted('ROLE_AGENT')) {
            return new JsonResponse(['error' => 'This agent is reserved for library staff.'], 403);
        }
        $in = json_decode($request->getContent(), true) ?: [];
        $text = trim((string) ($in['message'] ?? ''));
        if ($agent === 'recommend' && $text === '') {
            return new JsonResponse(['error' => 'Please describe what you would like to read.'], 422);
        }
        try {
            $result = match ($agent) {
                'recommend' => $agents->recommend(mb_substr($text, 0, 600)),
                'analyze' => $agents->analyze($text ?: 'Give me an overview of the catalogue: distribution by category, best-represented publishers and under-covered categories.'),
                'acquisition' => $agents->acquisition(),
                'audit' => $agents->audit(),
            };
            return new JsonResponse($result);
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => $this->aiError($e)], 502);
        }
    }

    private function aiError(\Throwable $e): string
    {
        // Details are for staff; students get a plain message.
        return $this->isGranted('ROLE_AGENT')
            ? 'The AI service is unavailable: ' . $e->getMessage() . ' — check AI_BASE_URL / AI_API_KEY / AI_MODEL in .env.local.'
            : 'The assistant is unavailable right now. Please try again in a moment.';
    }
}
