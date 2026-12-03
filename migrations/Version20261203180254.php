<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261203180254 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE notes DROP CONSTRAINT fk_11ba68c727aca70');
        $this->addSql('ALTER TABLE notes ADD CONSTRAINT FK_11BA68C727ACA70 FOREIGN KEY (parent_id) REFERENCES notes (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE notes_revisions DROP CONSTRAINT fk_280cb7b826ed0855');
        $this->addSql('ALTER TABLE notes_revisions ALTER note_id SET NOT NULL');
        $this->addSql('ALTER TABLE notes_revisions ADD CONSTRAINT FK_280CB7B826ED0855 FOREIGN KEY (note_id) REFERENCES notes (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE notes DROP CONSTRAINT FK_11BA68C727ACA70');
        $this->addSql('ALTER TABLE notes ADD CONSTRAINT fk_11ba68c727aca70 FOREIGN KEY (parent_id) REFERENCES notes (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE notes_revisions DROP CONSTRAINT FK_280CB7B826ED0855');
        $this->addSql('ALTER TABLE notes_revisions ALTER note_id DROP NOT NULL');
        $this->addSql('ALTER TABLE notes_revisions ADD CONSTRAINT fk_280cb7b826ed0855 FOREIGN KEY (note_id) REFERENCES notes (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
    }
}
