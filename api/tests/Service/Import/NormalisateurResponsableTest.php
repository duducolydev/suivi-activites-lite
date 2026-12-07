<?php

declare(strict_types=1);

namespace App\Tests\Service\Import;

use App\Service\Import\NormalisateurResponsable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tous les cas proviennent de cellules réelles du classeur
 * « Bilan_Activités_DI_13Nov_2026.xlsx ».
 */
final class NormalisateurResponsableTest extends TestCase
{
    private NormalisateurResponsable $normalisateur;

    protected function setUp(): void
    {
        $this->normalisateur = new NormalisateurResponsable();
    }

    public function testCelluleVideNeDonneAucunePersonne(): void
    {
        foreach ([null, '', '   '] as $vide) {
            $analyse = $this->normalisateur->analyser($vide);

            self::assertSame([], $analyse['personnes']);
            self::assertSame([], $analyse['unites']);
        }
    }

    public function testExtraitLeMatriculeEtLeRetireDuNom(): void
    {
        $analyse = $this->normalisateur->analyser('Assiétou DIAGNE [1525]');

        self::assertSame(['Assiétou DIAGNE'], $analyse['personnes']);
        self::assertSame(['Assiétou DIAGNE' => '1525'], $analyse['matricules']);
    }

    public function testNettoieLesEspacesParasitesDuMatricule(): void
    {
        // La cellule réelle contient « [P5071 ] », espace inclus.
        $analyse = $this->normalisateur->analyser('Cheikh Souleymane BADIANE [P5071 ]');

        self::assertSame(['Cheikh Souleymane BADIANE'], $analyse['personnes']);
        self::assertSame('P5071', $analyse['matricules']['Cheikh Souleymane BADIANE']);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function fournirCellulesMultiples(): iterable
    {
        yield 'esperluettes' => [
            'Aminata NGOM & Moussa & Papa Babacar ',
            ['Aminata NGOM', 'Moussa SOUNG', 'Pape Babacar DIOP'],
        ];

        yield 'barre oblique' => [
            'Houleye DIALLO/Massogui CISSE',
            ['Houleymatou DIALLO', 'Massogui CISSE'],
        ];

        yield 'parenthèses et « et »' => [
            'Abdou Sarr (Moustapha, Abdoul et Jean Paul Moussa)',
            ['Abdou SARR', 'Moustapha DIOP', 'Abdoul NDIAYE', 'Jean Paul Moussa'],
        ];

        yield 'tiret entouré d\'espaces' => [
            'Abdoul - Mamadou KA - Ndeye Anta',
            ['Abdoul NDIAYE', 'Mamadou KA', 'Ndeye Anta GUEYE'],
        ];

        yield 'parenthèse simple' => [
            'Astou CISSE (Aliou B NGOM)',
            ['Astou CISSE', 'Aliou B NGOM'],
        ];

        yield 'esperluette avec prénoms seuls' => [
            'Abdoul & Doudou',
            ['Abdoul NDIAYE', 'Doudou COLY'],
        ];
    }

    /**
     * @param list<string> $attendus
     */
    #[DataProvider('fournirCellulesMultiples')]
    public function testDecoupeEtCanoniseLesPersonnes(string $cellule, array $attendus): void
    {
        self::assertSame($attendus, $this->normalisateur->analyser($cellule)['personnes']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function fournirVariantes(): iterable
    {
        yield 'faute de frappe' => ['Doudoud Coly', 'Doudou COLY'];
        yield 'casse mixte' => ['Doudou Coly', 'Doudou COLY'];
        yield 'prénom mal orthographié' => ['Mouhamed MBENGUE', 'Mouhammed MBENGUE'];
        yield 'casse intégrale' => ['PAPA BABACAR DIOP', 'Pape Babacar DIOP'];
        yield 'nom seul' => ['Badiane', 'Cheikh Souleymane BADIANE'];
        yield 'prénoms seuls' => ['Baye Demba', 'Baye Demba DIACK'];
        yield 'diminutif' => ['Houlematou', 'Houleymatou DIALLO'];
    }

    #[DataProvider('fournirVariantes')]
    public function testRamenLesVariantesSurUnSeulCompte(string $variante, string $attendu): void
    {
        self::assertSame([$attendu], $this->normalisateur->analyser($variante)['personnes']);
    }

    public function testLesSiglesDeBureauNeSontPasDesPersonnes(): void
    {
        $analyse = $this->normalisateur->analyser('BARI,BTDE, BDSI');

        self::assertSame([], $analyse['personnes'], 'aucune personne ne doit être créée');
        self::assertSame(['BARI', 'BTDE', 'BDSI'], $analyse['unites']);
    }

    public function testIgnoreLesMentionsQuiNeDesignentPersonne(): void
    {
        // En-tête recopié par erreur dans une cellule de données.
        self::assertSame([], $this->normalisateur->analyser('Responsable')['personnes']);
    }

    public function testNeDedoublePasUnePersonneCiteeDeuxFois(): void
    {
        $analyse = $this->normalisateur->analyser('Doudou COLY & Doudoud Coly');

        self::assertSame(['Doudou COLY'], $analyse['personnes']);
    }
}
