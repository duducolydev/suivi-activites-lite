<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Security\ClePartageHandler;
use App\Tests\ScenarioWebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;

/** Liste des agents ouverte aux applications tierces, sur clé. */
final class PartageTest extends ScenarioWebTestCase
{
    /** Valeur de CLE_PARTAGE_AGENTS dans .env.test. */
    private const CLE = 'cle-de-partage-reservee-aux-tests';

    private function appeler(string $methode, string $url, ?string $cle): void
    {
        $this->client->request(
            $methode,
            $url,
            server: null === $cle ? [] : ['HTTP_AUTHORIZATION' => 'Bearer '.$cle],
        );
    }

    public function testLaCleDonneLesAgentsAvecLeurStatutEtRienDAutre(): void
    {
        $this->agent->setMatricule('1525');
        $this->autreAgent->setActif(false);
        $this->em->flush();

        $this->appeler('GET', '/api/partage/agents', self::CLE);

        self::assertResponseIsSuccessful();
        // assertSame : un champ ajouté par mégarde doit faire échouer le test.
        self::assertSame(['agents' => [
            ['matricule' => '1525', 'nom' => 'COLY', 'prenom' => 'Doudou', 'statut' => 'actif'],
            ['matricule' => null, 'nom' => 'MANE', 'prenom' => 'Bourama', 'statut' => 'actif'],
            ['matricule' => null, 'nom' => 'SOUNG', 'prenom' => 'Moussa', 'statut' => 'inactif'],
        ]], $this->reponseJson());
    }

    public function testOnRetrouveUnAgentParSonMatricule(): void
    {
        $this->agent->setMatricule('P7519');
        $this->em->flush();

        foreach (['P7519', 'p7519'] as $matricule) {
            $this->appeler('GET', '/api/partage/agents/'.$matricule, self::CLE);

            self::assertResponseIsSuccessful();
            self::assertSame(
                ['agent' => ['matricule' => 'P7519', 'nom' => 'COLY', 'prenom' => 'Doudou', 'statut' => 'actif']],
                $this->reponseJson(),
            );
        }
    }

    public function testUnAgentDesactiveEstTrouveAvecLeStatutInactif(): void
    {
        $this->autreAgent->setMatricule('1338')->setActif(false);
        $this->em->flush();

        $this->appeler('GET', '/api/partage/agents/1338', self::CLE);

        self::assertResponseIsSuccessful();
        self::assertSame('inactif', $this->reponseJson()['agent']['statut']);
    }

    public function testUnMatriculeInconnuEstIntrouvable(): void
    {
        $this->appeler('GET', '/api/partage/agents/9999', self::CLE);

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertSame('Aucun agent ne porte ce matricule.', $this->reponseJson()['message']);
    }

    public function testLaRechercheParMatriculeExigeLaCle(): void
    {
        $this->appeler('GET', '/api/partage/agents/P7519', null);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testLeNavigateurPeutEnvoyerLaCleEnMotDePasse(): void
    {
        $this->client->request('GET', '/api/partage/agents', server: [
            'PHP_AUTH_USER' => 'agents',
            'PHP_AUTH_PW' => self::CLE,
        ]);
        self::assertResponseIsSuccessful();
        self::assertCount(3, $this->reponseJson()['agents']);

        $this->client->request('GET', '/api/partage/agents', server: [
            'PHP_AUTH_USER' => 'agents',
            'PHP_AUTH_PW' => 'mauvaise-cle',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        // Sans cet en-tête, le navigateur n'ouvrirait pas sa fenêtre.
        self::assertStringStartsWith(
            'Basic ',
            (string) $this->client->getResponse()->headers->get('WWW-Authenticate'),
        );
    }

    public function testSansCleOnEstRefuse(): void
    {
        $this->appeler('GET', '/api/partage/agents', null);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        self::assertStringContainsString('Bearer', $this->reponseJson()['message']);
    }

    public function testUneMauvaiseCleEstRefusee(): void
    {
        $this->appeler('GET', '/api/partage/agents', 'mauvaise-cle');

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        self::assertSame("Clé d'accès invalide.", $this->reponseJson()['message']);
    }

    public function testLaCleNOuvrePasLeResteDeLApi(): void
    {
        foreach (['/api/users', '/api/activities', '/api/projects', '/api/me'] as $url) {
            $this->appeler('GET', $url, self::CLE);
            self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED, $url);
        }
    }

    public function testLePartageEstEnLectureSeule(): void
    {
        $this->appeler('POST', '/api/partage/agents', self::CLE);

        self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
    }

    public function testSansCleConfigureeToutEstRefuse(): void
    {
        $this->expectException(BadCredentialsException::class);

        (new ClePartageHandler(''))->getUserBadgeFrom('');
    }
}
