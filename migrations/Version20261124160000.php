<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261124160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds player pieces and records combat rewards.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD pieces INT NOT NULL DEFAULT 200');
        $this->addSql('CREATE TABLE battle_match (id INT AUTO_INCREMENT NOT NULL, user_id INT NOT NULL, difficulty VARCHAR(30) NOT NULL, status VARCHAR(20) NOT NULL, reward INT NOT NULL, created_at DATETIME NOT NULL, completed_at DATETIME DEFAULT NULL, INDEX IDX_BATTLE_MATCH_USER (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE battle_match ADD CONSTRAINT FK_BATTLE_MATCH_USER FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');

        $this->addSql('CREATE TEMPORARY TABLE user_card_duplicates AS SELECT user_id, card_id, MIN(id) AS keep_id, SUM(quantite) AS total FROM user_card GROUP BY user_id, card_id HAVING COUNT(*) > 1');
        $this->addSql('UPDATE user_card uc INNER JOIN user_card_duplicates d ON d.keep_id = uc.id SET uc.quantite = d.total');
        $this->addSql('DELETE uc FROM user_card uc INNER JOIN user_card_duplicates d ON d.user_id = uc.user_id AND d.card_id = uc.card_id WHERE uc.id <> d.keep_id');
        $this->addSql('DROP TEMPORARY TABLE user_card_duplicates');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_USER_CARD_USER_CARD ON user_card (user_id, card_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_USER_CARD_USER_CARD ON user_card');
        $this->addSql('DROP TABLE battle_match');
        $this->addSql('ALTER TABLE user DROP pieces');
    }
}
