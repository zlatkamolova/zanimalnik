<?php

namespace App\Errand;

use App\Entity\ErrandAnswer;
use App\Entity\User;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Tells the administrators by e-mail that a note of "Заръка" waits to be approved.
 * A note is not handed on before that, so without the e-mail the exchange would stop unnoticed.
 */
final class ErrandNotifier
{
    public function __construct(
        private readonly Connection $connection,
        private readonly MailerInterface $mailer,
        private readonly UrlGeneratorInterface $urls,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(MAILER_FROM)%')] private readonly string $from,
    ) {
    }

    /** Never stops the visitor: a failed e-mail is only logged, the note is in the admin list anyway. */
    public function waitsForApproval(ErrandAnswer $answer): void
    {
        $admins = $this->connection->fetchFirstColumn('SELECT email FROM users WHERE roles LIKE ?', ['%"'.User::ROLE_ADMIN.'"%']);
        if (!$admins) {
            return;
        }

        $message = (new TemplatedEmail())
            ->locale('bg')
            ->from(new Address($this->from, 'Занималник'))
            ->to(...$admins)
            ->subject('Заръка: бележка чака одобрение')
            ->textTemplate('email/errand_waiting.txt.twig')
            ->htmlTemplate('email/errand_waiting.html.twig')
            ->context([
                'answer' => $answer,
                'url' => $this->urls->generate('admin_errands_index', ['show' => 'pending'], UrlGeneratorInterface::ABSOLUTE_URL),
            ]);

        try {
            $this->mailer->send($message);
        } catch (TransportExceptionInterface $e) {
            $this->logger->error('Errand approval e-mail could not be sent: {message}', ['message' => $e->getMessage()]);
        }
    }
}
