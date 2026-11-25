<?php

namespace App\Controller\Admin;

use App\Entity\User;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class UserCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return User::class;
    }
    public function configureActions(Actions $actions): Actions
{
    return $actions->disable(Action::NEW);
}

    public function configureFields(string $pageName): iterable
{
    yield IdField::new('id')->hideOnForm();
    yield TextField::new('username', 'Pseudo');
    yield EmailField::new('email');
    yield IntegerField::new('pieces', 'Pièces');
    yield IntegerField::new('healthPotions', 'Potions de vie');
    yield IntegerField::new('manaPotions', 'Potions de mana');
    yield BooleanField::new('online', 'En ligne')->renderAsSwitch(false)->hideOnForm();
    yield DateTimeField::new('lastActivityAt', 'Dernière activité')->hideOnForm();
    yield ChoiceField::new('roles', 'Rôles')
        ->setChoices([
            'Joueur' => 'ROLE_USER',
            'Administrateur' => 'ROLE_ADMIN',
        ])
        ->allowMultipleChoices()
        ->renderExpanded();
}
}
