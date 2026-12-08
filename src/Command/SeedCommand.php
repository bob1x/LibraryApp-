<?php
namespace App\Command;

use App\Entity\{Author, Book, Category, Loan, Publisher, Reservation, User};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:seed', description: 'Load demo data')]
class SeedCommand extends Command
{
    public function __construct(private EntityManagerInterface $em, private UserPasswordHasherInterface $hasher) { parent::__construct(); }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($this->em->getRepository(User::class)->count([]) > 0) { $output->writeln('Database already seeded.'); return Command::SUCCESS; }

        $mkUser = function (string $email, string $name, string $pw, array $roles, ?string $num = null) {
            $u = new User(); $u->email = $email; $u->fullName = $name; $u->roles = $roles; $u->studentNumber = $num;
            $u->password = $this->hasher->hashPassword($u, $pw);
            $this->em->persist($u);
            return $u;
        };
        $mkUser('agent@library.test', 'Salma Ben Ali', 'agent123', ['ROLE_AGENT']);
        $students = [
            $mkUser('student@library.test', 'Youssef Trabelsi', 'student123', [], 'ST-2026-001'),
            $mkUser('amira@library.test', 'Amira Gharbi', 'student123', [], 'ST-2026-002'),
            $mkUser('karim@library.test', 'Karim Mansouri', 'student123', [], 'ST-2026-003'),
            $mkUser('nour@library.test', 'Nour Chaabane', 'student123', [], 'ST-2026-004'),
        ];

        $cats = [];
        foreach (['Computer Science' => 'Programming, systems and software engineering', 'Mathematics' => 'Algebra, analysis, statistics', 'Literature' => 'Novels, poetry and essays', 'History' => 'World and regional history', 'Science' => 'Physics, biology, chemistry', 'Business' => 'Management, economics, entrepreneurship', 'Arts & Design' => 'Visual arts, design, architecture', 'Philosophy' => 'Ethics, logic, thought'] as $n => $d) {
            $c = new Category(); $c->name = $n; $c->description = $d; $this->em->persist($c); $cats[$n] = $c;
        }
        $pubs = [];
        foreach (['O\'Reilly Media' => 'USA', 'Pearson' => 'UK', 'Gallimard' => 'France', 'Dar Sahar' => 'Tunisia', 'Springer' => 'Germany', 'Penguin Books' => 'UK'] as $n => $country) {
            $p = new Publisher(); $p->name = $n; $p->country = $country; $this->em->persist($p); $pubs[$n] = $p;
        }
        $auth = [];
        foreach (['Robert C. Martin', 'Martin Fowler', 'Andrew Hunt', 'Donald Knuth', 'Gilbert Strang', 'Albert Camus', 'Naguib Mahfouz', 'Victor Hugo', 'Yuval Noah Harari', 'Carl Sagan', 'Stephen Hawking', 'Peter Drucker', 'Don Norman', 'Marcus Aurelius', 'Tahar Ben Jelloun', 'Antoine de Saint-Exupéry'] as $n) {
            $a = new Author(); $a->fullName = $n; $this->em->persist($a); $auth[$n] = $a;
        }

