<?php

declare(strict_types=1);

namespace Neos\Flow\Persistence\Doctrine\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The list of blocked and allowed addresses, and the failed sign-ins.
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
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Migration can only be executed safely on PostgreSQL.',
        );

        $this->addSql('CREATE TABLE calmfox_ipblocklist_entry (persistence_object_identifier VARCHAR(40) NOT NULL, kind VARCHAR(16) NOT NULL, network VARCHAR(64) NOT NULL, scope VARCHAR(16) NOT NULL, source VARCHAR(16) NOT NULL, note VARCHAR(255) NOT NULL, createdby VARCHAR(255) DEFAULT NULL, createdat TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, expiresat TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(persistence_object_identifier))');
        $this->addSql('CREATE INDEX calmfox_ipblocklist_entry_active ON calmfox_ipblocklist_entry (expiresat)');
        $this->addSql('CREATE INDEX calmfox_ipblocklist_entry_network ON calmfox_ipblocklist_entry (network, source)');
        $this->addSql('COMMENT ON COLUMN calmfox_ipblocklist_entry.createdat IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN calmfox_ipblocklist_entry.expiresat IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE calmfox_ipblocklist_attempt (persistence_object_identifier VARCHAR(40) NOT NULL, address VARCHAR(45) NOT NULL, subject VARCHAR(64) NOT NULL, username VARCHAR(64) NOT NULL, provider VARCHAR(255) NOT NULL, occurredat TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(persistence_object_identifier))');
        $this->addSql('CREATE INDEX calmfox_ipblocklist_attempt_subject ON calmfox_ipblocklist_attempt (subject, occurredat)');
        $this->addSql('CREATE INDEX calmfox_ipblocklist_attempt_time ON calmfox_ipblocklist_attempt (occurredat)');
        $this->addSql('COMMENT ON COLUMN calmfox_ipblocklist_attempt.occurredat IS \'(DC2Type:datetime_immutable)\'');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Migration can only be executed safely on PostgreSQL.',
        );

        $this->addSql('DROP TABLE calmfox_ipblocklist_entry');
        $this->addSql('DROP TABLE calmfox_ipblocklist_attempt');
    }
}
