<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Project;
use App\Repository\ActivityRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ProjectService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ActivityRepository $activites,
        private readonly ValidatorInterface $validator,
    ) {
    }

    public function creer(mixed $nom): Project
    {
        $projet = new Project($this->nomNormalise($nom));
        $this->valider($projet);
        $this->em->persist($projet);

        return $projet;
    }

    public function modifier(Project $projet, mixed $nom): Project
    {
        $projet->setNom($this->nomNormalise($nom));
        $this->valider($projet);

        return $projet;
    }

    public function supprimer(Project $projet): void
    {
        $nombreActivites = $this->activites->compterParProjet($projet);

        if ($nombreActivites > 0) {
            throw new ConflictHttpException(
                \sprintf(
                    'Impossible de supprimer ce projet : %d activité(s) y sont encore rattachée(s).',
                    $nombreActivites,
                ),
            );
        }

        $this->em->remove($projet);
    }

    private function nomNormalise(mixed $nom): string
    {
        if (!\is_string($nom)) {
            throw new UnprocessableEntityHttpException('Le nom du projet est obligatoire.');
        }

        return trim($nom);
    }

    private function valider(Project $projet): void
    {
        $violations = $this->validator->validate($projet);

        if ($violations->count() > 0) {
            throw new UnprocessableEntityHttpException(
                (string) $violations->get(0)->getMessage(),
                new ValidationFailedException($projet, $violations),
            );
        }
    }
}
