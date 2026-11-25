<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261126090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds configurable potions and migrates existing player potion stocks.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE potion (
                id INT AUTO_INCREMENT NOT NULL,
                name VARCHAR(100) NOT NULL,
                description LONGTEXT DEFAULT NULL,
                price INT NOT NULL,
                effect_type VARCHAR(20) NOT NULL,
                effect_percent INT NOT NULL,
                active TINYINT(1) NOT NULL DEFAULT 1,
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE user_potion (
                id INT AUTO_INCREMENT NOT NULL,
                user_id INT NOT NULL,
                potion_id INT NOT NULL,
                quantity INT NOT NULL DEFAULT 0,
                INDEX IDX_USER_POTION_USER (user_id),
                INDEX IDX_USER_POTION_POTION (potion_id),
                UNIQUE INDEX UNIQ_USER_POTION (user_id, potion_id),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql('ALTER TABLE user_potion ADD CONSTRAINT FK_USER_POTION_USER FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_potion ADD CONSTRAINT FK_USER_POTION_POTION FOREIGN KEY (potion_id) REFERENCES potion (id) ON DELETE CASCADE');
        $this->addSql(
            "INSERT INTO potion (name, description, price, effect_type, effect_percent, active) VALUES
                ('Potion de vie', 'Rend jusqu’à 30 % des PV max du champion actif.', 50, 'health', 30, 1),
                ('Potion de mana', 'Rend jusqu’à 30 % du mana max du champion actif.', 50, 'mana', 30, 1)",
        );
        $this->addSql(
            "INSERT INTO user_potion (user_id, potion_id, quantity)
                SELECT u.id, p.id, u.health_potions
                FROM user u
                INNER JOIN potion p ON p.name = 'Potion de vie'
                WHERE u.health_potions > 0",
        );
        $this->addSql(
            "INSERT INTO user_potion (user_id, potion_id, quantity)
                SELECT u.id, p.id, u.mana_potions
                FROM user u
                INNER JOIN potion p ON p.name = 'Potion de mana'
                WHERE u.mana_potions > 0",
        );
        $this->addSql('ALTER TABLE user DROP health_potions, DROP mana_potions');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD health_potions INT NOT NULL DEFAULT 0, ADD mana_potions INT NOT NULL DEFAULT 0');
        $this->addSql(
            "UPDATE user u SET
                health_potions = COALESCE((
                    SELECT SUM(up.quantity)
                    FROM user_potion up
                    INNER JOIN potion p ON p.id = up.potion_id
                    WHERE up.user_id = u.id AND p.name = 'Potion de vie'
                ), 0),
                mana_potions = COALESCE((
                    SELECT SUM(up.quantity)
                    FROM user_potion up
                    INNER JOIN potion p ON p.id = up.potion_id
                    WHERE up.user_id = u.id AND p.name = 'Potion de mana'
                ), 0)",
        );
        $this->addSql('DROP TABLE user_potion');
        $this->addSql('DROP TABLE potion');
    }
}
