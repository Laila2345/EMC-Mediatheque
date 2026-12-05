<?php

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Affiche les codes de statut stockés en base (EN_COURS, NOTIFIEE…) sous forme
 * de pastilles lisibles et cohérentes dans toute l'application.
 */
class StatusExtension extends AbstractExtension
{
    /** @var array<string, array{0: string, 1: string}> code => [libellé, ton] */
    private const STATUSES = [
        // Emprunts
        'EN_COURS' => ['En cours', 'ok'],
        'EN_RETARD' => ['En retard', 'danger'],
        'RETOURNE' => ['Rendu', 'neutral'],
        // Réservations
        'EN_ATTENTE' => ['En attente', 'warning'],
        'NOTIFIEE' => ['À retirer', 'info'],
        'HONOREE' => ['Retirée', 'ok'],
        'ANNULEE' => ['Annulée', 'neutral'],
        'EXPIREE' => ['Expirée', 'neutral'],
        // Amendes
        'IMPAYEE' => ['À régler', 'danger'],
        'PAYEE' => ['Réglée', 'ok'],
        // Exemplaires
        'DISPONIBLE' => ['Disponible', 'ok'],
        'LOUE' => ['Emprunté', 'info'],
        'PERDU' => ['Perdu', 'danger'],
        'ENDOMMAGE' => ['Abîmé', 'warning'],
        'EN_TRANSIT' => ['En transit', 'info'],
        // Transferts
        'DEMANDE' => ['Demandé', 'warning'],
        'RECU' => ['Reçu', 'ok'],
        'ANNULE' => ['Annulé', 'neutral'],
        // Abonnements
        'ACTIVE' => ['Actif', 'ok'],
        'EXPIRE' => ['Expiré', 'neutral'],
        'SUSPENDU' => ['Suspendu', 'warning'],
    ];

    public function getFilters(): array
    {
        return [
            new TwigFilter('status_label', $this->label(...)),
            new TwigFilter('status_badge', $this->badge(...), ['is_safe' => ['html']]),
        ];
    }

    public function label(?string $code): string
    {
        if ($code === null || $code === '') {
            return '—';
        }

        return self::STATUSES[$code][0] ?? ucfirst(strtolower(str_replace('_', ' ', $code)));
    }

    public function badge(?string $code): string
    {
        $tone = self::STATUSES[$code ?? ''][1] ?? 'neutral';

        return sprintf(
            '<span class="status status-%s">%s</span>',
            $tone,
            htmlspecialchars($this->label($code), ENT_QUOTES)
        );
    }
}
