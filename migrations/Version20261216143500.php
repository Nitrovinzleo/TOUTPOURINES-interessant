<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Migration initiale MySQL 8.0 : création des tables engine, team, driver, infraction et user.
 *
 * [ORAL - À quoi sert cette migration ?]
 * Elle permet de versionner le schéma SQL de la base de données dans Git.
 * Sur n'importe quel poste (ex: celui du correcteur), `php bin/console doctrine:migrations:migrate`
 * recrée exactement les mêmes tables, index, clés uniques et clés étrangères sur MySQL.
 */
final class Version20261216143500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Création du schéma F1 Infractions (engine, team, driver, infraction, user) compatible MySQL';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE engine (id INT AUTO_INCREMENT NOT NULL, brand VARCHAR(100) NOT NULL, UNIQUE INDEX UNIQ_E8A81A8D1C52F958 (brand), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE team (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(100) NOT NULL, engine_id INT NOT NULL, UNIQUE INDEX UNIQ_C4E0A61F5E237E06 (name), INDEX IDX_C4E0A61FE78C9C0A (engine_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE driver (id INT AUTO_INCREMENT NOT NULL, first_name VARCHAR(50) NOT NULL, last_name VARCHAR(150) NOT NULL, licence_points INT DEFAULT 12 NOT NULL, f1_start_date DATE NOT NULL, role VARCHAR(20) NOT NULL, status VARCHAR(20) DEFAULT \'actif\' NOT NULL, team_id INT NOT NULL, INDEX IDX_11667CD9296CD8AE (team_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE infraction (id INT AUTO_INCREMENT NOT NULL, race_name VARCHAR(150) NOT NULL, description LONGTEXT NOT NULL, infraction_date DATETIME NOT NULL, penalty_points INT DEFAULT NULL, fine_amount DOUBLE PRECISION DEFAULT NULL, driver_id INT DEFAULT NULL, team_id INT DEFAULT NULL, INDEX IDX_C1A458F5C3423909 (driver_id), INDEX IDX_C1A458F5296CD8AE (team_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE user (id INT AUTO_INCREMENT NOT NULL, username VARCHAR(180) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, UNIQUE INDEX UNIQ_IDENTIFIER_USERNAME (username), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql('ALTER TABLE team ADD CONSTRAINT FK_C4E0A61FE78C9C0A FOREIGN KEY (engine_id) REFERENCES engine (id)');
        $this->addSql('ALTER TABLE driver ADD CONSTRAINT FK_11667CD9296CD8AE FOREIGN KEY (team_id) REFERENCES team (id)');
        $this->addSql('ALTER TABLE infraction ADD CONSTRAINT FK_C1A458F5C3423909 FOREIGN KEY (driver_id) REFERENCES driver (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE infraction ADD CONSTRAINT FK_C1A458F5296CD8AE FOREIGN KEY (team_id) REFERENCES team (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE team DROP FOREIGN KEY FK_C4E0A61FE78C9C0A');
        $this->addSql('ALTER TABLE driver DROP FOREIGN KEY FK_11667CD9296CD8AE');
        $this->addSql('ALTER TABLE infraction DROP FOREIGN KEY FK_C1A458F5C3423909');
        $this->addSql('ALTER TABLE infraction DROP FOREIGN KEY FK_C1A458F5296CD8AE');

        $this->addSql('DROP TABLE infraction');
        $this->addSql('DROP TABLE driver');
        $this->addSql('DROP TABLE team');
        $this->addSql('DROP TABLE engine');
        $this->addSql('DROP TABLE user');
    }
}
