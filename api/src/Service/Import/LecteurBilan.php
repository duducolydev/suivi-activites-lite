<?php

declare(strict_types=1);

namespace App\Service\Import;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as DateExcel;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Lecture de « Bilan_Activités_DI_13Nov_2026.xlsx » (§12.1 et §12.2).
 *
 * Les deux feuilles n'ont pas la même structure : S2 porte le projet en
 * colonne A fusionnée et une colonne Échéance, S1 est une liste plate dont la
 * colonne A n'est qu'un numéro d'ordre.
 */
final class LecteurBilan
{
    public const SOURCE_S2 = 'S2 2026';
    public const SOURCE_S1 = 'S1 2026';

    /** Projet de rattachement des lignes de S1, qui n'a pas de colonne Projet. */
    public const PROJET_S1 = 'S1 2026';

    /**
     * @return list<LigneBilan>
     */
    public function lireFeuilleS2(string $chemin, RapportImport $rapport): array
    {
        $feuille = $this->ouvrir($chemin, 'Bilan DI 2026 S2');
        $lignes = [];
        $projetCourant = '';

        foreach ($this->plageDonnees($feuille, premiereLigne: 2) as $numero) {
            // La colonne A n'est renseignée que sur la première ligne de
            // chaque plage fusionnée : on propage vers le bas.
            $projetLu = $this->texte($feuille, 'A', $numero);

            if ('' !== $projetLu) {
                $projetCourant = $projetLu;
            }

            $intitule = $this->texte($feuille, 'B', $numero);

            if ('' === $intitule) {
                // Ligne 151 : bannière « ENQUÊTES ET AUTRES ACTIVITES EN COURS ».
                $rapport->incrementer('lignes_ignorees');
                $rapport->alerter(\sprintf(
                    'S2 ligne %d ignorée (aucun libellé) : « %s ».',
                    $numero,
                    '' === $projetLu ? '(vide)' : $projetLu,
                ));

                continue;
            }

            if ('' === $projetCourant) {
                $rapport->alerter(\sprintf('S2 ligne %d : aucun projet déterminé.', $numero));

                continue;
            }

            $lignes[] = new LigneBilan(
                source: self::SOURCE_S2,
                numeroLigne: $numero,
                projet: $projetCourant,
                intitule: $intitule,
                dateDebut: $this->date($feuille, 'C', $numero, $rapport, 'S2', $numero),
                dateFin: $this->date($feuille, 'D', $numero, $rapport, 'S2', $numero),
                echeance: $this->date($feuille, 'G', $numero, $rapport, 'S2', $numero),
                statutBrut: $this->texte($feuille, 'F', $numero) ?: null,
                responsableBrut: $this->texte($feuille, 'E', $numero) ?: null,
                observations: $this->texte($feuille, 'H', $numero) ?: null,
            );
        }

        return $lignes;
    }

    /**
     * @return list<LigneBilan>
     */
    public function lireFeuilleS1(string $chemin, RapportImport $rapport): array
    {
        $feuille = $this->ouvrir($chemin, 'Bilan DI 2026 S1');
        $lignes = [];

        // Ligne 1 : titre fusionné. Ligne 2 : en-têtes. Données à partir de 3.
        foreach ($this->plageDonnees($feuille, premiereLigne: 3) as $numero) {
            $intitule = $this->texte($feuille, 'B', $numero);

            if ('' === $intitule) {
                $rapport->incrementer('lignes_ignorees');

                continue;
            }

            $lignes[] = new LigneBilan(
                source: self::SOURCE_S1,
                numeroLigne: $numero,
                projet: self::PROJET_S1,
                intitule: $intitule,
                dateDebut: $this->date($feuille, 'C', $numero, $rapport, 'S1', $numero),
                dateFin: $this->date($feuille, 'D', $numero, $rapport, 'S1', $numero),
                // S1 n'a pas de colonne Échéance.
                echeance: null,
                statutBrut: $this->texte($feuille, 'F', $numero) ?: null,
                responsableBrut: $this->texte($feuille, 'E', $numero) ?: null,
                observations: $this->texte($feuille, 'G', $numero) ?: null,
            );
        }

        return $lignes;
    }

    private function ouvrir(string $chemin, string $nomFeuille): Worksheet
    {
        if (!is_file($chemin)) {
            throw new \RuntimeException(\sprintf('Classeur introuvable : %s', $chemin));
        }

        $lecteur = IOFactory::createReaderForFile($chemin);
        $lecteur->setReadDataOnly(true);
        $lecteur->setLoadSheetsOnly([$nomFeuille]);
        $classeur = $lecteur->load($chemin);

        $feuille = $classeur->getSheetByName($nomFeuille);

        if (null === $feuille) {
            throw new \RuntimeException(\sprintf('Feuille « %s » absente du classeur.', $nomFeuille));
        }

        return $feuille;
    }

    /** @return iterable<int> */
    private function plageDonnees(Worksheet $feuille, int $premiereLigne): iterable
    {
        $derniere = $feuille->getHighestDataRow();

        for ($numero = $premiereLigne; $numero <= $derniere; ++$numero) {
            yield $numero;
        }
    }

    private function texte(Worksheet $feuille, string $colonne, int $ligne): string
    {
        $valeur = $feuille->getCell($colonne.$ligne)->getValue();

        if (null === $valeur) {
            return '';
        }

        if ($valeur instanceof \Stringable || \is_scalar($valeur)) {
            // Les libellés contiennent des retours à la ligne et des puces :
            // on les conserve tels quels (§12.6), on ne retire que les blancs
            // de bord.
            return trim((string) $valeur);
        }

        return '';
    }

    private function date(
        Worksheet $feuille,
        string $colonne,
        int $ligne,
        RapportImport $rapport,
        string $feuilleNom,
        int $numeroLigne,
    ): ?\DateTimeImmutable {
        $cellule = $feuille->getCell($colonne.$ligne);
        $valeur = $cellule->getValue();

        if (null === $valeur || '' === $valeur) {
            return null;
        }

        if (is_numeric($valeur)) {
            try {
                $date = DateExcel::excelToDateTimeObject((float) $valeur);

                return \DateTimeImmutable::createFromInterface($date)->setTime(0, 0);
            } catch (\Throwable) {
                // Tombe dans le signalement ci-dessous.
            }
        }

        if (\is_string($valeur)) {
            $texte = trim($valeur);

            foreach (['Y-m-d', 'd/m/Y', 'Y-m-d H:i:s'] as $format) {
                $date = \DateTimeImmutable::createFromFormat($format, $texte);

                if (false !== $date) {
                    return $date->setTime(0, 0);
                }
            }
        }

        // La ligne « Enquete peche » porte « ????? » en date de fin (§12.1).
        $rapport->incrementer('dates_illisibles');
        $rapport->alerter(\sprintf(
            '%s ligne %d, colonne %s : date illisible « %s », importée à NULL.',
            $feuilleNom,
            $numeroLigne,
            $colonne,
            mb_substr((string) (\is_scalar($valeur) ? $valeur : '?'), 0, 20),
        ));

        return null;
    }
}
