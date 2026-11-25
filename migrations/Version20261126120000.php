<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261126120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Removes the database default from the ultimate cooldown setting.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE game_settings ALTER ultimate_cooldown_turns DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE game_settings ALTER ultimate_cooldown_turns SET DEFAULT 3');
    }
}
