<?php

declare(strict_types=1);

namespace Neos\Flow\Persistence\Doctrine\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The list of blocked and allowed addresses, and the failed sign-ins.
 *
 * The platform check names MySQLPlatform, which both MySQL and MariaDB extend in DBAL 3 (Neos 9)
 * and which is the same class as DBAL 2's MySqlPlatform (Neos 8): PHP compares class names
 * without regard to case.
 */
final class Version20261220120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Calmfox.IpBlocklist: blocked and allowed addresses, and failed sign-ins';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\MySQLPlatform,
            'Migration can only be executed safely on MySQL or MariaDB.',
        );

        $this->addSql('CREATE TABLE calmfox_ipblocklist_entry (persistence_object_identifier VARCHAR(40) NOT NULL, kind VARCHAR(16) NOT NULL, network VARCHAR(64) NOT NULL, scope VARCHAR(16) NOT NULL, source VARCHAR(16) NOT NULL, note VARCHAR(255) NOT NULL, createdby VARCHAR(255) DEFAULT NULL, createdat DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', expiresat DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX calmfox_ipblocklist_entry_active (expiresat), INDEX calmfox_ipblocklist_entry_network (network, source), PRIMARY KEY(persistence_object_identifier)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE calmfox_ipblocklist_attempt (persistence_object_identifier VARCHAR(40) NOT NULL, address VARCHAR(45) NOT NULL, subject VARCHAR(64) NOT NULL, username VARCHAR(64) NOT NULL, provider VARCHAR(255) NOT NULL, occurredat DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX calmfox_ipblocklist_attempt_subject (subject, occurredat), INDEX calmfox_ipblocklist_attempt_time (occurredat), PRIMARY KEY(persistence_object_identifier)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\MySQLPlatform,
            'Migration can only be executed safely on MySQL or MariaDB.',
        );

        $this->addSql('DROP TABLE calmfox_ipblocklist_entry');
        $this->addSql('DROP TABLE calmfox_ipblocklist_attempt');
    }
}
