<?php

namespace App\Controller;

use App\Entity\User;
use App\Service\InsufficientPiecesException;
use App\Service\PotionShopService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class ShopController extends AbstractController
{
    #[Route('/shop', name: 'app_shop', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('shop/index.html.twig', [
            'potionCost' => PotionShopService::POTION_COST,
        ]);
    }

    #[Route('/shop/potion/{type}/buy', name: 'app_potion_buy', methods: ['POST'])]
    public function buy(string $type, Request $request, PotionShopService $potionShopService): Response
    {
        if (!$this->isCsrfTokenValid('buy_potion_' . $type, $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_shop');
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        try {
            $potionShopService->purchase($user, $type);
        } catch (InsufficientPiecesException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('app_shop');
        } catch (\InvalidArgumentException $exception) {
            throw $this->createNotFoundException($exception->getMessage(), $exception);
        }

        $this->addFlash('success', 'Potion achetée.');

        return $this->redirectToRoute('app_shop');
    }
}
