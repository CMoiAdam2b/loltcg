<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261126110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds the configurable ultimate cooldown in turns.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE game_settings ADD ultimate_cooldown_turns INT NOT NULL DEFAULT 3');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE game_settings DROP ultimate_cooldown_turns');
    }
}
