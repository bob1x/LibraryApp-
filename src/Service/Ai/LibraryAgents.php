<?php
namespace App\Service\Ai;

use App\Entity\{Book, Loan, Reservation, User};
use App\Repository\LoanRepository;
use App\Service\LibraryService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The six library agents. Each one follows the same pattern:
 *   1. deterministic PHP gathers facts from the database (retrieval / statistics / rules),
 *   2. the LLM reasons over those facts only,
 *   3. the controller shows the result — nothing with side effects runs without human validation.
 */
class LibraryAgents
{
    private const STOP = ['the', 'and', 'for', 'with', 'about', 'that', 'this', 'from', 'what', 'which', 'want', 'need', 'looking', 'book', 'books', 'read', 'something', 'some', 'any', 'have', 'you', 'can', 'are', 'how', 'who', 'does', 'give', 'recommend', 'suggest', 'please', 'like', 'into', 'your', 'your', 'les', 'des', 'une', 'pour'];

    public function __construct(private LlmClient $llm, private EntityManagerInterface $em, private LoanRepository $loans) {}

    /* ---------- Retrieval (lightweight RAG over the catalogue) ---------- */

    /** @return Book[] */
    public function retrieve(string $query, int $limit = 10, bool $onlyAvailable = false): array
    {
        $terms = array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query)), fn ($t) => mb_strlen($t) > 2 && !in_array($t, self::STOP, true)));
        $books = $this->em->getRepository(Book::class)->findAll();
        $scored = [];
        foreach ($books as $b) {
            if ($onlyAvailable && !$b->isAvailable()) { continue; }
            $hay = ['t' => mb_strtolower($b->title), 'c' => mb_strtolower((string) $b->category), 'a' => mb_strtolower($b->authorNames()), 'p' => mb_strtolower((string) $b->publisher), 's' => mb_strtolower((string) $b->summary)];
            $score = 0;
            foreach ($terms as $t) {
                $score += 3 * substr_count($hay['t'], $t) + 2 * substr_count($hay['c'], $t) + 2 * substr_count($hay['a'], $t) + substr_count($hay['p'], $t) + substr_count($hay['s'], $t);
            }
            $scored[] = [$score, $b];
        }
        usort($scored, fn ($x, $y) => $y[0] <=> $x[0]);
        $hits = array_filter($scored, fn ($s) => $s[0] > 0);
        $pick = $hits ?: array_slice($scored, 0, $limit); // nothing matched: give the model a sample of the catalogue
        return array_map(fn ($s) => $s[1], array_slice(array_values($pick), 0, $limit));
    }

    private function card(Book $b, bool $full = false): array
    {
        return array_filter([
            'id' => $b->id, 'title' => $b->title, 'authors' => $b->authorNames(), 'category' => (string) $b->category,
            'publisher' => (string) $b->publisher, 'year' => $b->publicationYear, 'status' => $b->status,
            'summary' => $b->summary ? mb_substr($b->summary, 0, $full ? 400 : 220) : null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /* ---------- 1. Recommendation agent ---------- */

    public function recommend(string $request): array
    {
        $candidates = $this->retrieve($request, 10);
        $data = $this->llm->json([
            ['role' => 'system', 'content' => 'You are a friendly university librarian. The reader describes what they want. Recommend 2 to 4 books ONLY from the CANDIDATES list (use their ids). Prefer available books and mention if one is currently borrowed or reserved. Give a specific reason for each, tied to the reader\'s request. Reply with JSON only: {"intro": string, "recommendations": [{"id": number, "reason": string}]}'],
            ['role' => 'user', 'content' => "Reader request: $request\n\nCANDIDATES:\n" . json_encode(array_map(fn ($b) => $this->card($b), $candidates), JSON_UNESCAPED_UNICODE)],
        ]);
        $byId = [];
        foreach ($candidates as $b) { $byId[$b->id] = $b; }
        $items = [];
        foreach ($data['recommendations'] ?? [] as $r) {
            $b = $byId[(int) ($r['id'] ?? 0)] ?? null;
            if ($b) { $items[] = ['id' => $b->id, 'title' => $b->title, 'authors' => $b->authorNames(), 'category' => (string) $b->category, 'status' => $b->status, 'reason' => (string) ($r['reason'] ?? '')]; }
        }
        return ['intro' => (string) ($data['intro'] ?? ''), 'items' => $items];
    }

    /* ---------- 2. Reader assistance chatbot ---------- */

    public function assist(string $question, array $history, ?User $user): string
    {
        $context = $this->retrieve($question, 6);
        $mine = '';
        if ($user && !$user->isAgent()) {
            $res = $this->em->getRepository(Reservation::class)->findBy(['student' => $user, 'status' => Reservation::ACTIVE]);
            $loans = $this->em->getRepository(Loan::class)->findBy(['student' => $user, 'returnedAt' => null]);
            $mine = "\n\nTHIS READER'S ACTIVITY:\nActive reservations: " . json_encode(array_map(fn (Reservation $r) => ['book' => $r->book->title, 'expires' => $r->expiresAt->format('d M H:i')], $res))
                  . "\nBooks on loan: " . json_encode(array_map(fn (Loan $l) => ['book' => $l->book->title, 'due' => $l->dueAt->format('d M Y'), 'overdue' => $l->isOverdue()], $loans));
        }
        $rules = sprintf("LIBRARY RULES:\n- One copy per title. Status: available, reserved (held for a reader), borrowed.\n- Students reserve a book online; the hold lasts 24 hours and is cancelled automatically if the book is not picked up.\n- A book can only be borrowed at the desk by a library agent, and only if it was reserved first.\n- Loan period: %d days. Returns are registered at the desk by a library agent.\n- Each student can hold up to %d reservations at once.\n- Overdue readers receive a reminder e-mail from the library.", LibraryService::LOAN_DAYS, LibraryService::MAX_RESERVATIONS);
        $messages = [['role' => 'system', 'content' => "You are the virtual assistant of the ISET Sfax library. Answer briefly and clearly using ONLY the rules and catalogue data below. If the answer is not there, say you don't know and suggest asking a library agent. Never invent books or policies.\n\n$rules$mine\n\nCATALOGUE EXTRACT (most relevant to the question):\n" . json_encode(array_map(fn ($b) => $this->card($b), $context), JSON_UNESCAPED_UNICODE)]];
        foreach (array_slice($history, -6) as $h) {
            if (in_array($h['role'] ?? '', ['user', 'assistant'], true) && is_string($h['content'] ?? null)) { $messages[] = ['role' => $h['role'], 'content' => mb_substr($h['content'], 0, 1500)]; }
        }
        $messages[] = ['role' => 'user', 'content' => $question];
        return $this->llm->chat($messages);
    }

    /* ---------- 3. Catalogue analysis agent ---------- */

    public function catalogStats(): array
    {
        $q = fn (string $dql, int $max = 0) => $max ? $this->em->createQuery($dql)->setMaxResults($max)->getArrayResult() : $this->em->createQuery($dql)->getArrayResult();
        $perCategory = $q('SELECT c.name AS name, COUNT(b.id) AS books FROM App\Entity\Category c LEFT JOIN c.books b GROUP BY c.id ORDER BY books DESC');
        $avg = $perCategory ? array_sum(array_column($perCategory, 'books')) / count($perCategory) : 0;
        return [
            'total_books' => $this->em->getRepository(Book::class)->count([]),
            'by_status' => $q('SELECT b.status AS status, COUNT(b.id) AS n FROM App\Entity\Book b GROUP BY b.status'),
            'books_per_category' => $perCategory,
            'under_covered_categories' => array_values(array_map(fn ($c) => $c['name'], array_filter($perCategory, fn ($c) => $c['books'] < max(1, $avg * 0.6)))),
            'top_publishers' => $q('SELECT p.name AS name, COUNT(b.id) AS books FROM App\Entity\Publisher p LEFT JOIN p.books b GROUP BY p.id ORDER BY books DESC', 8),
            'top_authors' => $q('SELECT a.fullName AS name, COUNT(b.id) AS books FROM App\Entity\Author a JOIN a.books b GROUP BY a.id ORDER BY books DESC', 8),
            'books_per_decade' => $q('SELECT (b.publicationYear - MOD(b.publicationYear, 10)) AS decade, COUNT(b.id) AS books FROM App\Entity\Book b WHERE b.publicationYear IS NOT NULL GROUP BY decade ORDER BY decade'),
        ];
    }

    public function analyze(string $question): array
    {
        $stats = $this->catalogStats();
        $answer = $this->llm->chat([
            ['role' => 'system', 'content' => 'You are a data analyst for a library. Answer the question using ONLY the STATS JSON. Be concrete: quote numbers, rank items, and name the categories or publishers involved. Use short paragraphs or "- " bullet lists. If the stats cannot answer, say so.'],
            ['role' => 'user', 'content' => "Question: $question\n\nSTATS:\n" . json_encode($stats, JSON_UNESCAPED_UNICODE)],
        ]);
        return ['answer' => $answer, 'stats' => $stats];
    }

    /* ---------- 4. Acquisition advisor ---------- */

    public function acquisition(): array
    {
        $demand = $this->em->createQuery('SELECT c.name AS category, COUNT(DISTINCT b.id) AS books, COUNT(l.id) AS loans FROM App\Entity\Category c LEFT JOIN c.books b LEFT JOIN App\Entity\Loan l WITH l.book = b GROUP BY c.id ORDER BY loans DESC')->getArrayResult();
        foreach ($demand as &$d) { $d['loans_per_book'] = $d['books'] ? round($d['loans'] / $d['books'], 2) : null; }
        unset($d);
        $topBooks = $this->em->createQuery('SELECT b.title AS title, COUNT(l.id) AS loans FROM App\Entity\Loan l JOIN l.book b GROUP BY b.id ORDER BY loans DESC')->setMaxResults(6)->getArrayResult();
        $topAuthors = $this->em->createQuery('SELECT a.fullName AS author, COUNT(l.id) AS loans FROM App\Entity\Loan l JOIN l.book b JOIN b.authors a GROUP BY a.id ORDER BY loans DESC')->setMaxResults(6)->getArrayResult();
        $stats = ['demand_by_category' => $demand, 'most_borrowed_titles' => $topBooks, 'most_borrowed_authors' => $topAuthors, 'catalogue' => $this->catalogStats()['under_covered_categories'], 'reservations_total' => $this->em->getRepository(Reservation::class)->count([])];
        $answer = $this->llm->chat([
            ['role' => 'system', 'content' => "You advise a university library on what to buy next. Using ONLY the STATS JSON, identify (1) high-demand areas with few books, (2) under-covered categories, (3) authors readers keep borrowing. Then propose 4 to 6 acquisition priorities. For each: priority (High/Medium/Low), the category or theme, one-line evidence from the stats, and — only if you are certain they exist — an example title. Mark example titles as 'to verify'. Use '- ' bullets and **bold** for the priority labels."],
            ['role' => 'user', 'content' => 'STATS:' . json_encode($stats, JSON_UNESCAPED_UNICODE)],
        ]);
        return ['answer' => $answer, 'stats' => $stats];
    }

    /* ---------- 5. Catalogue record quality control ---------- */

    public function audit(): array
    {
        $issues = [];
        foreach ($this->em->getRepository(Book::class)->findAll() as $b) {
            $p = [];
            if (!$b->isbn) { $p[] = 'Missing ISBN'; } elseif (!$this->validIsbn($b->isbn)) { $p[] = 'Invalid ISBN checksum (' . $b->isbn . ')'; }
            if ($b->authors->isEmpty()) { $p[] = 'No author'; }
            if (!$b->summary) { $p[] = 'Missing summary'; } elseif (mb_strlen($b->summary) < 40) { $p[] = 'Summary too short'; }
            if (!$b->publicationYear) { $p[] = 'Missing publication year'; } elseif ($b->publicationYear > (int) date('Y')) { $p[] = 'Publication year is in the future'; }
            if (preg_match('/draft|test|todo|xxx/i', $b->title)) { $p[] = 'Title looks like a placeholder'; }
            if ($p) { $issues[$b->id] = ['id' => $b->id, 'title' => $b->title, 'authors' => $b->authorNames(), 'category' => (string) $b->category, 'problems' => $p, 'suggestion' => null]; }
        }
        // Duplicate titles
        $seen = [];
        foreach ($this->em->getRepository(Book::class)->findAll() as $b) {
            $k = mb_strtolower(trim($b->title));
            if (isset($seen[$k])) {
                foreach ([$seen[$k], $b->id] as $id) {
                    $issues[$id] ??= ['id' => $id, 'title' => $b->title, 'authors' => $b->authorNames(), 'category' => (string) $b->category, 'problems' => [], 'suggestion' => null];
                    $issues[$id]['problems'][] = 'Possible duplicate title';
                }
            }
            $seen[$k] = $b->id;
        }
        if ($issues) {
            $batch = array_slice(array_values($issues), 0, 12);
            try {
                $data = $this->llm->json([
                    ['role' => 'system', 'content' => 'You are a cataloguing assistant. For each flagged book, propose a concrete correction. You can draft a better summary when title, authors and category give you enough to do so safely; for ISBNs and years say "verify against the physical book or publisher" rather than guessing. Reply with JSON only: {"fixes":[{"id":number,"suggestion":string}]}'],
                    ['role' => 'user', 'content' => json_encode(array_map(fn ($i) => ['id' => $i['id'], 'title' => $i['title'], 'authors' => $i['authors'], 'category' => $i['category'], 'problems' => $i['problems']], $batch), JSON_UNESCAPED_UNICODE)],
                ]);
                foreach ($data['fixes'] ?? [] as $f) {
                    if (isset($issues[(int) ($f['id'] ?? 0)])) { $issues[(int) $f['id']]['suggestion'] = (string) ($f['suggestion'] ?? ''); }
                }
            } catch (\Throwable) { /* the rule-based findings are still useful without AI suggestions */ }
        }
        return ['count' => count($issues), 'items' => array_values($issues)];
    }

    private function validIsbn(string $isbn): bool
    {
        $s = preg_replace('/[\s-]/', '', $isbn);
        if (preg_match('/^\d{13}$/', $s)) {
            $sum = 0;
            foreach (str_split($s) as $i => $d) { $sum += (int) $d * ($i % 2 ? 3 : 1); }
            return $sum % 10 === 0;
        }
        if (preg_match('/^\d{9}[\dXx]$/', $s)) {
            $sum = 0;
            foreach (str_split($s) as $i => $d) { $sum += (strtoupper($d) === 'X' ? 10 : (int) $d) * (10 - $i); }
            return $sum % 11 === 0;
        }
        return false;
    }

    /* ---------- 6. Overdue follow-up agent (drafts only; a human approves sending) ---------- */

    public function overdueDrafts(): array
    {
        $byStudent = [];
        foreach ($this->loans->overdue() as $l) { $byStudent[$l->student->id][] = $l; }
        $drafts = [];
        foreach (array_slice($byStudent, 0, 10, true) as $loans) {
            /** @var Loan[] $loans */
            $s = $loans[0]->student;
            $items = array_map(fn (Loan $l) => ['title' => $l->book->title, 'due' => $l->dueAt->format('d M Y'), 'days_late' => $l->daysLate()], $loans);
            $maxLate = max(array_column($items, 'days_late'));
            $tone = $maxLate > 14 ? 'firm but polite (this is a repeated delay)' : 'friendly and gentle';
            try {
                $d = $this->llm->json([
                    ['role' => 'system', 'content' => "You write e-mails for the ISET Sfax library. Write a personalised reminder in English, tone: $tone. Mention each overdue title with its due date, ask the reader to return it or contact the desk, and sign as 'The Library Team'. Max 120 words. Reply with JSON only: {\"subject\": string, \"body\": string}"],
                    ['role' => 'user', 'content' => json_encode(['reader' => $s->fullName, 'overdue' => $items], JSON_UNESCAPED_UNICODE)],
                ]);
                $subject = (string) ($d['subject'] ?? ''); $body = (string) ($d['body'] ?? '');
            } catch (\Throwable) { $subject = $body = ''; }
            if (!$subject || !$body) { // graceful fallback when the AI backend is unreachable
                $subject = 'Library reminder: overdue book(s)';
                $body = "Dear {$s->fullName},\n\nOur records show the following item(s) are overdue:\n" . implode("\n", array_map(fn ($i) => "- {$i['title']} (due {$i['due']}, {$i['days_late']} days late)", $items)) . "\n\nPlease return them to the library desk as soon as possible.\n\nThe Library Team";
            }
            $drafts[] = ['studentId' => $s->id, 'name' => $s->fullName, 'email' => $s->email, 'maxDaysLate' => $maxLate, 'books' => array_column($items, 'title'), 'subject' => $subject, 'body' => $body];
        }
        return $drafts;
    }
}
