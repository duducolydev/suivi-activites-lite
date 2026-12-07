<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\ScenarioWebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Critères d'acceptation 1, 2 et 3 du §13 : les droits et la validation sont
 * vérifiés côté serveur, pas seulement grisés dans l'interface.
 */
final class ActivityPermissionsTest extends ScenarioWebTestCase
{
    public function testUnVisiteurNonConnecteNObtientRien(): void
    {
        $this->client->request('GET', '/api/activities');

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        self::assertSame('Authentification requise.', $this->reponseJson()['message']);
    }

    public function testUnAgentVoitToutesLesActivitesEnLecture(): void
    {
        $this->client->loginUser($this->agent);
        $this->client->request('GET', '/api/activities');

        self::assertResponseIsSuccessful();
        $charge = $this->reponseJson();

        // Les 2 activités actives ; l'archivée n'est pas dans la grille.
        self::assertCount(2, $charge['activites']);
        self::assertSame(['actives' => 2, 'archivees' => 1], $charge['compteurs']);
    }

    public function testUnAgentModifieLeStatutDeSonActivite(): void
    {
        $this->client->loginUser($this->agent);
        $this->patcher($this->activiteDeLAgent, ['statut' => 'Terminé']);

        self::assertResponseIsSuccessful();
        self::assertSame('Terminé', $this->reponseJson()['activite']['statut']);

        // Critère 1 : la valeur est bien en base, pas seulement dans la réponse.
        $this->em->clear();
        self::assertSame(
            'Terminé',
            $this->em->find($this->activiteDeLAgent::class, $this->activiteDeLAgent->getId())
                ?->getStatut()->value,
        );
    }

    public function testUnAgentRenseigneLEcheanceDeSonActivite(): void
    {
        $this->client->loginUser($this->agent);
        $this->patcher($this->activiteDeLAgent, ['echeance' => '2027-01-15']);

        self::assertResponseIsSuccessful();
        self::assertSame('2027-01-15', $this->reponseJson()['activite']['echeance']);
    }

    /**
     * Critère 2 : un agent ne peut pas modifier l'activité d'un autre, même
     * par un appel direct à l'API.
     */
    public function testUnAgentNeModifiePasLActiviteDUnAutre(): void
    {
        $this->client->loginUser($this->agent);
        $this->patcher($this->activiteDUnAutre, ['statut' => 'Terminé']);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertStringContainsString('statut', $this->reponseJson()['message']);
    }

    /** Décision 3 du §15 : les dates de planification restent au gestionnaire. */
    public function testUnAgentNeModifiePasLesDatesDeDebutEtDeFin(): void
    {
        $this->client->loginUser($this->agent);

        foreach (['dateDebut', 'dateFin'] as $champ) {
            $this->patcher($this->activiteDeLAgent, [$champ => '2027-06-30']);

            self::assertResponseStatusCodeSame(
                Response::HTTP_FORBIDDEN,
                \sprintf('le champ %s doit être refusé à un agent', $champ),
            );
        }
    }

    /**
     * Un PATCH mêlant un champ autorisé et un champ interdit est refusé en
     * bloc : pas d'enregistrement partiel silencieux.
     */
    public function testUnPatchMixteEstRefuseEnBloc(): void
    {
        $this->client->loginUser($this->agent);
        $this->patcher($this->activiteDeLAgent, [
            'statut' => 'Terminé',
            'dateFin' => '2027-06-30',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->em->clear();
        $rechargee = $this->em->find(
            $this->activiteDeLAgent::class,
            $this->activiteDeLAgent->getId(),
        );

        self::assertSame('En cours', $rechargee?->getStatut()->value, 'le statut ne doit pas avoir bougé');
    }

    public function testUnGestionnaireModifieToutesLesActivites(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->patcher($this->activiteDUnAutre, [
            'intitule' => 'Intitulé corrigé',
            'superviseur' => 'Bourama MANE',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame('Intitulé corrigé', $this->reponseJson()['activite']['intitule']);
    }

    public function testUneActiviteArchiveeEstEnLectureSeuleMemePourUnGestionnaire(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->patcher($this->activiteArchivee, ['statut' => 'Terminé']);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertStringContainsString('archivée', $this->reponseJson()['message']);
    }

    /** Critère 3 : la validation répond 422 avec un message clair. */
    public function testUnStatutHorsListeEstRefuse(): void
    {
        $this->client->loginUser($this->agent);
        $this->patcher($this->activiteDeLAgent, ['statut' => 'Pas un statut']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $charge = $this->reponseJson();

        self::assertSame('statut', $charge['champ']);
        self::assertStringContainsString('Non démarré', $charge['violations'][0]['title']);
    }

    public function testUnAvancementHorsBornesEstRefuse(): void
    {
        $this->client->loginUser($this->agent);

        foreach ([-1, 101] as $valeur) {
            $this->patcher($this->activiteDeLAgent, ['avancement' => $valeur]);

            self::assertResponseStatusCodeSame(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                \sprintf('%d doit être refusé', $valeur),
            );
        }
    }

    public function testUneDateDeFinAnterieureALaDateDeDebutEstRefusee(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->patcher($this->activiteDeLAgent, [
            'dateDebut' => '2026-06-01',
            'dateFin' => '2026-01-01',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString(
            'antérieure',
            $this->reponseJson()['violations'][0]['title'],
        );
    }

    public function testUnChampInconnuEstRejete(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->patcher($this->activiteDeLAgent, ['nimporteQuoi' => 1]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('Champs inconnus', $this->reponseJson()['message']);
    }

    /**
     * La carte `droits` renvoyée au front doit refléter exactement ce que le
     * serveur accepte : c'est elle qui grise les cellules.
     */
    public function testLaCarteDesDroitsSuitLeRoleDeLUtilisateur(): void
    {
        $this->client->loginUser($this->agent);
        $this->client->request('GET', '/api/activities');

        $activites = $this->reponseJson()['activites'];
        $mienne = $this->trouverParIntitule($activites, 'Activité dont je suis responsable');
        $autre = $this->trouverParIntitule($activites, "Activité d'un collègue");

        self::assertTrue($mienne['mienne']);
        self::assertTrue($mienne['droits']['statut']);
        self::assertTrue($mienne['droits']['echeance']);
        self::assertFalse($mienne['droits']['dateFin']);
        self::assertFalse($mienne['droits']['intitule']);

        self::assertFalse($autre['mienne']);
        self::assertFalse($autre['droits']['statut']);
    }

    /**
     * @param list<array<string, mixed>> $activites
     *
     * @return array<string, mixed>
     */
    private function trouverParIntitule(array $activites, string $intitule): array
    {
        foreach ($activites as $activite) {
            if ($intitule === $activite['intitule']) {
                return $activite;
            }
        }

        self::fail(\sprintf('Activité « %s » absente de la réponse.', $intitule));
    }
}
