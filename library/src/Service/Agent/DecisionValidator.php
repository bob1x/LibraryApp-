<?php
namespace App\Service\Agent;

use App\Entity\AgentDecision as D;
use App\Entity\Loan;

/** Checks everything the AI proposes before anything is executed. */
class DecisionValidator
{
    /** Links, money, sanctions: never allowed in a reminder (word-boundary regex). */
    private const FORBIDDEN = '~https?://|www\.|\b[\w-]+\.(?:com|tn|net|org)\b|\b(?:fines?|fined|penalt\w*|fees?|charged?|dinars?|tnd|pay|payment|suspend\w*|suspension|ban|banned|police|court|legal action)\b|[€$]~iu';
    private const MONTHS = 'Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec';

    public function __construct(private ReminderRules $rules) {}

    /**
     * @param array<mixed> $proposal raw AI JSON
     * @return array{action:string,justification:string,message:?string,memory:?string,follow_up_days:int,replaced:bool,problems:list<string>,rejected:bool}
     */
    public function validate(array $proposal, Loan $loan, string $level, int $daysLate, array $allowed, bool $consent): array
    {
        $problems = [];
        $action = is_string($proposal['action'] ?? null) ? strtolower(trim($proposal['action'])) : '';
        $rejected = false;
        if (!in_array($action, $allowed, true)) {
            $problems[] = "action \"$action\" not allowed";
            $action = $this->rules->fallback($level, $allowed, $consent)['action'];
            $rejected = true;
        }

        $why = trim((string) ($proposal['justification'] ?? ''));
        if ($why === '' || mb_strlen($why) > 600) { $why = $this->rules->fallback($level, [$action], $consent)['justification']; }

        $days = (int) ($proposal['follow_up_days'] ?? 0);
        if ($days < 1 || $days > 14) { $days = $this->rules->defaultFollowUp($action); }

        $memory = trim((string) ($proposal['memory'] ?? '')) ?: null;
        if ($memory !== null) { $memory = mb_substr(strip_tags($memory), 0, 300); }

        $message = null;
        $replaced = false;
        if ($action === D::RELANCER) {
            $message = trim(strip_tags((string) ($proposal['message'] ?? '')));
            $msgProblems = $this->checkMessage($message, $loan);
            if ($msgProblems) {
                $problems = [...$problems, ...$msgProblems];
                $message = $this->rules->templateMessage($loan, $level, $daysLate);
                $replaced = true;
            }
        }

        return ['action' => $action, 'justification' => $why, 'message' => $message, 'memory' => $memory, 'follow_up_days' => $days, 'replaced' => $replaced, 'problems' => $problems, 'rejected' => $rejected];
    }

    /** @return list<string> */
    public function checkMessage(string $message, Loan $loan): array
    {
        $p = [];
        $len = mb_strlen($message);
        if ($len < 40 || $len > 1500) { $p[] = 'message length out of range'; }
        if (!str_contains($message, (string) $loan->book->title)) { $p[] = 'exact book title missing'; }
        $due = $this->rules->dueLabel($loan);
        if (!str_contains($message, $due)) { $p[] = 'exact due date missing'; }
        if (preg_match(self::FORBIDDEN, $message, $m)) { $p[] = "forbidden content (\"{$m[0]}\")"; }
        // any date other than the due date is suspicious (invented date)
        if (preg_match_all('#\b\d{1,2}/\d{1,2}/\d{2,4}\b|\b\d{1,2} (?:' . self::MONTHS . ')[a-z]* \d{4}\b#', $message, $m)) {
            foreach ($m[0] as $d) { if ($d !== $due) { $p[] = "invented date ($d)"; break; } }
        }
        return $p;
    }
}
