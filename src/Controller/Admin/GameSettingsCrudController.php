<?php

namespace App\Controller\Admin;

use App\Entity\GameSettings;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;

final class GameSettingsCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return GameSettings::class;
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield IntegerField::new('startingPieces', 'Pièces attribuées à l’inscription');
        yield IntegerField::new('easyVictoryReward', 'Récompense victoire facile');
        yield IntegerField::new('normalVictoryReward', 'Récompense victoire normale');
        yield IntegerField::new('bossVictoryReward', 'Récompense victoire boss');
        yield IntegerField::new('pvpVictoryReward', 'Récompense victoire PvP')
            ->setHelp('Versée au vainqueur d’un duel (K.O., abandon ou inactivité adverse).');
        yield IntegerField::new('pvpDefeatReward', 'Récompense défaite PvP')
            ->setHelp('Versée au perdant uniquement s’il a combattu jusqu’au K.O. (pas en cas d’abandon ni d’inactivité).');
        yield IntegerField::new('manaRegenerationPercent', 'Régénération du mana par tour (%)');
        yield IntegerField::new('manaOnKill', 'Mana récupéré après une élimination');
        yield IntegerField::new('ultimateCooldownTurns', 'Tours de recharge par champion')
            ->setHelp('Le décompte avance uniquement lorsque le champion concerné joue un tour.');
        yield IntegerField::new('fallbackBasicSkillCostPercent', 'Coût Q par défaut si Riot ne le fournit pas (%)')
            ->setHelp('Pourcentage du mana maximum de la carte.');
        yield IntegerField::new('fallbackUltimateCostPercent', 'Coût R par défaut si Riot ne le fournit pas (%)')
            ->setHelp('Pourcentage du mana maximum de la carte.');
        yield IntegerField::new('basicSkillDamagePercent', 'Dégâts de la compétence Q (%)')
            ->setHelp('Pourcentage de l’attaque de base : 150 = x1,5.');
        yield IntegerField::new('ultimateDamagePercent', 'Dégâts de l’ultime (%)')
            ->setHelp('Pourcentage de l’attaque de base : 200 = x2.');
        yield IntegerField::new('botUltimateChancePercent', 'Chance que le bot utilise son ultime (%)');
        yield IntegerField::new('botSkillChancePercent', 'Chance que le bot utilise Q si aucun ultime (%)');
        yield IntegerField::new('damageVarianceMinPercent', 'Variation minimale des dégâts (%)');
        yield IntegerField::new('damageVarianceMaxPercent', 'Variation maximale des dégâts (%)');
        yield IntegerField::new('criticalChancePercent', 'Chance de coup critique (%)');
        yield IntegerField::new('criticalDamagePercent', 'Dégâts d’un coup critique (%)')
            ->setHelp('Pourcentage des dégâts normaux : 135 = x1,35.');
        yield IntegerField::new('synergyMinChampionCount', 'Champions requis pour une synergie')
            ->setHelp('Nombre de champions de la même région.');
        yield IntegerField::new('synergyAttackBonusPercent', 'Bonus d’attaque de synergie (%)');
        yield IntegerField::new('defaultMaxMana', 'Mana max par défaut');
        yield IntegerField::new('guaranteedLastCardMinRarityOrder', 'Ordre minimal de rareté de la dernière carte')
            ->setHelp('La dernière carte du booster est tirée parmi les raretés ayant cet ordre ou plus.');
    }
}
