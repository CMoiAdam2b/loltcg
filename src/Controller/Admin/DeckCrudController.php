<?php

namespace App\Controller\Admin;

use App\Entity\Deck;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class DeckCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Deck::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('nom', 'Nom du deck');
        yield AssociationField::new('user', 'Joueur');
        yield AssociationField::new('cards', 'Champions')
            ->setFormTypeOptions([
                'by_reference' => false,
            ]);
        yield DateTimeField::new('createdAt', 'Créé le')->hideOnForm();
    }
}