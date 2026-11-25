<?php

namespace App\Controller\Admin;

use App\Entity\Card;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class CardCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Card::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('nom', 'Champion');
        yield TextField::new('titre', 'Titre');
        yield AssociationField::new('region', 'Région');
        yield AssociationField::new('rarity', 'Rareté');
        yield IntegerField::new('attaque', 'ATK');
        yield IntegerField::new('pv', 'PV');
        yield IntegerField::new('mana', 'Mana max');
        yield TextField::new('manaResource', 'Ressource Riot');
        yield TextField::new('basicSkillName', 'Compétence Q');
        yield IntegerField::new('basicSkillCost', 'Coût Q');
        yield TextareaField::new('basicSkillDescription', 'Description Q')->hideOnIndex();
        yield TextField::new('ultimateName', 'Ultime R');
        yield IntegerField::new('ultimateCost', 'Coût R');
        yield TextareaField::new('ultimateDescription', 'Description R')->hideOnIndex();
        yield TextField::new('image', 'URL Image')->hideOnIndex();
        yield TextareaField::new('description')->hideOnIndex();
    }
}