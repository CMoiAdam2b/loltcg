<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds the disenchant value (pieces) to rarities for recycling duplicate cards.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE rarity ADD disenchant_value INT DEFAULT 10 NOT NULL');
        $this->addSql(
            'UPDATE rarity SET disenchant_value = CASE ordre
                WHEN 1 THEN 10
                WHEN 2 THEN 25
                WHEN 3 THEN 60
                WHEN 4 THEN 150
                WHEN 5 THEN 400
                ELSE disenchant_value
            END',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE rarity DROP disenchant_value');
    }
}
