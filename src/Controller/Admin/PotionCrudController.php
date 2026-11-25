<?php

namespace App\Controller\Admin;

use App\Entity\Potion;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

final class PotionCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Potion::class;
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('name', 'Nom');
        yield TextareaField::new('description', 'Description');
        yield IntegerField::new('price', 'Prix en pièces');
        yield ChoiceField::new('effectType', 'Effet')->setChoices([
            'Restauration de PV' => Potion::EFFECT_HEALTH,
            'Restauration de mana' => Potion::EFFECT_MANA,
            'Bouclier' => Potion::EFFECT_SHIELD,
            'Dégâts à l’adversaire' => Potion::EFFECT_DAMAGE,
        ]);
        yield IntegerField::new('effectPercent', 'Pourcentage de l’effet')
            ->setHelp('PV/mana/bouclier : pourcentage du maximum du champion. Dégâts : pourcentage des PV max adverses.');
        yield BooleanField::new('active', 'Disponible en boutique');
    }
}
