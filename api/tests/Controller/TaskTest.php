<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Activity;
use App\Tests\ScenarioWebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Critère d'acceptation 4 du §13 : 4 tâches dont 3 cochées donnent 75 %, la
 * cellule Avancement se ferme, et supprimer toutes les tâches rouvre la saisie
 * manuelle.
 */
final class TaskTest extends ScenarioWebTestCase
{
    /** @return array<string, mixed> */
    private function creerTache(Activity $activite, array $charge): array
    {
        $this->client->request(
            'POST',
            '/api/activities/'.$activite->getId().'/tasks',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode($charge, \JSON_THROW_ON_ERROR),
        );

        return $this->reponseJson();
    }

    /** @param array<string, mixed> $charge */
    private function modifierTache(int $id, array $charge): void
    {
        $this->client->request(
            'PATCH',
            '/api/tasks/'.$id,
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode($charge, \JSON_THROW_ON_ERROR),
        );
    }

    public function testUnAgentAjouteUneTacheASonActivite(): void
    {
        $this->client->loginUser($this->agent);
        $charge = $this->creerTache($this->activiteDeLAgent, ['intitule' => 'Recueillir les besoins']);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertSame('Recueillir les besoins', $charge['tache']['intitule']);
        self::assertFalse($charge['tache']['fait']);
        self::assertSame(1, $charge['activite']['nbTaches']);
    }

