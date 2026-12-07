<?php

declare(strict_types=1);

namespace App\Service\Import;

/**
 * Découpage nom / prénom et fabrication des e-mails placeholder (§12.5).
 *
 * L'annuaire ne donne qu'un champ complet (« Abdou DEME »). Règle retenue :
 * les mots entièrement en majuscules forment le nom de famille, le reste le
 * prénom. Pour les entrées sans majuscules (« Maimouna Dia »), le dernier mot
 * est le nom.
 */
final class NormalisateurNom
{
    public const DOMAINE_EMAIL = 'ansd.sn';

    /** Clé de comparaison : sans accents, sans casse, sans ponctuation. */
    public static function cle(string $valeur): string
    {
        $sansAccents = self::retirerAccents($valeur);
        $lettres = preg_replace('/[^a-zA-Z ]+/', ' ', $sansAccents) ?? '';

        return trim((string) preg_replace('/\s+/', ' ', mb_strtolower($lettres)));
    }

    public static function retirerAccents(string $valeur): string
    {
        $translittere = transliterator_transliterate('Any-Latin; Latin-ASCII', $valeur);

        if (\is_string($translittere)) {
            return $translittere;
        }

        // Repli si l'extension intl n'expose pas le translittérateur.
        return (string) iconv('UTF-8', 'ASCII//TRANSLIT', $valeur);
    }

    /**
     * @return array{prenom: string, nom: string}
     */
    public static function decouper(string $nomComplet): array
    {
        $mots = preg_split('/\s+/', trim($nomComplet), -1, \PREG_SPLIT_NO_EMPTY) ?: [];

        if ([] === $mots) {
            return ['prenom' => '', 'nom' => ''];
        }

        if (1 === \count($mots)) {
            return ['prenom' => '', 'nom' => $mots[0]];
        }

        $majuscules = array_values(array_filter($mots, self::estToutEnMajuscules(...)));
        $minuscules = array_values(array_filter($mots, static fn (string $m): bool => !self::estToutEnMajuscules($m)));

        // Cas courant : « Cheikh Souleymane BADIANE ».
        if ([] !== $majuscules && [] !== $minuscules) {
            return [
                'prenom' => implode(' ', $minuscules),
                'nom' => implode(' ', $majuscules),
            ];
        }

        // Aucune majuscule (« Maimouna Dia ») ou tout en majuscules
        // (« PAPA BABACAR DIOP ») : le dernier mot fait office de nom.
        $nom = array_pop($mots);

        return ['prenom' => implode(' ', $mots), 'nom' => (string) $nom];
    }

    private static function estToutEnMajuscules(string $mot): bool
    {
        $lettres = preg_replace('/[^\p{L}]/u', '', $mot) ?? '';

        if (mb_strlen($lettres) < 2) {
            return false;
        }

        return mb_strtoupper($lettres) === $lettres;
    }

    /**
     * E-mail placeholder `prenom.nom@ansd.sn`. Tous les comptes importés sont
     * marqués « à vérifier » : ces adresses sont des hypothèses.
     */
    public static function email(string $prenom, string $nom): string
    {
        $parties = array_values(array_filter([
            self::slug($prenom),
            self::slug($nom),
        ], static fn (string $p): bool => '' !== $p));

        $locale = [] === $parties ? 'agent' : implode('.', $parties);

        return $locale.'@'.self::DOMAINE_EMAIL;
    }

    private static function slug(string $valeur): string
    {
        $sansAccents = mb_strtolower(self::retirerAccents($valeur));
        $tirets = preg_replace('/[^a-z0-9]+/', '-', $sansAccents) ?? '';

        return trim($tirets, '-');
    }
}
