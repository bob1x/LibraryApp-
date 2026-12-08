<?php
namespace App\Twig;

use App\Entity\AgentDecision;
use App\Repository\AgentNotificationRepository;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

class AgentExtension extends AbstractExtension
{
    public function __construct(private AgentNotificationRepository $notes) {}

    public function getFunctions(): array
    {
        return [new TwigFunction('agent_unread', fn () => $this->notes->count(['readAt' => null]))];
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('level_label', [AgentDecision::class, 'levelLabel']),
            new TwigFilter('delivery_label', [AgentDecision::class, 'deliveryLabel']),
        ];
    }
}
