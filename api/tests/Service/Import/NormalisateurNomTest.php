<?php

declare(strict_types=1);

namespace App\Tests\Service\Import;

use App\Service\Import\NormalisateurNom;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NormalisateurNomTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function fournirNoms(): iterable
    {
        // Cas courant : le nom de famille est en majuscules.
        yield 'un prénom, un nom' => ['Abdou DEME', 'Abdou', 'DEME'];
        yield 'deux prénoms' => ['Cheikh Souleymane BADIANE', 'Cheikh Souleymane', 'BADIANE'];
        yield 'prénom composé' => ['Ndeye Anta GUEYE', 'Ndeye Anta', 'GUEYE'];
        yield 'nom accentué' => ['Assiétou DIAGNE', 'Assiétou', 'DIAGNE'];
        yield 'prénom accentué' => ['Fodé DIEDHIOU', 'Fodé', 'DIEDHIOU'];

        // Aucune majuscule : le dernier mot fait office de nom.
        yield 'sans majuscules' => ['Maimouna Dia', 'Maimouna', 'Dia'];
        yield 'trois mots sans majuscules' => ['Jean Paul Moussa', 'Jean Paul', 'Moussa'];

        // Tout en majuscules : le dernier mot fait office de nom.
        yield 'tout en majuscules' => ['PAPA BABACAR DIOP', 'PAPA BABACAR', 'DIOP'];

        // Un seul mot : pas de prénom.
        yield 'un seul mot' => ['Abdourahmane', '', 'Abdourahmane'];

        // Initiale au milieu : traitée comme un prénom, pas comme un nom.
        yield 'initiale' => ['Aliou B NGOM', 'Aliou B', 'NGOM'];
    }

    #[DataProvider('fournirNoms')]
    public function testDecoupeNomEtPrenom(string $complet, string $prenom, string $nom): void
    {
        $resultat = NormalisateurNom::decouper($complet);

        self::assertSame($prenom, $resultat['prenom'], 'prénom');
        self::assertSame($nom, $resultat['nom'], 'nom');
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function fournirEmails(): iterable
    {
        yield 'simple' => ['Abdou', 'DEME', 'abdou.deme@ansd.sn'];
        yield 'accents retirés' => ['Assiétou', 'DIAGNE', 'assietou.diagne@ansd.sn'];
        yield 'prénom composé' => ['Cheikh Souleymane', 'BADIANE', 'cheikh-souleymane.badiane@ansd.sn'];
        yield 'sans prénom' => ['', 'Abdourahmane', 'abdourahmane@ansd.sn'];
    }

    #[DataProvider('fournirEmails')]
    public function testFabriqueEmailPlaceholder(string $prenom, string $nom, string $attendu): void
    {
        self::assertSame($attendu, NormalisateurNom::email($prenom, $nom));
    }

    /**
     * La clé de comparaison doit rapprocher les variantes d'orthographe
     * rencontrées dans les fiches successives.
     */
    public function testCleIgnoreAccentsCasseEtPonctuation(): void
    {
        self::assertSame('assietou diagne', NormalisateurNom::cle('Assiétou DIAGNE'));
        self::assertSame('assietou diagne', NormalisateurNom::cle('assietou  diagne'));
        self::assertSame('assietou diagne', NormalisateurNom::cle('Assietou Diagne '));
        self::assertSame('dame savare', NormalisateurNom::cle('Dame Savaré'));
        self::assertSame('massogui cisse', NormalisateurNom::cle('Massogui Cissé'));
    }
}
