<?php

namespace App\EventSubscriber;

use App\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Http\Event\LogoutEvent;

final readonly class UserActivitySubscriber
{
    /** Intervalle minimal entre deux écritures de la dernière activité. */
    private const UPDATE_THRESHOLD = '-1 minute';

    public function __construct(
        private readonly Security $security,
        private readonly EntityManagerInterface $entityManager,
    ) {}

    #[AsEventListener(event: KernelEvents::CONTROLLER)]
    public function onKernelController(ControllerEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return;
        }

        $now = new \DateTimeImmutable();
        $last = $user->getLastActivityAt();
        if ($last !== null && $last >= $now->modify(self::UPDATE_THRESHOLD)) {
            return;
        }

        $this->updateLastActivity($user, $now);
    }

    #[AsEventListener(event: LogoutEvent::class)]
    public function onLogout(LogoutEvent $event): void
    {
        $user = $event->getToken()?->getUser();
        if ($user instanceof User) {
            $this->updateLastActivity($user, null);
        }
    }

    /**
     * Mise à jour ciblée d'une seule colonne, sans flush global de l'unité de travail.
     */
    private function updateLastActivity(User $user, ?\DateTimeImmutable $at): void
    {
        if ($user->getId() === null) {
            return;
        }

        $this->entityManager->createQueryBuilder()
            ->update(User::class, 'u')
            ->set('u.lastActivityAt', ':at')
            ->where('u.id = :id')
            ->setParameter('at', $at, Types::DATETIME_IMMUTABLE)
            ->setParameter('id', $user->getId())
            ->getQuery()
            ->execute();

        $user->setLastActivityAt($at);
    }
}
