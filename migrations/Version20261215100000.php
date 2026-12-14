<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Aligns story-stage join-table index names with Doctrine metadata.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE story_stage_card RENAME INDEX IDX_STORY_STAGE_CARD_STAGE TO IDX_F33A6CD6217DCF0F');
        $this->addSql('ALTER TABLE story_stage_card RENAME INDEX IDX_STORY_STAGE_CARD_CARD TO IDX_F33A6CD64ACC9A20');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE story_stage_card RENAME INDEX IDX_F33A6CD6217DCF0F TO IDX_STORY_STAGE_CARD_STAGE');
        $this->addSql('ALTER TABLE story_stage_card RENAME INDEX IDX_F33A6CD64ACC9A20 TO IDX_STORY_STAGE_CARD_CARD');
    }
}
