<?php

declare(strict_types=1);

namespace App\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

/**
 * Base de test repartie à neuf avant chaque test.
 *
 * `setUseSchemaEditorApi(true)` n'est pas cosmétique : sans lui, SchemaTool
 * émet une dépréciation, et `failOnDeprecation` est actif dans
 * phpunit.dist.xml — la suite sortirait en échec.
 */
trait RecreeLeSchema
{
    protected function recreerLeSchema(EntityManagerInterface $em): void
    {
        $em->getConfiguration()->setUseSchemaEditorApi(true);

        $outil = new SchemaTool($em);
        $metadonnees = $em->getMetadataFactory()->getAllMetadata();

        $outil->dropSchema($metadonnees);
        $outil->createSchema($metadonnees);
    }
}
