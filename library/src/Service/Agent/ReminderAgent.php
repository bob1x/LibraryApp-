<?php
namespace App\Service\Agent;

use App\Entity\{AgentDecision as D, AgentNotification, AgentRun, Loan, Reservation};
use App\Repository\{AgentDecisionRepository, AgentRunRepository, LoanRepository};
use App\Service\Ai\LlmClient;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * Reminder agent:
 * observe → rules → plan → remember → reason (AI + tools) → validate → execute → follow-up → memorise.
 * The AI never writes to the database and never runs SQL: it only returns JSON that PHP validates.
 */
class ReminderAgent
{
    public const MAX_LOANS = 5;
    private const MAX_TOOL_CALLS = 3;

    public function __construct(
        private EntityManagerInterface $em,
        private LoanRepository $loans,
        private AgentRunRepository $runs,
        private AgentDecisionRepository $decisions,
        private ReminderRules $rules,
        private DecisionValidator $validator,
        private ReminderMailer $mailer,
        private LlmClient $llm,
        private LockFactory $locks,
    ) {}

    /** Marks stuck runs as abandoned (pending > 10 min, running > 30 min). */
    public function abandonStuckRuns(): int
    {
        $n = 0;
        $now = new \DateTimeImmutable();
        foreach ($this->runs->findBy(['status' => [AgentRun::PENDING, AgentRun::RUNNING]]) as $r) {
            $stuck = ($r->status === AgentRun::PENDING && $r->createdAt < $now->modify('-10 minutes'))
                || ($r->status === AgentRun::RUNNING && ($r->startedAt ?? $r->createdAt) < $now->modify('-30 minutes'));
            if ($stuck) {
                $r->status = AgentRun::ABANDONED;
                $r->finishedAt = $now;
                $r->error = 'Run was stuck: marked as abandoned.';
                $n++;
            }
        }
        $this->em->flush();
        return $n;
    }

    public function run(bool $simulation, string $trigger, ?int $onlyLoan = null): AgentRun
    {
        $this->abandonStuckRuns();
        $run = new AgentRun();
        $run->simulation = $simulation;
        $run->trigger = $trigger;
        $this->em->persist($run);
        $this->em->flush();

        $lock = $this->locks->createLock('reminder-agent', 1800);
        if (!$lock->acquire(false)) {
            $run->status = AgentRun::FAILED;
            $run->finishedAt = new \DateTimeImmutable();
            $run->error = 'Another run is already in progress.';
            $this->em->flush();
            return $run;
        }

        $run->status = AgentRun::RUNNING;
        $run->startedAt = new \DateTimeImmutable();
        $run->log('Start', ($simulation ? 'Simulation' : 'Real mode') . " — triggered by: $trigger");
        $this->em->flush();

        try {
            $stats = ['observed' => 0, 'candidates' => 0, 'handled' => 0, 'remind' => 0, 'wait' => 0, 'flag' => 0, 'ai' => 0, 'rules' => 0, 'sent' => 0, 'failed' => 0];
            $plan = $this->observeAndPlan($run, $stats, $onlyLoan);
            foreach ($plan as $item) {
                $this->handle($run, $item, $stats);
                $stats['handled']++;
                $this->em->flush();
            }
            $run->summary = $stats;
            $run->status = AgentRun::DONE;
            $run->log('Done', sprintf('%d loan(s) handled: %d reminder(s), %d wait(s), %d flag(s).', $stats['handled'], $stats['remind'], $stats['wait'], $stats['flag']));
        } catch (\Throwable $e) {
            $run->status = AgentRun::FAILED;
            $run->error = $e->getMessage();
            $run->log('Error', $e->getMessage());
        } finally {
            $run->finishedAt = new \DateTimeImmutable();
            $this->em->flush();
            $lock->release();
        }
        return $run;
    }

