<?php
namespace App\Service\Agent;

use App\Entity\Loan;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;

class ReminderMailer
{
    public function __construct(private MailerInterface $mailer, private string $fromAddress, private string $mailerDsn) {}

    public function hasServer(): bool
    {
        return $this->mailerDsn !== '' && !str_starts_with($this->mailerDsn, 'null://');
    }

    public function sendReminder(Loan $loan, string $subject, string $message, string $level, int $daysLate, string $due): void
    {
        $email = (new TemplatedEmail())
            ->from($this->fromAddress)
            ->to($loan->student->email)
            ->subject($subject)
            ->htmlTemplate('emails/reminder.html.twig')
            ->textTemplate('emails/reminder.txt.twig')
            ->context(['loan' => $loan, 'message' => $message, 'level' => $level, 'daysLate' => $daysLate, 'due' => $due]);
        $this->mailer->send($email);
    }
}
