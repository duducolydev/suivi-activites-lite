<?php

declare(strict_types=1);

namespace App\Entity;

/**
 * Doctrine n'a pas de soft delete intégré, contrairement à Eloquent.
 *
 * Les entités qui portent cette interface sont filtrées automatiquement par
 * App\Doctrine\SoftDeleteFilter, activé par défaut (voir config/packages/doctrine.yaml).
 */
interface SoftDeletable
{
    public function getDeletedAt(): ?\DateTimeImmutable;

    public function setDeletedAt(?\DateTimeImmutable $deletedAt): static;
}
