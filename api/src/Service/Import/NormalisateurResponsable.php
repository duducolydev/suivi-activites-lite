<?php

declare(strict_types=1);

namespace App\Service\Import;

/**
 * Découpe et normalise la colonne « Responsable » du classeur (§12.4).
 *
 * C'est du texte libre : matricules entre crochets, plusieurs personnes dans
 * une même cellule, variantes orthographiques, sigles de bureau. Cette classe
 * ne fait que de l'analyse de chaîne — aucune dépendance à Doctrine — pour
 * rester testable unitairement.
 */
final class NormalisateurResponsable
{
    /**
     * Variantes rencontrées dans le classeur, mappées vers le nom de
     * l'annuaire. Clés normalisées par NormalisateurNom::cle().
     *
     * @var array<string, string>
     */
    private const ALIAS = [
        // Fautes de frappe et variantes de casse.
        'doudoud coly' => 'Doudou COLY',
        'doudou coly' => 'Doudou COLY',
        'doudou' => 'Doudou COLY',
        'mouhamed mbengue' => 'Mouhammed MBENGUE',
        'papa babacar diop' => 'Pape Babacar DIOP',
        'papa babacar' => 'Pape Babacar DIOP',
        'houleye diallo' => 'Houleymatou DIALLO',
        'houlematou' => 'Houleymatou DIALLO',
        // Prénoms ou noms seuls.
        'badiane' => 'Cheikh Souleymane BADIANE',
        'baye demba' => 'Baye Demba DIACK',
        'abdoul' => 'Abdoul NDIAYE',
        'aminata' => 'Aminata NGOM',
        'moussa' => 'Moussa SOUNG',
        'massogui' => 'Massogui CISSE',
        'moustapha' => 'Moustapha DIOP',
        'ndeye anta' => 'Ndeye Anta GUEYE',
        'dame savare' => 'Dame SAVARE',
        'assietou diagne' => 'Assiétou DIAGNE',
        'astou cisse' => 'Astou CISSE',
        'abdou sarr' => 'Abdou SARR',
        'abdou deme' => 'Abdou DEME',
        'mamadou ka' => 'Mamadou KA',
        'bourama mane' => 'Bourama MANE',
        'moustapha diop' => 'Moustapha DIOP',
    ];

    /**
     * Sigles de bureau : ce ne sont pas des personnes. Ils sont reportés en
     * observation et l'activité reste sans responsable.
     *
     * @var list<string>
     */
    private const SIGLES_UNITES = ['bari', 'btde', 'bdsi', 'rssi', 'dsid', 'dagrh', 'blmm'];

    /** Mentions qui ne désignent personne. */
    private const BRUIT = ['responsable', 'a definir', 'neant', 'na'];

    /**
     * @return array{personnes: list<string>, unites: list<string>, matricules: array<string, string>}
     */
    public function analyser(?string $cellule): array
    {
        $texte = trim((string) $cellule);

        if ('' === $texte) {
            return ['personnes' => [], 'unites' => [], 'matricules' => []];
        }

        $matricules = [];
        $personnes = [];
        $unites = [];

        foreach ($this->decouper($texte) as $fragment) {
            $matricule = $this->extraireMatricule($fragment);
            $libelle = trim(preg_replace('/\[[^\]]*\]/', ' ', $fragment) ?? '');
            $libelle = trim((string) preg_replace('/\s+/', ' ', $libelle), " \t.;:-");

            if ('' === $libelle) {
                continue;
            }

            $cle = NormalisateurNom::cle($libelle);

            if ('' === $cle || \in_array($cle, self::BRUIT, true)) {
                continue;
            }

            if (\in_array($cle, self::SIGLES_UNITES, true)) {
                $unites[] = mb_strtoupper($libelle);

                continue;
            }

            $canonique = self::ALIAS[$cle] ?? $libelle;
            $personnes[] = $canonique;

            if (null !== $matricule) {
                $matricules[$canonique] = $matricule;
            }
        }

        return [
            'personnes' => array_values(array_unique($personnes)),
            'unites' => array_values(array_unique($unites)),
            'matricules' => $matricules,
        ];
    }

    /**
     * Applique l'alias à un libellé déjà isolé. Utilisé aussi pour les noms
     * venant de l'annuaire JSON.
     */
    public function canoniser(string $libelle): string
    {
        return self::ALIAS[NormalisateurNom::cle($libelle)] ?? $libelle;
    }

    /**
     * Séparateurs : / & , parenthèses, « et », et le tiret entouré d'espaces.
     * Le tiret collé est conservé (« Aliou B NGOM » n'en a pas, mais des noms
     * composés pourraient).
     *
     * @return list<string>
     */
    private function decouper(string $texte): array
    {
        $fragments = preg_split(
            '~\s*(?:/|&|,|\(|\)|\s-\s|\s+et\s+)\s*~ui',
            $texte,
            -1,
            \PREG_SPLIT_NO_EMPTY,
        );

        return array_values(array_map('trim', $fragments ?: []));
    }

    private function extraireMatricule(string $fragment): ?string
    {
        if (1 !== preg_match('/\[([^\]]+)\]/', $fragment, $correspondance)) {
            return null;
        }

        $matricule = trim($correspondance[1]);

        return '' === $matricule ? null : $matricule;
    }
}
