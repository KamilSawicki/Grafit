<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261216190700 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Note type (note or to-do list) and parameters with the task counter';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE notes ADD type VARCHAR(255) DEFAULT \'note\' NOT NULL');
        $this->addSql('ALTER TABLE notes ADD params JSONB DEFAULT \'{}\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE notes DROP type');
        $this->addSql('ALTER TABLE notes DROP params');
    }
}
