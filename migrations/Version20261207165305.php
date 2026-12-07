<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261207165305 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Per-user note numbers (N-1, N-2, …) assigned to existing notes by creation date';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE notes ADD number INT DEFAULT NULL');
        $this->addSql('UPDATE notes SET number = numbered.number FROM (SELECT id, ROW_NUMBER() OVER (PARTITION BY user_id ORDER BY created_at, id) AS number FROM notes) AS numbered WHERE notes.id = numbered.id');
        $this->addSql('ALTER TABLE notes ALTER number SET NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_NOTES_USER_NUMBER ON notes (user_id, number)');
        $this->addSql('ALTER TABLE "user" ADD last_note_number INT DEFAULT 0 NOT NULL');
        $this->addSql('UPDATE "user" SET last_note_number = numbers.max FROM (SELECT user_id, MAX(number) AS max FROM notes GROUP BY user_id) AS numbers WHERE "user".id = numbers.user_id');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_NOTES_USER_NUMBER');
        $this->addSql('ALTER TABLE notes DROP number');
        $this->addSql('ALTER TABLE "user" DROP last_note_number');
    }
}
