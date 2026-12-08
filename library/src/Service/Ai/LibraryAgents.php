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
        // The catalogue is small: give the model every book so it can match on meaning, not just keywords.
        $all = $this->em->getRepository(Book::class)->findBy([], ['title' => 'ASC']);
        $candidates = count($all) <= 150 ? $all : $this->retrieve($request, 40);
        $byId = [];
        foreach ($candidates as $b) { $byId[$b->id] = $b; }

        try {
            $data = $this->llm->json([
                ['role' => 'system', 'content' => "You are an expert university librarian. A reader describes what they want to read. Choose the 1 to 4 books from the CATALOGUE that best match the request — by topic, genre, level, length or mood, not only by shared words. Rank them best first. Prefer available books; if a great match is reserved or borrowed, still include it and say so. If nothing in the catalogue really fits, return an empty list and explain kindly in the intro, suggesting the closest topic we do have.\nWrite in the reader's language. Each reason: one or two concrete sentences linking the book to the request.\nReply with JSON only: {\"intro\": string, \"recommendations\": [{\"id\": number, \"reason\": string}]}"],
                ['role' => 'user', 'content' => "Reader request: $request\n\nCATALOGUE:\n" . json_encode(array_map(fn ($b) => $this->card($b, true), $candidates), JSON_UNESCAPED_UNICODE)],
            ]);
        } catch (\Throwable $e) {
            // AI unavailable or unusable answer: fall back to keyword search so the reader still gets results.
            $hits = $this->retrieve($request, 4);
            return ['intro' => 'The AI is unavailable right now, so here are the closest matches by keyword.', 'items' => array_map(fn (Book $b) => $this->item($b, 'Matches words from your request.'), $hits), 'fallback' => true];
        }

        $items = [];
        foreach ($data['recommendations'] ?? [] as $r) {
            $b = $byId[(int) ($r['id'] ?? 0)] ?? null;
            if ($b && !isset($items[$b->id])) { $items[$b->id] = $this->item($b, (string) ($r['reason'] ?? '')); }
        }
        return ['intro' => (string) ($data['intro'] ?? ''), 'items' => array_values($items)];
    }

    private function item(Book $b, string $reason): array
    {
        return ['id' => $b->id, 'title' => $b->title, 'authors' => $b->authorNames(), 'category' => (string) $b->category, 'year' => $b->publicationYear, 'status' => $b->status, 'reason' => $reason];
    }

    /* ---------- 2. Reader questions: see AppAssistant (role-based, shared with the chat bubble) ---------- */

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
}