    /** observe (PHP) → evaluate rules (PHP) → plan (PHP). */
    private function observeAndPlan(AgentRun $run, array &$stats, ?int $onlyLoan = null): array
    {
        $now = new \DateTimeImmutable();
        $loans = $this->loans->unreturned();
        if ($onlyLoan) { $loans = array_values(array_filter($loans, fn (Loan $l) => $l->id === $onlyLoan)); }
        $stats['observed'] = count($loans);
        $run->log('Observe', count($loans) . ' unreturned loan(s).');

        $candidates = [];
        $skipped = [];
        foreach ($loans as $loan) {
            $late = $this->rules->daysLate($loan);
            $level = $this->rules->level($late);
            if ($level === null) { continue; }
            $history = $this->realHistory($loan);
            $why = null;
            foreach ($history as $h) {
                // a reminder that was never delivered (no server / failure) does not count
                if ($h->action === D::RELANCER && $h->delivery !== D::SENT) { continue; }
                if ($h->level === $level && in_array($h->action, [D::RELANCER, D::SIGNALER], true)) { $why = 'already handled at this level'; break; }
                if ($h->level === $level && $h->followUpAt && $h->followUpAt > $now) { $why = 'follow-up planned on ' . $h->followUpAt->format('d M'); break; }
                if ($h->action === D::RELANCER && $h->createdAt > $now->modify('-24 hours')) { $why = 'reminder sent less than 24 h ago'; break; }
            }
            if ($why) { $skipped[] = "#{$loan->id} ($why)"; continue; }
            $candidates[] = ['loan' => $loan, 'late' => $late, 'level' => $level, 'history' => $history];
        }
        $stats['candidates'] = count($candidates);
        $run->log('Apply rules', count($candidates) . ' case(s) to handle' . ($skipped ? '; skipped: ' . implode(', ', $skipped) : '') . '.');

        usort($candidates, fn ($a, $b) => $b['late'] <=> $a['late']);
        $plan = array_slice($candidates, 0, self::MAX_LOANS);
        $run->log('Plan', count($plan) . ' loan(s) selected (max ' . self::MAX_LOANS . ', most serious first)' . (count($candidates) > count($plan) ? ', ' . (count($candidates) - count($plan)) . ' postponed to the next run' : '') . '.');
        return $plan;
    }

    /** @return D[] real (non-simulated) decisions for a loan, newest first */
    private function realHistory(Loan $loan): array
    {
        return $this->decisions->createQueryBuilder('d')->join('d.run', 'r')
            ->where('d.loan = :l AND r.simulation = false')->setParameter('l', $loan)
            ->orderBy('d.createdAt', 'DESC')->getQuery()->getResult();
    }

    private function handle(AgentRun $run, array $item, array &$stats): void
    {
        /** @var Loan $loan */
        $loan = $item['loan'];
        $late = $item['late'];
        $level = $item['level'];
        $consent = $loan->student->remindersConsent;
        $allowed = $this->rules->allowedActions($level, $consent);
        $tag = "#{$loan->id} \"{$loan->book->title}\"";

        // remember (MySQL memory)
        $memory = $this->memoryFor($loan);
        $run->log('Remember', "$tag: " . (count($memory) ? count($memory) . ' memory item(s)' : 'nothing remembered'));

        // reason (AI + tools)
        $source = 'ai';
        try {
            [$proposal, $tools] = $this->reason($loan, $late, $level, $allowed, $consent, $memory);
            $run->log('Reason', "$tag: AI → " . ($proposal['action'] ?? '?') . ($tools ? ' (tools: ' . implode(', ', $tools) . ')' : ''));
        } catch (\Throwable $e) {
            $proposal = $this->rules->fallback($level, $allowed, $consent);
            $source = 'rules';
            $run->log('Reason', "$tag: AI unavailable, decision taken by the rules (" . mb_substr($e->getMessage(), 0, 120) . ')');
        }

        // validate (PHP)
        $v = $this->validator->validate($proposal, $loan, $level, $late, $allowed, $consent);
        if ($source === 'rules') { $v['justification'] = $proposal['justification']; }
        $run->log('Validate', "$tag: " . ($v['problems'] ? 'corrected — ' . implode('; ', $v['problems']) : 'valid'));

        $d = new D();
        $d->run = $run;
        $d->loan = $loan;
        $d->level = $level;
        $d->daysLate = $late;
        $d->action = $v['action'];
        $d->source = ($source === 'ai' && !$v['rejected']) ? 'ai' : 'rules';
        $d->reason = $v['justification'];
        $d->memory = $v['memory'];
        $d->messageReplaced = $v['replaced'];
        $d->followUpAt = (new \DateTimeImmutable())->setTime(8, 0)->modify('+' . $v['follow_up_days'] . ' days');
        $this->em->persist($d);
        $stats[$d->source]++;
        $stats[$d->action]++;

        // execute
        if ($d->action === D::RELANCER) {
            $d->subject = $this->rules->subject($loan, $level);
            $d->message = $v['message'] ?? $this->rules->templateMessage($loan, $level, $late);
            if ($run->simulation) {
                $d->delivery = D::SIMULATED;
            } elseif (!$consent) {
                $d->delivery = D::NONE; // cannot happen: remind is not allowed without consent
            } elseif (!$this->mailer->hasServer()) {
                $d->delivery = D::NO_SERVER;
            } else {
                try {
                    $this->mailer->sendReminder($loan, $d->subject, $d->message, $level, $late, $this->rules->dueLabel($loan));
                    $d->delivery = D::SENT;
                    $stats['sent']++;
                } catch (\Throwable $e) {
                    $d->delivery = D::FAILED;
                    $d->deliveryError = mb_substr($e->getMessage(), 0, 500);
                    $stats['failed']++;
                }
            }
            $run->log('Execute', "$tag: reminder — " . D::deliveryLabel($d->delivery));
        } elseif ($d->action === D::SIGNALER) {
            $d->staffNote = $this->rules->staffNote($loan, $late);
            if (!$run->simulation) {
                $n = new AgentNotification();
                $n->loan = $loan;
                $n->message = $d->staffNote;
                $this->em->persist($n);
            }
            $run->log('Execute', "$tag: librarian notified" . ($run->simulation ? ' (simulation)' : ''));
        } else {
            $run->log('Execute', "$tag: wait, nothing is sent");
        }
        $run->log('Schedule follow-up', "$tag: review on " . $d->followUpAt->format('d M Y'));
        if ($d->memory) { $run->log('Memorise', "$tag: " . $d->memory); }
    }

