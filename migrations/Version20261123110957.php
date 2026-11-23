<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261123110957 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE bot_deck (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(100) NOT NULL, description LONGTEXT DEFAULT NULL, difficulte VARCHAR(30) NOT NULL, est_actif TINYINT NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE bot_deck_card (bot_deck_id INT NOT NULL, card_id INT NOT NULL, INDEX IDX_F103EE19EEEF25F9 (bot_deck_id), INDEX IDX_F103EE194ACC9A20 (card_id), PRIMARY KEY (bot_deck_id, card_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE bot_deck_card ADD CONSTRAINT FK_F103EE19EEEF25F9 FOREIGN KEY (bot_deck_id) REFERENCES bot_deck (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE bot_deck_card ADD CONSTRAINT FK_F103EE194ACC9A20 FOREIGN KEY (card_id) REFERENCES card (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user ADD last_activity_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE bot_deck_card DROP FOREIGN KEY FK_F103EE19EEEF25F9');
        $this->addSql('ALTER TABLE bot_deck_card DROP FOREIGN KEY FK_F103EE194ACC9A20');
        $this->addSql('DROP TABLE bot_deck');
        $this->addSql('DROP TABLE bot_deck_card');
        $this->addSql('ALTER TABLE user DROP last_activity_at');
    }
}
