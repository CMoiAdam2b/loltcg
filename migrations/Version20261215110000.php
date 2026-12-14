<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261215110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds unique invitation codes to private PvP matches.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE pvp_match ADD invite_code VARCHAR(8) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_PVP_MATCH_INVITE_CODE ON pvp_match (invite_code)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_PVP_MATCH_INVITE_CODE ON pvp_match');
        $this->addSql('ALTER TABLE pvp_match DROP invite_code');
    }
}