    /** @return list<array<string,mixed>> */
    private function memoryFor(Loan $loan): array
    {
        $rows = $this->decisions->createQueryBuilder('d')->join('d.run', 'r')->join('d.loan', 'l')
            ->where('l.student = :s AND r.simulation = false')->setParameter('s', $loan->student)
            ->orderBy('d.createdAt', 'DESC')->setMaxResults(8)->getQuery()->getResult();
        return array_map(fn (D $d) => [
            'date' => $d->createdAt->format('d M Y'), 'book' => $d->loan->book->title, 'level' => $d->level,
            'action' => $d->action, 'fact' => $d->memory,
        ], $rows);
    }

    /** @return array{0: array<mixed>, 1: list<string>} */
    private function reason(Loan $loan, int $late, string $level, array $allowed, bool $consent, array $memory): array
    {
        $facts = [
            'member' => $loan->student->fullName,
            'book' => $loan->book->title,
            'due_date' => $this->rules->dueLabel($loan),
            'days_late' => $late,
            'level' => $level,
            'reminders_consent' => $consent,
            'allowed_actions' => $allowed,
            'memory' => $memory,
        ];
        $system = <<<TXT
You are the library's reminder agent. You propose a decision for ONE loan; PHP rules will validate it.
Possible actions, ONLY from "allowed_actions":
- remind: a reminder e-mail is sent to the member (you write the message);
- wait: nothing is sent, a follow-up is scheduled in follow_up_days days (1 to 14);
- flag: the librarian is notified.
For a severely late loan, "flag" is the default; choose "remind" only if no reminder has ever been sent to the member for this loan.
You may first call a tool by replying ONLY {"tool": "<name>"}:
- member_history: number of loans, past late returns, current loans;
- previous_reminders: decisions already taken for this loan;
- book_availability: are other readers waiting for this book (reservations)?
When you have decided, reply ONLY in JSON:
{"action": "...", "justification": "1-2 sentences in English", "message": "e-mail in English if action=remind, otherwise null", "memory": "useful fact to remember or null", "follow_up_days": 1-14}
Message rules: address the member politely by name, quote the EXACT title in double quotes and the EXACT due date written exactly as "{$this->rules->dueLabel($loan)}",
courteous tone, 120 words max, sign "The Library Team". NEVER invent a fine, fee, sanction, link or any other date.
TXT;
        $messages = [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => json_encode($facts, JSON_UNESCAPED_UNICODE)],
        ];
        $used = [];
        for ($i = 0; $i <= self::MAX_TOOL_CALLS; $i++) {
            $out = $this->llm->json($messages);
            if (isset($out['tool']) && !isset($out['action'])) {
                if ($i === self::MAX_TOOL_CALLS) { break; }
                $name = (string) $out['tool'];
                $used[] = $name;
                $messages[] = ['role' => 'assistant', 'content' => json_encode($out, JSON_UNESCAPED_UNICODE)];
                $messages[] = ['role' => 'user', 'content' => 'Result of ' . $name . ': ' . json_encode($this->tool($name, $loan), JSON_UNESCAPED_UNICODE) . "\nNow give your JSON decision (or call another tool)."];
                continue;
            }
            return [$out, $used];
        }
        throw new \RuntimeException('The AI did not return a decision.');
    }

    /** Read-only tools exposed to the AI (PHP queries; the AI never sees SQL). */
    private function tool(string $name, Loan $loan): array
    {
        return match ($name) {
            'member_history' => (function () use ($loan) {
                $all = $this->loans->findBy(['student' => $loan->student]);
                $lateReturns = count(array_filter($all, fn (Loan $l) => $l->returnedAt && $l->returnedAt > $l->dueAt));
                return ['total_loans' => count($all), 'late_returns' => $lateReturns,
                    'current_loans' => count(array_filter($all, fn (Loan $l) => !$l->returnedAt)),
                    'member_since' => $loan->student->createdAt->format('M Y')];
            })(),
            'previous_reminders' => array_map(fn (D $d) => ['date' => $d->createdAt->format('d M Y'), 'level' => $d->level, 'action' => $d->action, 'delivery' => $d->delivery], $this->realHistory($loan)),
            'book_availability' => ['waiting_reservations' => (int) $this->em->getRepository(Reservation::class)->count(['book' => $loan->book, 'status' => Reservation::ACTIVE])],
            default => ['error' => 'unknown tool'],
        };
    }
}
