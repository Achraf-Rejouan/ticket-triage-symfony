<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Tickets plus their one-to-one classification, generated with
 * doctrine:migrations:diff against PostgreSQL 16.
 */
final class Version20261211211220 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create tickets and classifications tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE classifications (category VARCHAR(30) NOT NULL, priority VARCHAR(20) NOT NULL, language VARCHAR(2) NOT NULL, summary VARCHAR(200) NOT NULL, method VARCHAR(10) NOT NULL, provider VARCHAR(100) DEFAULT NULL, model VARCHAR(100) DEFAULT NULL, attempts INT NOT NULL, latency_ms INT DEFAULT NULL, prompt_tokens INT DEFAULT NULL, completion_tokens INT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, ticket_id UUID NOT NULL, PRIMARY KEY (ticket_id))');
        $this->addSql('CREATE TABLE tickets (id UUID NOT NULL, idempotency_key VARCHAR(255) NOT NULL, payload_hash VARCHAR(64) NOT NULL, subject VARCHAR(255) NOT NULL, body TEXT NOT NULL, status VARCHAR(20) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_54469DF47FD1C147 ON tickets (idempotency_key)');
        $this->addSql('ALTER TABLE classifications ADD CONSTRAINT FK_4A95A4E3700047D2 FOREIGN KEY (ticket_id) REFERENCES tickets (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE classifications DROP CONSTRAINT FK_4A95A4E3700047D2');
        $this->addSql('DROP TABLE classifications');
        $this->addSql('DROP TABLE tickets');
    }
}