        $books = [
            ['Clean Code', '9780132350884', 2008, 'Computer Science', 'Pearson', ['Robert C. Martin'], 'A handbook of agile software craftsmanship: naming, functions, formatting, error handling and refactoring.'],
            ['Refactoring', '9780134757599', 2018, 'Computer Science', 'Pearson', ['Martin Fowler'], 'Improving the design of existing code with a catalogue of safe, incremental transformations.'],
            ['The Pragmatic Programmer', '9780135957059', 2019, 'Computer Science', 'Pearson', ['Andrew Hunt'], 'Journey to mastery: practical tips on tooling, estimating, debugging and career growth for developers.'],
            ['The Art of Computer Programming, Vol. 1', '9780201896831', 1997, 'Computer Science', 'Pearson', ['Donald Knuth'], 'Fundamental algorithms and mathematical foundations of computing.'],
            ['Clean Architecture', '9780134494166', 2017, 'Computer Science', 'Pearson', ['Robert C. Martin'], 'A craftsman\'s guide to software structure and design, boundaries and dependency rules.'],
            ['Introduction to Linear Algebra', '9780980232776', 2016, 'Mathematics', 'Springer', ['Gilbert Strang'], 'Vector spaces, matrices, eigenvalues and applications explained with geometric intuition.'],
            ['The Stranger', '9780679720201', 1989, 'Literature', 'Gallimard', ['Albert Camus'], 'A short, haunting novel about indifference, absurdity and a killing on an Algerian beach.'],
            ['The Plague', '9780679720218', 1991, 'Literature', 'Gallimard', ['Albert Camus'], 'An epidemic seals off the city of Oran and tests solidarity, courage and meaning.'],
            ['Les Misérables', '9780451419439', 2013, 'Literature', 'Penguin Books', ['Victor Hugo'], 'Epic novel of redemption, injustice and love in nineteenth-century France.'],
            ['Cairo Trilogy: Palace Walk', '9780385264662', 1990, 'Literature', 'Dar Sahar', ['Naguib Mahfouz'], 'A family saga set in Cairo during the 1919 revolution.'],
            ['The Sand Child', '9780156795654', 1987, 'Literature', 'Gallimard', ['Tahar Ben Jelloun'], 'A Moroccan girl raised as a boy: identity, tradition and storytelling.'],
            ['The Little Prince', '9780156012195', 2000, 'Literature', 'Gallimard', ['Antoine de Saint-Exupéry'], 'A pilot meets a young prince from another planet; a fable about friendship and what matters.'],
            ['Sapiens', '9780062316110', 2015, 'History', 'Penguin Books', ['Yuval Noah Harari'], 'A brief history of humankind from the cognitive revolution to the present.'],
            ['Homo Deus', '9780062464316', 2017, 'History', 'Penguin Books', ['Yuval Noah Harari'], 'A look at humanity\'s future: technology, data and the quest for immortality.'],
            ['Cosmos', '9780345539434', 2013, 'Science', 'Penguin Books', ['Carl Sagan'], 'A personal voyage through the universe and the history of scientific discovery.'],
            ['A Brief History of Time', '9780553380163', 1998, 'Science', 'Springer', ['Stephen Hawking'], 'Black holes, the Big Bang and the nature of time explained for the general reader.'],
            ['The Effective Executive', '9780060833459', 2006, 'Business', 'Pearson', ['Peter Drucker'], 'What makes managers effective: time, contribution, strengths, decisions.'],
            ['Management Challenges for the 21st Century', '9780887309991', 2001, 'Business', 'Pearson', ['Peter Drucker'], 'Knowledge workers, productivity and the changing shape of organisations.'],
            ['The Design of Everyday Things', '9780465050659', 2013, 'Arts & Design', 'Penguin Books', ['Don Norman'], 'Why products succeed or fail: affordances, feedback and human-centred design.'],
            ['Meditations', '9780812968255', 2002, 'Philosophy', 'Penguin Books', ['Marcus Aurelius'], 'Private notes of a Roman emperor on discipline, duty and inner calm.'],
            ['Patterns of Enterprise Application Architecture', '9780321127426', 2002, 'Computer Science', 'Pearson', ['Martin Fowler'], 'Catalogue of patterns for building layered enterprise applications.'],
            ['Cosmos & Culture (draft record)', null, null, 'Science', 'Springer', [], null],
        ];
        $bookObjs = [];
        foreach ($books as [$t, $isbn, $year, $cat, $pub, $as, $sum]) {
            $b = new Book(); $b->title = $t; $b->isbn = $isbn; $b->publicationYear = $year; $b->category = $cats[$cat]; $b->publisher = $pubs[$pub]; $b->summary = $sum;
            foreach ($as as $an) { $b->authors->add($auth[$an]); }
            $this->em->persist($b); $bookObjs[$t] = $b;
        }

        $now = new \DateTimeImmutable();
        $mkLoan = function (string $title, User $s, string $borrowed, ?string $returned) use ($bookObjs) {
            $l = new Loan(); $l->book = $bookObjs[$title]; $l->student = $s;
            $l->borrowedAt = new \DateTimeImmutable($borrowed); $l->dueAt = $l->borrowedAt->modify('+14 days');
            $l->returnedAt = $returned ? new \DateTimeImmutable($returned) : null;
            $l->book->status = $returned ? Book::AVAILABLE : Book::BORROWED;
            $this->em->persist($l);
        };
        // History + currently overdue loans (to demo the follow-up agent)
        $mkLoan('Clean Code', $students[1], '-60 days', '-48 days');
        $mkLoan('Sapiens', $students[2], '-40 days', '-30 days');
        $mkLoan('Clean Code', $students[2], '-25 days', '-14 days');
        $mkLoan('The Stranger', $students[0], '-22 days', '-10 days');
        $mkLoan('Refactoring', $students[1], '-30 days', null);          // overdue
        $mkLoan('The Plague', $students[2], '-21 days', null);           // overdue
        $mkLoan('The Pragmatic Programmer', $students[3], '-5 days', null);
        $mkLoan('Cosmos', $students[3], '-18 days', null);               // overdue

        $r = new Reservation(); $r->book = $bookObjs['Meditations']; $r->student = $students[0];
        $r->book->status = Book::RESERVED; $this->em->persist($r);

        $this->em->flush();
        $output->writeln('<info>Seeded.</info> Agent: agent@library.test / agent123 — Student: student@library.test / student123');
        return Command::SUCCESS;
    }
}
