<?php

namespace App\Controller\Admin;

use App\Entity\Booster;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

final class BoosterCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Booster::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('nom', 'Nom du booster');
        yield AssociationField::new('region', 'Région');
        yield IntegerField::new('nbCartes', 'Nb de cartes');
        yield IntegerField::new('price', 'Prix en pièces');
        yield TextField::new('imagePack', 'URL image du paquet');
        yield BooleanField::new('estActif', 'Actif sur le site');
    }
}
