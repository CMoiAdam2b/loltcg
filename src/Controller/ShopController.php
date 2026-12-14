<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\PotionRepository;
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
    public function index(PotionRepository $potionRepository): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('shop/index.html.twig', [
            'potions' => $potionRepository->findActiveForSale(),
        ]);
    }

    #[Route('/shop/potion/{id<\d+>}/buy', name: 'app_potion_buy', methods: ['POST'])]
    public function buy(
        int $id,
        Request $request,
        PotionRepository $potionRepository,
        PotionShopService $potionShopService,
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $potion = $potionRepository->findOneBy(['id' => $id, 'active' => true]);
        if ($potion === null) {
            throw $this->createNotFoundException('Cette potion n’existe plus ou n’est plus disponible.');
        }

        if (!$this->isCsrfTokenValid('buy_potion_' . $id, $request->request->getString('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_shop');
        }

        try {
            $potionShopService->purchase($user, $potion);
        } catch (InsufficientPiecesException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('app_shop');
        } catch (\InvalidArgumentException $exception) {
            throw $this->createNotFoundException($exception->getMessage(), $exception);
        }

        $this->addFlash('success', sprintf('%s achetée.', $potion->getName()));

        return $this->redirectToRoute('app_shop');
    }
}
