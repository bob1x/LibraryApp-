<?php
namespace App\Service\Agent;

use App\Entity\AgentDecision as D;
use App\Entity\Loan;

/**
 * Pure PHP rules: facts, level, allowed actions and the fallback decision.
 * The AI proposes; these rules decide what is permitted.
 */
class ReminderRules
{
    /** Signed number of days: >0 late, 0 = due today, <0 = due in N days. */
    public function daysLate(Loan $loan, ?\DateTimeImmutable $today = null): int
    {
        $today = ($today ?? new \DateTimeImmutable())->setTime(0, 0);
        $due = $loan->dueAt->setTime(0, 0);
        $diff = (int) $due->diff($today)->days;
        return $today >= $due ? $diff : -$diff;
    }

    public function level(int $daysLate): ?string
    {
        return match (true) {
            $daysLate >= 7 => D::GRAVE,
            $daysLate >= 4 => D::IMPORTANT,
            $daysLate >= 1 => D::LEGER,
            $daysLate >= -2 => D::RAPPEL,
            default => null,
        };
    }

    /** @return list<string> */
    public function allowedActions(string $level, bool $consent): array
    {
        $actions = match ($level) {
            D::RAPPEL, D::LEGER => [D::RELANCER, D::ATTENDRE],
            D::IMPORTANT => [D::RELANCER, D::ATTENDRE, D::SIGNALER],
            D::GRAVE => [D::SIGNALER, D::RELANCER],
        };
        if (!$consent) {
            $actions = array_values(array_diff($actions, [D::RELANCER]));
            if (!$actions) { $actions = [D::ATTENDRE]; }
        }
        return $actions;
    }

    /** Decision taken by rules only (used when the AI is unavailable or invalid). */
    public function fallback(string $level, array $allowed, bool $consent): array
    {
        $preferred = $level === D::GRAVE ? D::SIGNALER : D::RELANCER;
        $action = in_array($preferred, $allowed, true) ? $preferred : $allowed[0];
        $why = match ($action) {
            D::SIGNALER => 'Severely late: the librarian is notified (rule).',
            D::RELANCER => 'Level "' . D::levelLabel($level) . '": a reminder is sent (rule).',
            default => $consent ? 'Nothing useful to do today: follow-up scheduled (rule).' : 'Member has not agreed to reminders: no e-mail, follow-up scheduled (rule).',
        };
        return ['action' => $action, 'justification' => $why, 'message' => null, 'memory' => null, 'follow_up_days' => $this->defaultFollowUp($action)];
    }

    public function defaultFollowUp(string $action): int
    {
        return $action === D::SIGNALER ? 3 : 2;
    }

    public function dueLabel(Loan $loan): string { return $loan->dueAt->format('d M Y'); }

    public function subject(Loan $loan, string $level): string
    {
        $t = $loan->book->title;
        return $level === D::RAPPEL
            ? "Reminder: \"$t\" is due on " . $this->dueLabel($loan)
            : "Overdue: \"$t\"";
    }

    /** PHP template used whenever the AI message is missing or doubtful. */
    public function templateMessage(Loan $loan, string $level, int $daysLate): string
    {
        $name = $loan->student->fullName;
        $t = $loan->book->title;
        $due = $this->dueLabel($loan);
        if ($level === D::RAPPEL) {
            $when = $daysLate === 0 ? "today ($due)" : "on $due";
            return "Dear $name,\n\nA friendly reminder: the book \"$t\" is due back $when.\nIf you still need it, please stop by the library desk.\n\nThank you and happy reading,\nThe Library Team";
        }
        return "Dear $name,\n\nThe book \"$t\" was due back on $due ($daysLate day" . ($daysLate > 1 ? 's' : '') . " late).\nPlease return it as soon as possible, or contact the library desk if you are having any difficulty.\n\nKind regards,\nThe Library Team";
    }

    /** The librarian note is always written by PHP. */
    public function staffNote(Loan $loan, int $daysLate): string
    {
        return sprintf('%s (%s) has not returned "%s" — due %s, %d day(s) late.',
            $loan->student->fullName, $loan->student->email, $loan->book->title, $this->dueLabel($loan), $daysLate);
    }
}
