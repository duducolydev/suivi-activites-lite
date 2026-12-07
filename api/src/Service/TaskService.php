<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Activity;
use App\Entity\Task;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Création, modification et suppression des tâches (§5).
 *
 * Tient aussi à jour l'avancement et le statut des activités pilotées par
 * leurs tâches, pour garder l'export et le journal cohérents.
 */
final class TaskService
{
    /** Champs qu'un PATCH de tâche accepte. */
    private const CHAMPS = ['intitule', 'fait', 'echeance', 'assigneId', 'ordre'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $utilisateurs,
        private readonly Security $security,
    ) {
    }

    /** @param array<string, mixed> $charge */
    public function creer(Activity $activite, array $charge): Task
    {
        $violations = new ConstraintViolationList();

        $intitule = $this->intitule($charge['intitule'] ?? null, $violations);
        $echeance = $this->date($charge['echeance'] ?? null, 'echeance', $violations);
        $assigne = \array_key_exists('assigneId', $charge)
            ? $this->assigne($activite, $charge['assigneId'], $violations)
            : null;

        if ($violations->count() > 0) {
            $this->refuser($activite, $violations);
        }

        $auteur = $this->security->getUser();

        $tache = new Task();
        $tache
            ->setIntitule((string) $intitule)
            ->setEcheance($echeance)
            ->setAssignee($assigne)
            ->setOrdre($this->prochainOrdre($activite))
            ->setCreatedBy($auteur instanceof User ? $auteur : null);

        $activite->addTask($tache);
        $this->em->persist($tache);

        $this->synchroniserActiviteDepuisTaches($activite);

        return $tache;
    }

    /** @param array<string, mixed> $charge */
    public function modifier(Task $tache, array $charge): Task
    {
        if ([] === $charge) {
            throw new BadRequestHttpException('Aucun champ à modifier.');
        }

        $inconnus = array_diff(array_keys($charge), self::CHAMPS);

        if ([] !== $inconnus) {
            throw new BadRequestHttpException(\sprintf(
                'Champs inconnus : %s. Champs acceptés : %s.',
                implode(', ', $inconnus),
                implode(', ', self::CHAMPS),
            ));
        }

        $activite = $tache->getActivity();
        \assert($activite instanceof Activity);

        $violations = new ConstraintViolationList();

        if (\array_key_exists('intitule', $charge)) {
            $intitule = $this->intitule($charge['intitule'], $violations);

            if (null !== $intitule) {
                $tache->setIntitule($intitule);
            }
        }

        if (\array_key_exists('fait', $charge)) {
            if (!\is_bool($charge['fait'])) {
                $violations->add($this->violation('fait', 'Valeur attendue : vrai ou faux.'));
            } else {
                $tache->setFait($charge['fait']);
            }
        }

        if (\array_key_exists('echeance', $charge)) {
            $tache->setEcheance($this->date($charge['echeance'], 'echeance', $violations));
        }

        if (\array_key_exists('assigneId', $charge)) {
            $tache->setAssignee($this->assigne($activite, $charge['assigneId'], $violations));
        }

        if (\array_key_exists('ordre', $charge)) {
            if (!is_numeric($charge['ordre'])) {
                $violations->add($this->violation('ordre', 'Nombre attendu.'));
            } else {
                $tache->setOrdre((int) $charge['ordre']);
            }
        }

        if ($violations->count() > 0) {
            $this->refuser($activite, $violations);
        }

        $this->synchroniserActiviteDepuisTaches($activite);

        return $tache;
    }

    public function supprimer(Task $tache): Activity
    {
        $activite = $tache->getActivity();
        \assert($activite instanceof Activity);

        $activite->removeTask($tache);
        $this->em->remove($tache);

        $this->synchroniserActiviteDepuisTaches($activite);

        return $activite;
    }

    /**
     * Tant qu'il reste une tâche, l'avancement et le statut suivent les tâches.
     * Quand la dernière disparaît, la dernière valeur calculée est conservée :
     * la saisie manuelle reprend la main à partir de là (§5).
     */
    private function synchroniserActiviteDepuisTaches(Activity $activite): void
    {
        if (!$activite->avancementPiloteParLesTaches()) {
            return;
        }

        $activite
            ->setAvancement($activite->avancementCalcule())
            ->setStatut($activite->getStatut());

        $auteur = $this->security->getUser();

        if ($auteur instanceof User) {
            $activite->setUpdatedBy($auteur);
        }

        // Une tâche vit dans sa propre entité : sans cela, Doctrine ne verrait
        // aucun changement sur l'activité et `updated_at` ne bougerait pas.
        $activite->setUpdatedAt(new \DateTimeImmutable());
    }

    private function prochainOrdre(Activity $activite): int
    {
        $maximum = 0;

        foreach ($activite->getTasks() as $tache) {
            $maximum = max($maximum, $tache->getOrdre());
        }

        return $maximum + 1;
    }

    private function intitule(mixed $valeur, ConstraintViolationList $violations): ?string
    {
        if (!\is_string($valeur) || '' === trim($valeur)) {
            $violations->add($this->violation('intitule', "L'intitulé de la tâche est obligatoire."));

            return null;
        }

        $intitule = trim($valeur);

        if (mb_strlen($intitule) > 500) {
            $violations->add($this->violation('intitule', 'Ce texte ne doit pas dépasser 500 caractères.'));

            return null;
        }

        return $intitule;
    }

    private function date(mixed $valeur, string $chemin, ConstraintViolationList $violations): ?\DateTimeImmutable
    {
        if (null === $valeur || '' === $valeur) {
            return null;
        }

        if (!\is_string($valeur)) {
            $violations->add($this->violation($chemin, 'Date attendue.'));

            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $valeur);

        if (false === $date) {
            $violations->add($this->violation($chemin, \sprintf('Date « %s » invalide.', $valeur)));

            return null;
        }

        return $date;
    }

    /**
     * L'assigné se choisit parmi les responsables ou l'appui de l'activité
     * (§5) : on ne laisse pas confier une tâche à quelqu'un qui n'est pas sur
     * le dossier.
     */
    private function assigne(Activity $activite, mixed $valeur, ConstraintViolationList $violations): ?User
    {
        if (null === $valeur || '' === $valeur) {
            return null;
        }

        if (!is_numeric($valeur)) {
            $violations->add($this->violation('assigneId', "Identifiant d'agent invalide."));

            return null;
        }

        $agent = $this->utilisateurs->find((int) $valeur);

        if (null === $agent) {
            $violations->add($this->violation('assigneId', 'Agent introuvable.'));

            return null;
        }

        if (!$activite->concerne($agent)) {
            $violations->add($this->violation(
                'assigneId',
                'Une tâche ne peut être confiée qu\'à un responsable ou à un appui de l\'activité.',
            ));

            return null;
        }

        return $agent;
    }

    private function violation(string $chemin, string $message): ConstraintViolation
    {
        return new ConstraintViolation($message, $message, [], null, $chemin, null);
    }

    private function refuser(Activity $activite, ConstraintViolationList $violations): never
    {
        throw new UnprocessableEntityHttpException(
            (string) $violations->get(0)->getMessage(),
            new ValidationFailedException($activite, $violations),
        );
    }
}
