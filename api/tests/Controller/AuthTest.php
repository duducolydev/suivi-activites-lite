<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\ScenarioWebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Connexion, session et mot de passe provisoire (§3).
 *
 * Ces comportements étaient jusqu'ici vérifiés à la main : ce sont pourtant
 * eux qui décident qui entre dans l'application.
 */
final class AuthTest extends ScenarioWebTestCase
{
    private const MOT_DE_PASSE = 'MotDePasseReel2026';

    protected function setUp(): void
    {
        parent::setUp();

        // Le jeu de données de base ne pose pas de mot de passe utilisable :
        // on en donne un vrai à l'agent pour éprouver le pare-feu.
        $hacheur = static::getContainer()->get(UserPasswordHasherInterface::class);
        $this->agent->setPassword($hacheur->hashPassword($this->agent, self::MOT_DE_PASSE));
        $this->em->flush();
    }

    private function connecter(string $email, string $motDePasse): void
    {
        $this->client->request(
            'POST',
            '/api/auth/login',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(
                ['email' => $email, 'password' => $motDePasse],
                \JSON_THROW_ON_ERROR,
            ),
        );
    }

    public function testUneConnexionValideRenvoieLeProfil(): void
    {
        $this->connecter('doudou.coly@ansd.test', self::MOT_DE_PASSE);

        self::assertResponseIsSuccessful();
        $profil = $this->reponseJson();

        self::assertSame('Doudou COLY', $profil['nomComplet']);
        self::assertSame('agent', $profil['role']);
        self::assertFalse($profil['estGestionnaire']);
    }

    public function testLaSessionSurvitAuxRequetesSuivantes(): void
    {
        $this->connecter('doudou.coly@ansd.test', self::MOT_DE_PASSE);

        $this->client->request('GET', '/api/me');
        self::assertResponseIsSuccessful();
        self::assertSame('doudou.coly@ansd.test', $this->reponseJson()['email']);
    }

    public function testUnMauvaisMotDePasseNeRevelePasSiLeCompteExiste(): void
    {
        $this->connecter('doudou.coly@ansd.test', 'mauvais');
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $messageCompteConnu = $this->reponseJson()['message'];

        $this->connecter('inconnu@ansd.test', 'mauvais');
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        self::assertSame(
            $messageCompteConnu,
            $this->reponseJson()['message'],
            'le message doit être identique dans les deux cas',
        );
    }

    public function testUnCompteDesactiveEstRefuseAvecUnMessageExplicite(): void
    {
        $this->agent->setActif(false);
        $this->em->flush();

        $this->connecter('doudou.coly@ansd.test', self::MOT_DE_PASSE);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        self::assertStringContainsString('désactivé', $this->reponseJson()['message']);
    }

    public function testLaDeconnexionFermeLaSession(): void
    {
        $this->connecter('doudou.coly@ansd.test', self::MOT_DE_PASSE);
        $this->client->request('POST', '/api/auth/logout');

        // Et surtout : pas de redirection. Une 302 vers « / » renverrait la
        // page HTML au client, qui échouerait à la lire comme du JSON — le
        // bouton « Se déconnecter » paraîtrait alors sans effet.
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertFalse($this->client->getResponse()->isRedirection());

        $this->client->request('GET', '/api/me');
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    /** Tant que le provisoire n'est pas changé, l'API se referme (§3). */
    public function testLeMotDePasseProvisoireBloqueLeResteDeLApi(): void
    {
        $this->agent->setMustChangePassword(true);
        $this->em->flush();

        $this->connecter('doudou.coly@ansd.test', self::MOT_DE_PASSE);
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/api/activities');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertSame('MOT_DE_PASSE_A_CHANGER', $this->reponseJson()['code']);

        // /api/me reste ouverte, sinon le front ne saurait pas quoi afficher.
        $this->client->request('GET', '/api/me');
        self::assertResponseIsSuccessful();
    }

    public function testChangerLeMotDePasseRouvreLApi(): void
    {
        $this->agent->setMustChangePassword(true);
        $this->em->flush();

        $this->connecter('doudou.coly@ansd.test', self::MOT_DE_PASSE);

        $this->client->request(
            'POST',
            '/api/auth/change-password',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode([
                'motDePasseActuel' => self::MOT_DE_PASSE,
                'nouveauMotDePasse' => 'MonNouveauMotDePasse2027',
            ], \JSON_THROW_ON_ERROR),
        );

        self::assertResponseIsSuccessful();
        self::assertFalse($this->reponseJson()['mustChangePassword']);

        $this->client->request('GET', '/api/activities');
        self::assertResponseIsSuccessful();
    }

    public function testUnMotDePasseActuelErroneEstRefuse(): void
    {
        $this->client->loginUser($this->agent);

        $this->client->request(
            'POST',
            '/api/auth/change-password',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode([
                'motDePasseActuel' => 'pas le bon',
                'nouveauMotDePasse' => 'MonNouveauMotDePasse2027',
            ], \JSON_THROW_ON_ERROR),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('motDePasseActuel', $this->reponseJson()['champ']);
    }

    public function testLeNouveauMotDePasseDoitDiffererDeLAncien(): void
    {
        $this->client->loginUser($this->agent);

        $this->client->request(
            'POST',
            '/api/auth/change-password',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode([
                'motDePasseActuel' => self::MOT_DE_PASSE,
                'nouveauMotDePasse' => self::MOT_DE_PASSE,
            ], \JSON_THROW_ON_ERROR),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /** L'API répond en JSON même sans en-tête Accept. */
    public function testLesErreursSontTouJoursDuJson(): void
    {
        $this->client->request('GET', '/api/inexistant');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertSame(
            'application/json',
            $this->client->getResponse()->headers->get('Content-Type'),
        );
    }
}
