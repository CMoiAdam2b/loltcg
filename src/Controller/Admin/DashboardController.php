<?php

namespace App\Controller\Admin;

use App\Repository\BoosterRepository;
use App\Repository\BotDeckRepository;
use App\Repository\CardRepository;
use App\Repository\UserRepository;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
#[IsGranted('ROLE_ADMIN')]
class DashboardController extends AbstractDashboardController
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly BoosterRepository $boosterRepository,
        private readonly BotDeckRepository $botDeckRepository,
        private readonly CardRepository $cardRepository,
    ) {}

    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig', [
            'onlineUsers' => $this->userRepository->findOnlineUsers(),
            'onlineUserCount' => $this->userRepository->countOnlineUsers(),
            'totalUsers' => $this->userRepository->count([]),
            'totalBoosters' => $this->boosterRepository->count([]),
            'totalBotDecks' => $this->botDeckRepository->count([]),
            'totalCards' => $this->cardRepository->count([]),
        ]);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Runeterra TCG — Admin');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Tableau de bord', 'fa fa-home');

        yield MenuItem::section('Joueurs');
        yield MenuItem::linkTo(UserCrudController::class, 'Utilisateurs', 'fa fa-users');
        yield MenuItem::linkTo(DeckCrudController::class, 'Decks des joueurs', 'fa fa-layer-group');

        yield MenuItem::section('Contenu du jeu');
        yield MenuItem::linkTo(BoosterCrudController::class, 'Boosters à ouvrir', 'fa fa-box-open');
        yield MenuItem::linkTo(PotionCrudController::class, 'Potions', 'fa fa-flask');
        yield MenuItem::linkTo(BotDeckCrudController::class, 'Decks à combattre (IA)', 'fa fa-khanda');
        yield MenuItem::linkTo(CardCrudController::class, 'Cartes (Champions)', 'fa fa-id-card');
        yield MenuItem::linkTo(RegionCrudController::class, 'Régions', 'fa fa-map');
        yield MenuItem::linkTo(RarityCrudController::class, 'Raretés', 'fa fa-gem');
        yield MenuItem::linkTo(GameSettingsCrudController::class, 'Équilibrage du jeu', 'fa fa-sliders');

        yield MenuItem::section('Mode Histoire');
        yield MenuItem::linkTo(StoryActCrudController::class, 'Actes', 'fa fa-book');
        yield MenuItem::linkTo(StoryStageCrudController::class, 'Étapes', 'fa fa-flag');

        yield MenuItem::section('Navigation');
        yield MenuItem::linkToRoute('Retour au site', 'fa fa-arrow-left', 'app_home');
    }
}
