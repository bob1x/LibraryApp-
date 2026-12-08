<?php
namespace App\Command;

use App\Entity\{Book, Loan, User};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:demo:late', description: 'Create a demo loan that is late (--days=5) or due soon (--days=-1)')]
class DemoLateLoanCommand extends Command
{
    public function __construct(private EntityManagerInterface $em, private UserPasswordHasherInterface $hasher) { parent::__construct(); }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'Member e-mail (created if missing, password student123)')
            ->addOption('days', null, InputOption::VALUE_REQUIRED, 'Days late (negative = due in N days)', '5');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = (string) $input->getArgument('email');
        $days = (int) $input->getOption('days');

        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        if (!$user) {
            $user = new User();
            $user->email = $email;
            $user->fullName = ucfirst(strtok($email, '@'));
            $user->password = $this->hasher->hashPassword($user, 'student123');
            $this->em->persist($user);
            $io->note("Member created: $email (password student123)");
        }
        if ($user->isAgent()) { $io->error('This e-mail belongs to a librarian.'); return Command::FAILURE; }

        $book = $this->em->getRepository(Book::class)->findOneBy(['status' => Book::AVAILABLE]);
        if (!$book) { $io->error('No available book.'); return Command::FAILURE; }

        $loan = new Loan();
        $loan->book = $book;
        $loan->student = $user;
        $loan->dueAt = (new \DateTimeImmutable())->setTime(18, 0)->modify(sprintf('%+d days', -$days));
        $loan->borrowedAt = $loan->dueAt->modify('-14 days');
        $book->status = Book::BORROWED;
        $this->em->persist($loan);
        $this->em->flush();

        $io->success(sprintf('Loan #%d: "%s" for %s, due %s (%s).', $loan->id, $book->title, $email, $loan->dueAt->format('d M Y'),
            $days > 0 ? "$days day(s) late" : ($days === 0 ? 'today' : 'in ' . -$days . ' day(s)')));
        $io->writeln('Then run: php bin/console app:agent:run --loan=' . $loan->id);
        return Command::SUCCESS;
    }
}
