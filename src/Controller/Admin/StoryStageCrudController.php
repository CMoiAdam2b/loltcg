<?php

namespace App\Controller\Admin;

use App\Entity\StoryStage;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

final class StoryStageCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return StoryStage::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Étape')
            ->setEntityLabelInPlural('Étapes du Mode Histoire')
            ->setDefaultSort(['act' => 'ASC', 'ordre' => 'ASC']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield AssociationField::new('act', 'Acte')
            ->setFormTypeOption('choice_label', 'titre');
        yield IntegerField::new('ordre', 'Ordre dans l’acte');
        yield TextField::new('titre', 'Titre');
        yield ChoiceField::new('difficulte', 'Difficulté')->setChoices([
            'Facile' => 'Facile',
            'Normal' => 'Normal',
            'Boss' => 'Boss',
        ]);
        yield IntegerField::new('firstWinReward', 'Récompense 1re victoire');
        yield IntegerField::new('replayReward', 'Récompense en rejouant');
        yield AssociationField::new('cards', 'Champions adverses (exactement 4)')
            ->setFormTypeOptions(['by_reference' => false]);
        yield TextareaField::new('loreIntro', 'Introduction narrative')->hideOnIndex();
    }
}
