<?php

namespace App\Controller\Admin;

use App\Entity\Rarity;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\NumberField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class RarityCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Rarity::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('nom', 'Nom');
        yield IntegerField::new('ordre', 'Ordre de rareté');
        yield NumberField::new('tauxDrop', 'Poids de tirage')
            ->setHelp('Les poids sont normalisés entre les raretés disponibles.');
        yield IntegerField::new('disenchantValue', 'Valeur de recyclage (pièces)')
            ->setHelp('Pièces créditées au joueur pour chaque exemplaire en double recyclé.');
        yield TextField::new('couleurHex', 'Couleur (hexadécimale)');
    }
}