    public function testUnAgentNAjoutePasDeTacheSurLActiviteDUnAutre(): void
    {
        $this->client->loginUser($this->agent);
        $this->creerTache($this->activiteDUnAutre, ['intitule' => 'Intrusion']);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testUneTacheSansIntituleEstRefusee(): void
    {
        $this->client->loginUser($this->agent);
        $this->creerTache($this->activiteDeLAgent, ['intitule' => '   ']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('intitule', $this->reponseJson()['champ']);
    }

    /** L'assigné doit être responsable ou en appui de l'activité (§5). */
    public function testUneTacheNePeutEtreConfieeAQuelquUnHorsDeLActivite(): void
    {
        $this->client->loginUser($this->agent);
        $this->creerTache($this->activiteDeLAgent, [
            'intitule' => 'Rédiger les TDR',
            'assigneId' => $this->autreAgent->getId(),
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString(
            'responsable ou à un appui',
            $this->reponseJson()['violations'][0]['title'],
        );
    }

    public function testUneTachePeutEtreConfieeAUnResponsableDeLActivite(): void
    {
        $this->client->loginUser($this->agent);
        $charge = $this->creerTache($this->activiteDeLAgent, [
            'intitule' => 'Rédiger les TDR',
            'assigneId' => $this->agent->getId(),
            'echeance' => '2027-02-28',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertSame('Doudou COLY', $charge['tache']['assigne']['nomComplet']);
        self::assertSame('2027-02-28', $charge['tache']['echeance']);
    }

    /** Le cœur du critère 4. */
    public function testQuatreTachesDontTroisFaitesDonnentSoixanteQuinzePourCent(): void
    {
        $this->client->loginUser($this->agent);

        $identifiants = [];

        foreach (['Cadrage', 'Développement', 'Recette', 'Mise en production'] as $intitule) {
            $identifiants[] = $this->creerTache($this->activiteDeLAgent, ['intitule' => $intitule])['tache']['id'];
        }

        // Dès la première tâche, l'avancement n'est plus saisissable.
        $this->client->request('GET', '/api/activities');
        $activite = $this->reponseJson()['activites'][0];
        self::assertTrue($activite['avancementCalcule']);
        self::assertFalse($activite['droits']['avancement']);

        foreach (\array_slice($identifiants, 0, 3) as $id) {
            $this->modifierTache($id, ['fait' => true]);
            self::assertResponseIsSuccessful();
        }

        self::assertSame(75, $this->reponseJson()['activite']['avancement']);
        self::assertSame('En cours', $this->reponseJson()['activite']['statut']);

        // La valeur est bien persistée, pas seulement calculée à la lecture.
        $this->em->clear();
        $rechargee = $this->em->find(Activity::class, $this->activiteDeLAgent->getId());
        self::assertSame(75, $rechargee?->getAvancement());
    }

    public function testLeStatutSuitAutomatiquementLavancementDesTaches(): void
    {
        $this->client->loginUser($this->agent);

        $premiere = $this->creerTache($this->activiteDeLAgent, ['intitule' => 'Première']);
        $seconde = $this->creerTache($this->activiteDeLAgent, ['intitule' => 'Seconde']);
        self::assertSame('Non démarré', $seconde['activite']['statut']);

        $this->modifierTache($premiere['tache']['id'], ['fait' => true]);
        self::assertSame('En cours', $this->reponseJson()['activite']['statut']);

        $this->modifierTache($seconde['tache']['id'], ['fait' => true]);
        self::assertSame('Terminé', $this->reponseJson()['activite']['statut']);

        $this->modifierTache($seconde['tache']['id'], ['fait' => false]);
        self::assertSame('En cours', $this->reponseJson()['activite']['statut']);

        $this->modifierTache($premiere['tache']['id'], ['fait' => false]);
        self::assertSame('Non démarré', $this->reponseJson()['activite']['statut']);
    }

    public function testLeStatutExposeSuitLesTachesMemeSiLaValeurStockeeEstAncienne(): void
    {
        $this->client->loginUser($this->agent);

        $identifiants = [];

        foreach (['Première', 'Seconde', 'Troisième'] as $intitule) {
            $identifiants[] = $this->creerTache($this->activiteDeLAgent, [
                'intitule' => $intitule,
            ])['tache']['id'];
        }

        foreach (\array_slice($identifiants, 0, 2) as $id) {
            $this->modifierTache($id, ['fait' => true]);
        }

        $this->client->loginUser($this->gestionnaire);
        $this->patcher($this->activiteDeLAgent, [
            'statut' => 'Terminé',
            'echeance' => '2000-01-01',
        ]);
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/api/activities');
        $activites = $this->reponseJson()['activites'];
        $activite = array_values(array_filter(
            $activites,
            fn (array $a): bool => $a['id'] === $this->activiteDeLAgent->getId(),
        ))[0];

        self::assertSame(67, $activite['avancement']);
        self::assertSame('En cours', $activite['statut']);
        self::assertSame('2000-01-01', $activite['echeance']);
        self::assertTrue($activite['enRetard']);

        $this->client->loginUser($this->agent);
        $this->modifierTache($identifiants[2], ['fait' => true]);
        self::assertSame('Terminé', $this->reponseJson()['activite']['statut']);
        self::assertFalse($this->reponseJson()['activite']['enRetard']);
    }

    public function testSupprimerToutesLesTachesRouvreLaSaisieManuelle(): void
    {
        $this->client->loginUser($this->agent);

        $premier = $this->creerTache($this->activiteDeLAgent, ['intitule' => 'Unique tâche'])['tache']['id'];
        $this->modifierTache($premier, ['fait' => true]);

        self::assertSame(100, $this->reponseJson()['activite']['avancement']);

        $this->client->request('DELETE', '/api/tasks/'.$premier);
        self::assertResponseIsSuccessful();

        $activite = $this->reponseJson()['activite'];
        self::assertSame(0, $activite['nbTaches']);
        self::assertFalse($activite['avancementCalcule']);
        self::assertTrue($activite['droits']['avancement'], 'la saisie manuelle doit redevenir possible');
        // La dernière valeur calculée est conservée comme point de départ.
        self::assertSame(100, $activite['avancement']);
    }

    public function testLAvancementManuelRedevientModifiableApresSuppression(): void
    {
        $this->client->loginUser($this->agent);

        $id = $this->creerTache($this->activiteDeLAgent, ['intitule' => 'Tâche'])['tache']['id'];
        $this->patcher($this->activiteDeLAgent, ['avancement' => 40]);
        self::assertResponseStatusCodeSame(
            Response::HTTP_FORBIDDEN,
            "l'avancement est piloté par les tâches",
        );

        $this->client->request('DELETE', '/api/tasks/'.$id);
        $this->patcher($this->activiteDeLAgent, ['avancement' => 40]);

        self::assertResponseIsSuccessful();
        self::assertSame(40, $this->reponseJson()['activite']['avancement']);
    }

    public function testLesTachesVoyagentAvecLaGrille(): void
    {
        $this->client->loginUser($this->agent);
        $this->creerTache($this->activiteDeLAgent, ['intitule' => 'Première']);
        $this->creerTache($this->activiteDeLAgent, ['intitule' => 'Seconde']);

        $this->client->request('GET', '/api/activities');
        $activites = $this->reponseJson()['activites'];
        $cible = array_values(array_filter(
            $activites,
            fn (array $a): bool => $a['id'] === $this->activiteDeLAgent->getId(),
        ))[0];

        self::assertCount(2, $cible['taches']);
        self::assertSame(['Première', 'Seconde'], array_column($cible['taches'], 'intitule'));
        self::assertTrue($cible['peutGererTaches']);
        self::assertSame(['Doudou COLY'], array_column($cible['agentsAssignables'], 'nomComplet'));
    }

    public function testOnNeGerePasLesTachesDUneActiviteArchivee(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->creerTache($this->activiteArchivee, ['intitule' => 'Trop tard']);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testUnChampDeTacheInconnuEstRejete(): void
    {
        $this->client->loginUser($this->agent);
        $id = $this->creerTache($this->activiteDeLAgent, ['intitule' => 'Tâche'])['tache']['id'];

        $this->modifierTache($id, ['nimporteQuoi' => 1]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }
}
