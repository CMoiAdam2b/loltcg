<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds the PvE story mode (acts, stages, player progress) and links battle matches to story stages.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE story_act (
                id INT AUTO_INCREMENT NOT NULL,
                numero INT NOT NULL,
                titre VARCHAR(150) NOT NULL,
                era_label VARCHAR(150) NOT NULL,
                description LONGTEXT DEFAULT NULL,
                ordre INT NOT NULL,
                est_actif TINYINT NOT NULL,
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE story_stage (
                id INT AUTO_INCREMENT NOT NULL,
                act_id INT NOT NULL,
                ordre INT NOT NULL,
                titre VARCHAR(150) NOT NULL,
                lore_intro LONGTEXT NOT NULL,
                difficulte VARCHAR(30) NOT NULL,
                first_win_reward INT NOT NULL,
                replay_reward INT NOT NULL,
                INDEX IDX_STORY_STAGE_ACT (act_id),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE story_stage_card (
                story_stage_id INT NOT NULL,
                card_id INT NOT NULL,
                INDEX IDX_STORY_STAGE_CARD_STAGE (story_stage_id),
                INDEX IDX_STORY_STAGE_CARD_CARD (card_id),
                PRIMARY KEY(story_stage_id, card_id)
            ) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql(
            'CREATE TABLE user_story_progress (
                id INT AUTO_INCREMENT NOT NULL,
                user_id INT NOT NULL,
                stage_id INT NOT NULL,
                completed_at DATETIME NOT NULL,
                victories_count INT NOT NULL,
                INDEX IDX_USER_STORY_PROGRESS_USER (user_id),
                INDEX IDX_USER_STORY_PROGRESS_STAGE (stage_id),
                UNIQUE INDEX UNIQ_USER_STORY_PROGRESS (user_id, stage_id),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4',
        );

        $this->addSql('ALTER TABLE story_stage ADD CONSTRAINT FK_STORY_STAGE_ACT FOREIGN KEY (act_id) REFERENCES story_act (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE story_stage_card ADD CONSTRAINT FK_STORY_STAGE_CARD_STAGE FOREIGN KEY (story_stage_id) REFERENCES story_stage (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE story_stage_card ADD CONSTRAINT FK_STORY_STAGE_CARD_CARD FOREIGN KEY (card_id) REFERENCES card (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_story_progress ADD CONSTRAINT FK_USER_STORY_PROGRESS_USER FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_story_progress ADD CONSTRAINT FK_USER_STORY_PROGRESS_STAGE FOREIGN KEY (stage_id) REFERENCES story_stage (id) ON DELETE CASCADE');

        $this->addSql('ALTER TABLE battle_match ADD story_stage_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE battle_match ADD CONSTRAINT FK_BATTLE_MATCH_STORY_STAGE FOREIGN KEY (story_stage_id) REFERENCES story_stage (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_BATTLE_MATCH_STORY_STAGE ON battle_match (story_stage_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE battle_match DROP FOREIGN KEY FK_BATTLE_MATCH_STORY_STAGE');
        $this->addSql('DROP INDEX IDX_BATTLE_MATCH_STORY_STAGE ON battle_match');
        $this->addSql('ALTER TABLE battle_match DROP story_stage_id');

        $this->addSql('ALTER TABLE user_story_progress DROP FOREIGN KEY FK_USER_STORY_PROGRESS_USER');
        $this->addSql('ALTER TABLE user_story_progress DROP FOREIGN KEY FK_USER_STORY_PROGRESS_STAGE');
        $this->addSql('ALTER TABLE story_stage_card DROP FOREIGN KEY FK_STORY_STAGE_CARD_STAGE');
        $this->addSql('ALTER TABLE story_stage_card DROP FOREIGN KEY FK_STORY_STAGE_CARD_CARD');
        $this->addSql('ALTER TABLE story_stage DROP FOREIGN KEY FK_STORY_STAGE_ACT');

        $this->addSql('DROP TABLE user_story_progress');
        $this->addSql('DROP TABLE story_stage_card');
        $this->addSql('DROP TABLE story_stage');
        $this->addSql('DROP TABLE story_act');
    }
}
