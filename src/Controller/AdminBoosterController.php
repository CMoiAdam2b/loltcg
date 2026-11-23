<?php

namespace App\Controller;

use App\Entity\Booster;
use App\Form\BoosterType;
use App\Repository\BoosterRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/booster')]
final class AdminBoosterController extends AbstractController
{
    #[Route(name: 'app_admin_booster_index', methods: ['GET'])]
    public function index(BoosterRepository $boosterRepository): Response
    {
        return $this->render('admin_booster/index.html.twig', [
            'boosters' => $boosterRepository->findAll(),
        ]);
    }

    #[Route('/new', name: 'app_admin_booster_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $booster = new Booster();
        $form = $this->createForm(BoosterType::class, $booster);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($booster);
            $entityManager->flush();

            return $this->redirectToRoute('app_admin_booster_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin_booster/new.html.twig', [
            'booster' => $booster,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_admin_booster_show', methods: ['GET'])]
    public function show(Booster $booster): Response
    {
        return $this->render('admin_booster/show.html.twig', [
            'booster' => $booster,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_admin_booster_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Booster $booster, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(BoosterType::class, $booster);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_admin_booster_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin_booster/edit.html.twig', [
            'booster' => $booster,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_admin_booster_delete', methods: ['POST'])]
    public function delete(Request $request, Booster $booster, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$booster->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($booster);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_admin_booster_index', [], Response::HTTP_SEE_OTHER);
    }
}
