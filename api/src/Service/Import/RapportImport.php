<?php

declare(strict_types=1);

namespace App\Service\Import;

/**
 * Compteurs et alertes de l'import, affichés en fin de commande.
 *
 * Le rapport est le livrable de l'étape 1 : il doit permettre de voir d'un
 * coup d'œil si la normalisation des responsables a laissé passer quelque
 * chose (§13, critère 8).
 */
final class RapportImport
{
    /** @var array<string, int> */
    private array $compteurs = [];

    /** @var list<string> */
    private array $alertes = [];

    /** @var array<string, int> Noms créés faute de correspondance dans l'annuaire. */
    private array $comptesCrees = [];

    /**
     * Comptes créés depuis un libellé d'un seul mot : l'identité exacte reste
     * à confirmer auprès de la division.
     *
     * @var array<string, int>
     */
    private array $aConfirmer = [];

    public function incrementer(string $cle, int $pas = 1): void
    {
        $this->compteurs[$cle] = ($this->compteurs[$cle] ?? 0) + $pas;
    }

    public function compteur(string $cle): int
    {
        return $this->compteurs[$cle] ?? 0;
    }

    public function alerter(string $message): void
    {
        $this->alertes[] = $message;
    }

    public function signalerCompteCree(string $nom): void
    {
        $this->comptesCrees[$nom] = ($this->comptesCrees[$nom] ?? 0) + 1;
    }

    public function signalerAConfirmer(string $libelle): void
    {
        $this->aConfirmer[$libelle] = ($this->aConfirmer[$libelle] ?? 0) + 1;
    }

    /** @return array<string, int> */
    public function compteurs(): array
    {
        return $this->compteurs;
    }

    /** @return list<string> */
    public function alertes(): array
    {
        return $this->alertes;
    }

    /** @return array<string, int> */
    public function comptesCrees(): array
    {
        arsort($this->comptesCrees);

        return $this->comptesCrees;
    }

    /** @return array<string, int> */
    public function aConfirmer(): array
    {
        arsort($this->aConfirmer);

        return $this->aConfirmer;
    }
}
