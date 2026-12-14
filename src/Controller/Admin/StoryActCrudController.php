<?php

namespace App\Controller\Admin;

use App\Entity\StoryAct;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

final class StoryActCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return StoryAct::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Acte')
            ->setEntityLabelInPlural('Actes du Mode Histoire')
            ->setDefaultSort(['ordre' => 'ASC']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield IntegerField::new('numero', 'Numéro d’acte');
        yield TextField::new('titre', 'Titre');
        yield TextField::new('eraLabel', 'Période chronologique');
        yield TextareaField::new('description', 'Description')->hideOnIndex();
        yield IntegerField::new('ordre', 'Ordre dans la frise')
            ->setHelp('Les actes sont enchaînés par ordre croissant : la 1re étape d’un acte exige la dernière de l’acte précédent.');
        yield BooleanField::new('estActif', 'Actif')
            ->setHelp('Un acte inactif est retiré de la chaîne de progression.');
    }
}
