<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261126100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Moves gameplay balance and booster pricing into admin-editable database settings.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE booster ADD price INT NOT NULL DEFAULT 100');
        $this->addSql('ALTER TABLE user ALTER pieces SET DEFAULT 0');
        $this->addSql(
            'CREATE TABLE game_settings (
                id INT NOT NULL,
                starting_pieces INT NOT NULL,
                easy_victory_reward INT NOT NULL,
                normal_victory_reward INT NOT NULL,
                boss_victory_reward INT NOT NULL,
                mana_regeneration_percent INT NOT NULL,
                mana_on_kill INT NOT NULL,
                fallback_basic_skill_cost_percent INT NOT NULL,
                fallback_ultimate_cost_percent INT NOT NULL,
                basic_skill_damage_percent INT NOT NULL,
                ultimate_damage_percent INT NOT NULL,
                bot_ultimate_chance_percent INT NOT NULL,
                bot_skill_chance_percent INT NOT NULL,
                damage_variance_min_percent INT NOT NULL,
                damage_variance_max_percent INT NOT NULL,
                critical_chance_percent INT NOT NULL,
                critical_damage_percent INT NOT NULL,
                synergy_attack_bonus_percent INT NOT NULL,
                synergy_min_champion_count INT NOT NULL,
                default_max_mana INT NOT NULL,
                guaranteed_last_card_min_rarity_order INT NOT NULL,
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'INSERT INTO game_settings (
                id, starting_pieces, easy_victory_reward, normal_victory_reward, boss_victory_reward,
                mana_regeneration_percent, mana_on_kill, fallback_basic_skill_cost_percent,
                fallback_ultimate_cost_percent, basic_skill_damage_percent, ultimate_damage_percent,
                bot_ultimate_chance_percent, bot_skill_chance_percent, damage_variance_min_percent,
                damage_variance_max_percent, critical_chance_percent, critical_damage_percent,
                synergy_attack_bonus_percent, synergy_min_champion_count, default_max_mana,
                guaranteed_last_card_min_rarity_order
            ) VALUES (1, 200, 25, 50, 75, 10, 20, 20, 50, 150, 200, 25, 45, 92, 108, 12, 135, 10, 2, 100, 2)',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE game_settings');
        $this->addSql('ALTER TABLE booster DROP price');
        $this->addSql('ALTER TABLE user ALTER pieces SET DEFAULT 200');
    }
}
