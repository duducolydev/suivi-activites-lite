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

    public function testLaCleDonneLesAgentsActifsEtRienDAutre(): void
    {
        $this->agent->setMatricule('1525');
        $this->autreAgent->setActif(false);
        $this->em->flush();

        $this->appeler('GET', '/api/partage/agents', self::CLE);

        self::assertResponseIsSuccessful();
        // assertSame : un champ ajouté par mégarde doit faire échouer le test.
        self::assertSame(['agents' => [
            ['matricule' => '1525', 'nom' => 'COLY', 'prenom' => 'Doudou'],
            ['matricule' => null, 'nom' => 'MANE', 'prenom' => 'Bourama'],
        ]], $this->reponseJson());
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
