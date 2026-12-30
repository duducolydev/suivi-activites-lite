<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Schéma initial : users, projects, activities, activity_user, tasks,
 * activity_logs (§10 du brief, révision du 01/12/2026).
 *
 * Écrit avec l'API de schéma et non en SQL : le développement tourne sur
 * SQLite et la production sur MySQL. « make:migration » produit du SQL propre
 * au moteur du poste (AUTOINCREMENT, CLOB…), que MySQL refuse. Les migrations
 * suivantes doivent rester portables elles aussi.
 */
final class Version20261201095702 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Schéma initial du suivi des activités DI';
    }

    /** MySQL valide implicitement chaque DDL : une transaction n'y protège rien. */
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $users = $schema->createTable('users');
        $users->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $users->addColumn('nom', Types::STRING, ['length' => 120]);
        $users->addColumn('prenom', Types::STRING, ['length' => 120]);
        $users->addColumn('email', Types::STRING, ['length' => 180]);
        $users->addColumn('matricule', Types::STRING, ['length' => 20, 'notnull' => false]);
        $users->addColumn('password', Types::STRING, ['length' => 255]);
        $users->addColumn('fonction', Types::STRING, ['length' => 180, 'notnull' => false]);
        $users->addColumn('role', Types::STRING, ['length' => 20]);
        $users->addColumn('actif', Types::BOOLEAN, ['default' => true]);
        $users->addColumn('must_change_password', Types::BOOLEAN, ['default' => true]);
        $users->addColumn('a_verifier', Types::BOOLEAN, ['default' => false]);
        $users->addColumn('org_unit_id', Types::INTEGER, ['notnull' => false]);
        $users->addColumn('created_at', Types::DATETIME_IMMUTABLE);
        $users->addColumn('updated_at', Types::DATETIME_IMMUTABLE);
        $users->setPrimaryKey(['id']);
        $users->addUniqueIndex(['email'], 'UNIQ_1483A5E9E7927C74');
        $users->addUniqueIndex(['matricule'], 'UNIQ_1483A5E912B2DC9C');

        $projects = $schema->createTable('projects');
        $projects->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $projects->addColumn('nom', Types::STRING, ['length' => 255]);
        $projects->addColumn('created_at', Types::DATETIME_IMMUTABLE);
        $projects->addColumn('updated_at', Types::DATETIME_IMMUTABLE);
        $projects->setPrimaryKey(['id']);
        $projects->addUniqueIndex(['nom'], 'UNIQ_5C93B3A46C6E55B5');

        $activities = $schema->createTable('activities');
        $activities->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $activities->addColumn('intitule', Types::TEXT);
        $activities->addColumn('date_debut', Types::DATE_IMMUTABLE, ['notnull' => false]);
        $activities->addColumn('date_fin', Types::DATE_IMMUTABLE, ['notnull' => false]);
        $activities->addColumn('echeance', Types::DATE_IMMUTABLE, ['notnull' => false]);
        $activities->addColumn('statut', Types::STRING, ['length' => 30]);
        $activities->addColumn('avancement', Types::SMALLINT, ['default' => 0]);
        $activities->addColumn('motif', Types::STRING, ['length' => 255, 'notnull' => false]);
        $activities->addColumn('observations', Types::TEXT, ['notnull' => false]);
        $activities->addColumn('superviseur', Types::STRING, ['length' => 255, 'notnull' => false]);
        $activities->addColumn('source_import', Types::STRING, ['length' => 20, 'notnull' => false]);
        $activities->addColumn('responsable_brut', Types::STRING, ['length' => 255, 'notnull' => false]);
        $activities->addColumn('archived_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $activities->addColumn('deleted_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $activities->addColumn('org_unit_id', Types::INTEGER, ['notnull' => false]);
        $activities->addColumn('created_at', Types::DATETIME_IMMUTABLE);
        $activities->addColumn('updated_at', Types::DATETIME_IMMUTABLE);
        $activities->addColumn('project_id', Types::INTEGER);
        $activities->addColumn('archived_by_id', Types::INTEGER, ['notnull' => false]);
        $activities->addColumn('updated_by_id', Types::INTEGER, ['notnull' => false]);
        $activities->setPrimaryKey(['id']);
        $activities->addIndex(['statut'], 'idx_activities_statut');
        $activities->addIndex(['archived_at'], 'idx_activities_archived_at');
        $activities->addIndex(['project_id'], 'IDX_B5F1AFE5166D1F9C');
        $activities->addIndex(['archived_by_id'], 'IDX_B5F1AFE577BE2925');
        $activities->addIndex(['updated_by_id'], 'IDX_B5F1AFE5896DBBDE');
        $activities->addForeignKeyConstraint('projects', ['project_id'], ['id'], [], 'FK_B5F1AFE5166D1F9C');
        $activities->addForeignKeyConstraint('users', ['archived_by_id'], ['id'], ['onDelete' => 'SET NULL'], 'FK_B5F1AFE577BE2925');
        $activities->addForeignKeyConstraint('users', ['updated_by_id'], ['id'], ['onDelete' => 'SET NULL'], 'FK_B5F1AFE5896DBBDE');

        $logs = $schema->createTable('activity_logs');
        $logs->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $logs->addColumn('champ', Types::STRING, ['length' => 60]);
        $logs->addColumn('ancienne_valeur', Types::TEXT, ['notnull' => false]);
        $logs->addColumn('nouvelle_valeur', Types::TEXT, ['notnull' => false]);
        $logs->addColumn('created_at', Types::DATETIME_IMMUTABLE);
        $logs->addColumn('activity_id', Types::INTEGER);
        $logs->addColumn('user_id', Types::INTEGER, ['notnull' => false]);
        $logs->setPrimaryKey(['id']);
        $logs->addIndex(['activity_id', 'created_at'], 'idx_activity_logs_activity');
        $logs->addIndex(['activity_id'], 'IDX_F34B1DCE81C06096');
        $logs->addIndex(['user_id'], 'IDX_F34B1DCEA76ED395');
        $logs->addForeignKeyConstraint('activities', ['activity_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_F34B1DCE81C06096');
        $logs->addForeignKeyConstraint('users', ['user_id'], ['id'], ['onDelete' => 'SET NULL'], 'FK_F34B1DCEA76ED395');

        $assignations = $schema->createTable('activity_user');
        $assignations->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $assignations->addColumn('role', Types::STRING, ['length' => 20]);
        $assignations->addColumn('activity_id', Types::INTEGER);
        $assignations->addColumn('user_id', Types::INTEGER);
        $assignations->setPrimaryKey(['id']);
        $assignations->addUniqueIndex(['activity_id', 'user_id', 'role'], 'uniq_activity_user_role');
        $assignations->addIndex(['activity_id'], 'IDX_8E570DDB81C06096');
        $assignations->addIndex(['user_id'], 'IDX_8E570DDBA76ED395');
        $assignations->addForeignKeyConstraint('activities', ['activity_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_8E570DDB81C06096');
        $assignations->addForeignKeyConstraint('users', ['user_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_8E570DDBA76ED395');

        $tasks = $schema->createTable('tasks');
        $tasks->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $tasks->addColumn('intitule', Types::STRING, ['length' => 500]);
        $tasks->addColumn('fait', Types::BOOLEAN, ['default' => false]);
        $tasks->addColumn('echeance', Types::DATE_IMMUTABLE, ['notnull' => false]);
        $tasks->addColumn('ordre', Types::INTEGER, ['default' => 0]);
        $tasks->addColumn('created_at', Types::DATETIME_IMMUTABLE);
        $tasks->addColumn('updated_at', Types::DATETIME_IMMUTABLE);
        $tasks->addColumn('activity_id', Types::INTEGER);
        $tasks->addColumn('assignee_id', Types::INTEGER, ['notnull' => false]);
        $tasks->addColumn('created_by_id', Types::INTEGER, ['notnull' => false]);
        $tasks->setPrimaryKey(['id']);
        $tasks->addIndex(['activity_id'], 'IDX_5058659781C06096');
        $tasks->addIndex(['assignee_id'], 'IDX_5058659759EC7D60');
        $tasks->addIndex(['created_by_id'], 'IDX_50586597B03A8386');
        $tasks->addForeignKeyConstraint('activities', ['activity_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_5058659781C06096');
        $tasks->addForeignKeyConstraint('users', ['assignee_id'], ['id'], ['onDelete' => 'SET NULL'], 'FK_5058659759EC7D60');
        $tasks->addForeignKeyConstraint('users', ['created_by_id'], ['id'], ['onDelete' => 'SET NULL'], 'FK_50586597B03A8386');
    }

    public function down(Schema $schema): void
    {
        // Les tables qui portent des clés étrangères partent en premier.
        foreach (['tasks', 'activity_user', 'activity_logs', 'activities', 'projects', 'users'] as $table) {
            $schema->dropTable($table);
        }
    }
}
