<?php
namespace App\Service\Ai;

use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

class ReminderMailer
{
    public function __construct(private MailerInterface $mailer, private string $fromAddress) {}

    public function send(string $to, string $subject, string $body): void
    {
        $this->mailer->send((new Email())->from($this->fromAddress)->to($to)->subject($subject)->text($body));
    }
}
