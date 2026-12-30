<?php

declare(strict_types=1);

namespace App\Tests;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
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

        // MySQL refuse de supprimer une table encore référencée par une clé
        // étrangère, et dropSchema() avale l'erreur : la création suivante
        // échouerait alors sur « Table already exists ».
        $connexion = $em->getConnection();
        $mysql = $connexion->getDatabasePlatform() instanceof AbstractMySQLPlatform;

        if ($mysql) {
            $connexion->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        }

        $outil->dropSchema($metadonnees);

        if ($mysql) {
            $connexion->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        }

        $outil->createSchema($metadonnees);
    }
}
