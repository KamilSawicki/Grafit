<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261204132807 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE notes_relations (note_id INT NOT NULL, related_id INT NOT NULL, PRIMARY KEY (note_id, related_id))');
        $this->addSql('CREATE INDEX IDX_B5D12A4526ED0855 ON notes_relations (note_id)');
        $this->addSql('CREATE INDEX IDX_B5D12A454162C001 ON notes_relations (related_id)');
        $this->addSql('ALTER TABLE notes_relations ADD CONSTRAINT FK_B5D12A4526ED0855 FOREIGN KEY (note_id) REFERENCES notes (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE notes_relations ADD CONSTRAINT FK_B5D12A454162C001 FOREIGN KEY (related_id) REFERENCES notes (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE notes_relations DROP CONSTRAINT FK_B5D12A4526ED0855');
        $this->addSql('ALTER TABLE notes_relations DROP CONSTRAINT FK_B5D12A454162C001');
        $this->addSql('DROP TABLE notes_relations');
    }
}
