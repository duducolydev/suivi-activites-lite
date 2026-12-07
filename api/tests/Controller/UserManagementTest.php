<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Tests\ScenarioWebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Page Agents (§9). */
final class UserManagementTest extends ScenarioWebTestCase
{
    /** @param array<string, mixed> $charge */
    private function envoyer(string $methode, string $url, array $charge = []): void
    {
        $this->client->request(
            $methode,
            $url,
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode($charge, \JSON_THROW_ON_ERROR),
        );
    }

    public function testUnAgentListeLesComptesMaisNEnCreePas(): void
    {
        $this->client->loginUser($this->agent);

        $this->client->request('GET', '/api/users');
        self::assertResponseIsSuccessful();
        self::assertCount(3, $this->reponseJson()['agents']);

        $this->envoyer('POST', '/api/users', [
            'nom' => 'TEST',
            'prenom' => 'Compte',
            'email' => 'test@ansd.test',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testUnGestionnaireCreeUnCompteAvecUnMotDePasseProvisoire(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->envoyer('POST', '/api/users', [
            'nom' => 'DIALLO',
            'prenom' => 'Houleymatou',
            'email' => 'houleymatou.diallo@ansd.test',
            'fonction' => 'Chargée d’enquêtes',
            'matricule' => 'P1234',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $charge = $this->reponseJson();

        self::assertSame('Houleymatou DIALLO', $charge['agent']['nomComplet']);
        self::assertSame('agent', $charge['agent']['role']);
        self::assertTrue($charge['agent']['actif']);
        self::assertTrue($charge['agent']['mustChangePassword']);

        // Le provisoire n'est montré qu'une fois, pour être transmis.
        self::assertSame(12, \strlen($charge['motDePasseProvisoire']));

        // Et il fonctionne réellement.
        $cree = static::getContainer()
            ->get(\App\Repository\UserRepository::class)
            ->findOneByEmail('houleymatou.diallo@ansd.test');
        self::assertInstanceOf(User::class, $cree);
        self::assertTrue(
            static::getContainer()
                ->get(UserPasswordHasherInterface::class)
                ->isPasswordValid($cree, $charge['motDePasseProvisoire']),
        );
    }

    public function testUneAdresseDejaUtiliseeEstRefusee(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->envoyer('POST', '/api/users', [
            'nom' => 'COLY',
            'prenom' => 'Doudou',
            'email' => 'doudou.coly@ansd.test',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('email', $this->reponseJson()['champ']);
    }

    public function testUneAdresseMalFormeeEstRefusee(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->envoyer('POST', '/api/users', [
            'nom' => 'TEST',
            'prenom' => 'Compte',
            'email' => 'pas-une-adresse',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /** Désactiver conserve activités et historique (§9). */
    public function testDesactiverUnAgentLEmpecheDeSeConnecter(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->envoyer('PATCH', '/api/users/'.$this->agent->getId(), ['actif' => false]);

        self::assertResponseIsSuccessful();
        self::assertFalse($this->reponseJson()['agent']['actif']);

        // Ses activités sont toujours là.
        $this->client->request('GET', '/api/activities');
        self::assertCount(2, $this->reponseJson()['activites']);

        // Mais la connexion est refusée.
        $this->client->request(
            'POST',
            '/api/auth/login',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(
                ['email' => 'doudou.coly@ansd.test', 'password' => 'peu importe'],
                \JSON_THROW_ON_ERROR,
            ),
        );
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testUnGestionnaireNeSeDesactivePasLuiMeme(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->envoyer('PATCH', '/api/users/'.$this->gestionnaire->getId(), ['actif' => false]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString(
            'votre propre compte',
            $this->reponseJson()['violations'][0]['title'],
        );
    }

    public function testUnGestionnaireNeSeRetirePasSonPropreRole(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->envoyer('PATCH', '/api/users/'.$this->gestionnaire->getId(), ['role' => 'agent']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testPromouvoirUnAgentEnGestionnaire(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->envoyer('PATCH', '/api/users/'.$this->agent->getId(), [
            'role' => 'gestionnaire',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame('gestionnaire', $this->reponseJson()['agent']['role']);
    }

    public function testReinitialiserUnMotDePasse(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->envoyer('POST', '/api/users/'.$this->agent->getId().'/reset-password');

        self::assertResponseIsSuccessful();
        $charge = $this->reponseJson();

        self::assertSame(12, \strlen($charge['motDePasseProvisoire']));
        self::assertTrue($charge['agent']['mustChangePassword']);
    }

    public function testLaListeMasqueLesComptesDesactivesSaufSiOnLesDemande(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->envoyer('PATCH', '/api/users/'.$this->agent->getId(), ['actif' => false]);

        $this->client->request('GET', '/api/users');
        self::assertCount(2, $this->reponseJson()['agents']);

        $this->client->request('GET', '/api/users?tous=1');
        self::assertCount(3, $this->reponseJson()['agents']);
    }

    /** Le cas courant : un compte créé par erreur, sans aucune trace. */
    public function testUnCompteSansTraceEstSupprimeSansResistance(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->envoyer('POST', '/api/users', [
            'nom' => 'ERREUR',
            'prenom' => 'Compte',
            'email' => 'erreur@ansd.test',
        ]);
        $id = $this->reponseJson()['agent']['id'];

        $this->envoyer('DELETE', '/api/users/'.$id);

        self::assertResponseIsSuccessful();
        self::assertSame('Compte ERREUR', $this->reponseJson()['supprime']);
        self::assertNull(
            static::getContainer()
                ->get(\App\Repository\UserRepository::class)
                ->findOneByEmail('erreur@ansd.test'),
        );
    }

    /** Un compte qui a travaillé ne part pas par accident. */
    public function testUnCompteAvecDesTracesEstRefuseEtLesEnumere(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->envoyer('DELETE', '/api/users/'.$this->agent->getId());

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $message = $this->reponseJson()['message'];

        self::assertStringContainsString('responsable ou en appui', $message);
        self::assertStringContainsString('Désactivez-le plutôt', $message);

        // Le compte est toujours là.
        $this->client->request('GET', '/api/users?tous=1');
        self::assertCount(3, $this->reponseJson()['agents']);
    }

    public function testOnPeutConsulterLesTracesSansRienSupprimer(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->client->request('GET', '/api/users/'.$this->agent->getId().'/traces');

        self::assertResponseIsSuccessful();
        $traces = $this->reponseJson()['traces'];

        self::assertSame(2, $traces['activités dont il est responsable ou en appui']);

        $this->client->request('GET', '/api/users?tous=1');
        self::assertCount(3, $this->reponseJson()['agents']);
    }

    public function testLaSuppressionForceePasseEtDetacheLesActivites(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->envoyer('DELETE', '/api/users/'.$this->agent->getId().'?force=1');

        self::assertResponseIsSuccessful();
        self::assertArrayHasKey(
            'activités dont il est responsable ou en appui',
            $this->reponseJson()['tracesEffacees'],
        );

        // Les activités survivent. Seules celles du compte supprimé perdent
        // leur responsable : les autres rattachements sont intacts.
        $this->client->request('GET', '/api/activities');
        $activites = $this->reponseJson()['activites'];
        self::assertCount(2, $activites);

        $parIntitule = array_column($activites, 'responsables', 'intitule');

        self::assertSame([], $parIntitule['Activité dont je suis responsable']);
        self::assertSame(
            ['Moussa SOUNG'],
            array_column($parIntitule["Activité d'un collègue"], 'nomComplet'),
        );
    }

    public function testUnGestionnaireNeSeSupprimePasLuiMeme(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->envoyer('DELETE', '/api/users/'.$this->gestionnaire->getId().'?force=1');

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('votre propre compte', $this->reponseJson()['message']);
    }

    /** On ne se coupe pas l'accès à l'administration. */
    public function testLeDernierGestionnaireActifNEstPasSupprimable(): void
    {
        $this->client->loginUser($this->gestionnaire);

        // On promeut l'agent, puis on se place sous son identité pour tenter
        // de supprimer l'autre gestionnaire, qu'on vient de désactiver.
        $this->envoyer('PATCH', '/api/users/'.$this->agent->getId(), ['role' => 'gestionnaire']);
        $this->em->refresh($this->agent);

        $this->client->loginUser($this->agent);
        $this->envoyer('PATCH', '/api/users/'.$this->gestionnaire->getId(), ['actif' => false]);
        $this->envoyer('DELETE', '/api/users/'.$this->gestionnaire->getId().'?force=1');

        // Le gestionnaire désactivé n'est plus le dernier actif : il part.
        self::assertResponseIsSuccessful();

        // En revanche, l'agent promu est désormais seul : il est protégé.
        $this->envoyer('DELETE', '/api/users/'.$this->agent->getId().'?force=1');
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testUnAgentNeSupprimePasDeCompte(): void
    {
        $this->client->loginUser($this->agent);
        $this->envoyer('DELETE', '/api/users/'.$this->autreAgent->getId());

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testUnChampInconnuEstRejete(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->envoyer('PATCH', '/api/users/'.$this->agent->getId(), ['salaire' => 1]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }
}
