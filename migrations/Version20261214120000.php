<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds PvP duels (matchmaking + turn-based state) and configurable PvP rewards.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE game_settings ADD pvp_victory_reward INT NOT NULL DEFAULT 50, ADD pvp_defeat_reward INT NOT NULL DEFAULT 10');
        $this->addSql('ALTER TABLE game_settings ALTER pvp_victory_reward DROP DEFAULT');
        $this->addSql('ALTER TABLE game_settings ALTER pvp_defeat_reward DROP DEFAULT');

        $this->addSql(
            'CREATE TABLE pvp_match (
                id INT AUTO_INCREMENT NOT NULL,
                player1_id INT NOT NULL,
                player2_id INT DEFAULT NULL,
                deck1_id INT NOT NULL,
                deck2_id INT DEFAULT NULL,
                winner_id INT DEFAULT NULL,
                status VARCHAR(20) NOT NULL,
                state JSON DEFAULT NULL,
                current_turn_user_id INT DEFAULT NULL,
                reward_winner INT NOT NULL,
                created_at DATETIME NOT NULL,
                last_action_at DATETIME NOT NULL,
                completed_at DATETIME DEFAULT NULL,
                INDEX IDX_PVP_MATCH_PLAYER1 (player1_id),
                INDEX IDX_PVP_MATCH_PLAYER2 (player2_id),
                INDEX IDX_PVP_MATCH_DECK1 (deck1_id),
                INDEX IDX_PVP_MATCH_DECK2 (deck2_id),
                INDEX IDX_PVP_MATCH_WINNER (winner_id),
                INDEX IDX_PVP_MATCH_STATUS (status, created_at),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql('ALTER TABLE pvp_match ADD CONSTRAINT FK_PVP_MATCH_PLAYER1 FOREIGN KEY (player1_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE pvp_match ADD CONSTRAINT FK_PVP_MATCH_PLAYER2 FOREIGN KEY (player2_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE pvp_match ADD CONSTRAINT FK_PVP_MATCH_DECK1 FOREIGN KEY (deck1_id) REFERENCES deck (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE pvp_match ADD CONSTRAINT FK_PVP_MATCH_DECK2 FOREIGN KEY (deck2_id) REFERENCES deck (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE pvp_match ADD CONSTRAINT FK_PVP_MATCH_WINNER FOREIGN KEY (winner_id) REFERENCES user (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE pvp_match DROP FOREIGN KEY FK_PVP_MATCH_PLAYER1');
        $this->addSql('ALTER TABLE pvp_match DROP FOREIGN KEY FK_PVP_MATCH_PLAYER2');
        $this->addSql('ALTER TABLE pvp_match DROP FOREIGN KEY FK_PVP_MATCH_DECK1');
        $this->addSql('ALTER TABLE pvp_match DROP FOREIGN KEY FK_PVP_MATCH_DECK2');
        $this->addSql('ALTER TABLE pvp_match DROP FOREIGN KEY FK_PVP_MATCH_WINNER');
        $this->addSql('DROP TABLE pvp_match');
        $this->addSql('ALTER TABLE game_settings DROP pvp_victory_reward, DROP pvp_defeat_reward');
    }
}
