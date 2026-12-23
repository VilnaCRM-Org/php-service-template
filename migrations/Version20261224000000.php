<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the tables of vilnacrm/messenger-kafka';
    }

    public function up(Schema $schema): void
    {
        $this->createOutbox();
        $this->indexOutbox();
        $this->createProcessedMessages();
        $this->createDeadLetters();
        $this->tuneTables();
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE kafka_dead_letters');
        $this->addSql('DROP TABLE processed_messages');
        $this->addSql('DROP TABLE outbox_messages');
    }

    private function createOutbox(): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE outbox_messages (
                position BIGINT GENERATED ALWAYS AS IDENTITY,
                id UUID NOT NULL,
                topic TEXT NOT NULL,
                record_key TEXT NOT NULL,
                event_type TEXT NOT NULL,
                payload TEXT NOT NULL,
                occurred_at TIMESTAMPTZ NOT NULL,
                published_at TIMESTAMPTZ,
                claim_token UUID,
                claimed_until TIMESTAMPTZ,
                attempts INTEGER NOT NULL DEFAULT 0,
                CONSTRAINT outbox_messages_pkey PRIMARY KEY (position),
                CONSTRAINT outbox_messages_delivery_key UNIQUE (id, event_type)
            )
            SQL);
    }

    private function indexOutbox(): void
    {
        $this->addSql(<<<'SQL'
            CREATE INDEX outbox_messages_pending_idx
            ON outbox_messages (position) WHERE published_at IS NULL
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX outbox_messages_pending_key_idx
            ON outbox_messages (record_key, position) WHERE published_at IS NULL
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX outbox_messages_published_at_idx
            ON outbox_messages (published_at) WHERE published_at IS NOT NULL
            SQL);
    }

    private function createProcessedMessages(): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE processed_messages (
                consumer TEXT NOT NULL,
                event_id UUID NOT NULL,
                event_type TEXT NOT NULL,
                processed_at TIMESTAMPTZ NOT NULL DEFAULT now(),
                CONSTRAINT processed_messages_pkey
                    PRIMARY KEY (consumer, event_id, event_type)
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX processed_messages_processed_at_idx
            ON processed_messages (processed_at)
            SQL);
    }

    private function createDeadLetters(): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE kafka_dead_letters (
                source_topic TEXT NOT NULL,
                source_partition INTEGER NOT NULL,
                source_offset BIGINT NOT NULL,
                original_topic TEXT NOT NULL,
                record_key TEXT,
                event_id TEXT,
                event_type TEXT,
                payload TEXT NOT NULL,
                attempts INTEGER NOT NULL,
                error_class TEXT NOT NULL,
                error_message TEXT NOT NULL,
                failed_at TIMESTAMPTZ NOT NULL,
                CONSTRAINT kafka_dead_letters_pkey
                    PRIMARY KEY (source_topic, source_partition, source_offset)
            )
            SQL);
    }

    private function tuneTables(): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE outbox_messages SET (
                fillfactor = 85,
                autovacuum_vacuum_scale_factor = 0.02,
                autovacuum_vacuum_threshold = 5000,
                autovacuum_vacuum_insert_scale_factor = 0.02,
                autovacuum_analyze_scale_factor = 0,
                autovacuum_analyze_threshold = 5000
            )
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE processed_messages SET (
                autovacuum_vacuum_scale_factor = 0.02,
                autovacuum_vacuum_threshold = 5000
            )
            SQL);
    }
}
