<?php

namespace App\Service;

use App\Entity\Reservation;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Prévient l'adhérent par email quand un exemplaire est mis de côté pour lui.
 * Un échec d'envoi est journalisé mais ne bloque jamais la circulation :
 * la réservation reste visible dans « Mon espace ».
 */
class ReservationNotifier
{
    public const FROM_ADDRESS = 'no-reply@mediatheque.local';
    public const FROM_NAME = 'Réseau des Médiathèques';

    public function __construct(
        private MailerInterface $mailer,
        private LoggerInterface $logger,
    ) {
    }

    public function notifyAvailable(Reservation $reservation): bool
    {
        $member = $reservation->getMember();
        $user = $member?->getUser();

        if ($user === null || $user->getEmail() === null) {
            $this->logger->info('Réservation {id} : aucun email pour prévenir l\'adhérent.', [
                'id' => $reservation->getId(),
            ]);

            return false;
        }

        $title = $reservation->getEdition()?->getWork()?->getTitle() ?? 'votre document';
        $site = $reservation->getPickupSite()?->getName() ?? 'votre médiathèque';
        $until = $reservation->getExpiresAt()?->format('d/m/Y à H:i') ?? 'dans 48 heures';
        $name = trim(($member->getFirstName() ?? '') . ' ' . ($member->getLastName() ?? ''));

        $text = sprintf(
            "Bonjour %s,\n\nBonne nouvelle : « %s » est disponible.\n"
            . "Un exemplaire vous attend à %s jusqu'au %s.\n"
            . "Passé ce délai, il sera proposé à l'adhérent suivant.\n\n"
            . "À bientôt,\n%s",
            $name,
            $title,
            $site,
            $until,
            self::FROM_NAME
        );

        $email = (new Email())
            ->from(new Address(self::FROM_ADDRESS, self::FROM_NAME))
            ->to($user->getEmail())
            ->subject('Votre réservation est disponible : ' . $title)
            ->text($text)
            ->html(nl2br(htmlspecialchars($text, ENT_QUOTES)));

        try {
            $this->mailer->send($email);

            return true;
        } catch (\Throwable $exception) {
            $this->logger->warning('Envoi de l\'email de réservation impossible : {message}', [
                'message' => $exception->getMessage(),
            ]);

            return false;
        }
    }
}
