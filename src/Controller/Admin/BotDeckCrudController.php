<?php

namespace App\Controller\Admin;

use App\Entity\BotDeck;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

final class BotDeckCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return BotDeck::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('nom', 'Nom du deck IA');
        yield ChoiceField::new('difficulte', 'Difficulté')->setChoices([
            'Facile' => 'Facile',
            'Normal' => 'Normal',
            'Boss' => 'Boss',
        ]);
        yield TextareaField::new('description', 'Description')->hideOnIndex();
        yield AssociationField::new('cards', 'Champions (choisir exactement 4)')
            ->setFormTypeOptions([
                'by_reference' => false,
            ]);
        yield BooleanField::new('estActif', 'Actif dans l\'arène');
    }
}
