<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261125090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Stores Riot champion skills and player potion inventories.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            "ALTER TABLE card
                ADD mana INT NOT NULL DEFAULT 0,
                ADD mana_resource VARCHAR(50) NOT NULL DEFAULT 'Mana',
                ADD basic_skill_name VARCHAR(100) NOT NULL DEFAULT 'Compétence Q',
                ADD basic_skill_description LONGTEXT DEFAULT NULL,
                ADD basic_skill_cost INT NOT NULL DEFAULT 0,
                ADD ultimate_name VARCHAR(100) NOT NULL DEFAULT 'Ultime',
                ADD ultimate_description LONGTEXT DEFAULT NULL,
                ADD ultimate_cost INT NOT NULL DEFAULT 0",
        );
        $this->addSql(
            'ALTER TABLE user
                ADD health_potions INT NOT NULL DEFAULT 0,
                ADD mana_potions INT NOT NULL DEFAULT 0',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            'ALTER TABLE card
                DROP mana,
                DROP mana_resource,
                DROP basic_skill_name,
                DROP basic_skill_description,
                DROP basic_skill_cost,
                DROP ultimate_name,
                DROP ultimate_description,
                DROP ultimate_cost',
        );
        $this->addSql('ALTER TABLE user DROP health_potions, DROP mana_potions');
    }
}
