<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Schéma initial : users, projects, activities, activity_user, tasks,
 * activity_logs (§10 du brief, révision du 01/12/2026).
 */
final class Version20261201095702 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Schéma initial du suivi des activités DI';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE activities (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, intitule CLOB NOT NULL, date_debut DATE DEFAULT NULL, date_fin DATE DEFAULT NULL, echeance DATE DEFAULT NULL, statut VARCHAR(30) NOT NULL, avancement SMALLINT DEFAULT 0 NOT NULL, motif VARCHAR(255) DEFAULT NULL, observations CLOB DEFAULT NULL, superviseur VARCHAR(255) DEFAULT NULL, source_import VARCHAR(20) DEFAULT NULL, responsable_brut VARCHAR(255) DEFAULT NULL, archived_at DATETIME DEFAULT NULL, deleted_at DATETIME DEFAULT NULL, org_unit_id INTEGER DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, project_id INTEGER NOT NULL, archived_by_id INTEGER DEFAULT NULL, updated_by_id INTEGER DEFAULT NULL, CONSTRAINT FK_B5F1AFE5166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_B5F1AFE577BE2925 FOREIGN KEY (archived_by_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_B5F1AFE5896DBBDE FOREIGN KEY (updated_by_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX idx_activities_statut ON activities (statut)');
        $this->addSql('CREATE INDEX idx_activities_archived_at ON activities (archived_at)');
        $this->addSql('CREATE INDEX IDX_B5F1AFE5166D1F9C ON activities (project_id)');
        $this->addSql('CREATE INDEX IDX_B5F1AFE577BE2925 ON activities (archived_by_id)');
        $this->addSql('CREATE INDEX IDX_B5F1AFE5896DBBDE ON activities (updated_by_id)');
        $this->addSql('CREATE TABLE activity_logs (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, champ VARCHAR(60) NOT NULL, ancienne_valeur CLOB DEFAULT NULL, nouvelle_valeur CLOB DEFAULT NULL, created_at DATETIME NOT NULL, activity_id INTEGER NOT NULL, user_id INTEGER DEFAULT NULL, CONSTRAINT FK_F34B1DCE81C06096 FOREIGN KEY (activity_id) REFERENCES activities (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_F34B1DCEA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX idx_activity_logs_activity ON activity_logs (activity_id, created_at)');
        $this->addSql('CREATE INDEX IDX_F34B1DCE81C06096 ON activity_logs (activity_id)');
        $this->addSql('CREATE INDEX IDX_F34B1DCEA76ED395 ON activity_logs (user_id)');
        $this->addSql('CREATE TABLE activity_user (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, role VARCHAR(20) NOT NULL, activity_id INTEGER NOT NULL, user_id INTEGER NOT NULL, CONSTRAINT FK_8E570DDB81C06096 FOREIGN KEY (activity_id) REFERENCES activities (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_8E570DDBA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX uniq_activity_user_role ON activity_user (activity_id, user_id, role)');
        $this->addSql('CREATE INDEX IDX_8E570DDB81C06096 ON activity_user (activity_id)');
        $this->addSql('CREATE INDEX IDX_8E570DDBA76ED395 ON activity_user (user_id)');
        $this->addSql('CREATE TABLE projects (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, nom VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_5C93B3A46C6E55B5 ON projects (nom)');
        $this->addSql('CREATE TABLE tasks (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, intitule VARCHAR(500) NOT NULL, fait BOOLEAN DEFAULT 0 NOT NULL, echeance DATE DEFAULT NULL, ordre INTEGER DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, activity_id INTEGER NOT NULL, assignee_id INTEGER DEFAULT NULL, created_by_id INTEGER DEFAULT NULL, CONSTRAINT FK_5058659781C06096 FOREIGN KEY (activity_id) REFERENCES activities (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_5058659759EC7D60 FOREIGN KEY (assignee_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_50586597B03A8386 FOREIGN KEY (created_by_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_5058659781C06096 ON tasks (activity_id)');
        $this->addSql('CREATE INDEX IDX_5058659759EC7D60 ON tasks (assignee_id)');
        $this->addSql('CREATE INDEX IDX_50586597B03A8386 ON tasks (created_by_id)');
        $this->addSql('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, nom VARCHAR(120) NOT NULL, prenom VARCHAR(120) NOT NULL, email VARCHAR(180) NOT NULL, matricule VARCHAR(20) DEFAULT NULL, password VARCHAR(255) NOT NULL, fonction VARCHAR(180) DEFAULT NULL, role VARCHAR(20) NOT NULL, actif BOOLEAN DEFAULT 1 NOT NULL, must_change_password BOOLEAN DEFAULT 1 NOT NULL, a_verifier BOOLEAN DEFAULT 0 NOT NULL, org_unit_id INTEGER DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_1483A5E9E7927C74 ON users (email)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_1483A5E912B2DC9C ON users (matricule)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE activities');
        $this->addSql('DROP TABLE activity_logs');
        $this->addSql('DROP TABLE activity_user');
        $this->addSql('DROP TABLE projects');
        $this->addSql('DROP TABLE tasks');
        $this->addSql('DROP TABLE users');
    }
}
