<?php

declare(strict_types=1);

namespace App\Service\Import;

/**
 * Une ligne d'activité lue dans le classeur, déjà nettoyée mais pas encore
 * rapprochée de la base.
 */
final readonly class LigneBilan
{
    public function __construct(
        public string $source,
        public int $numeroLigne,
        public string $projet,
        public string $intitule,
        public ?\DateTimeImmutable $dateDebut,
        public ?\DateTimeImmutable $dateFin,
        public ?\DateTimeImmutable $echeance,
        public ?string $statutBrut,
        public ?string $responsableBrut,
        public ?string $observations,
    ) {
    }
}
