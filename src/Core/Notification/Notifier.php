<?php

declare(strict_types=1);

namespace App\Core\Notification;

use App\Entity\Company;
use App\Entity\Notification;
use App\Entity\User;
use App\Shared\Enum\UserType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Dépose des notifications dans le centre de notifications des utilisateurs.
 *
 * Paramètres : chaînes ou nombres tels quels, ou `['key' => …, 'domain' => …]`
 * pour un libellé traduit à la lecture (nom d'une tâche, d'un statut). Jamais
 * bloquant : une notification qui échoue est journalisée, l'action continue.
 * L'auteur de l'action n'est pas averti de son propre geste.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Notifier
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly LoggerInterface $logger)
    {
    }

    /**
     * @param User|iterable<User|null> $to
     * @param array<string, mixed>     $params
     *
     * @return int notifications déposées
     */
    public function notify(User|iterable $to, string $kind, string $key, array $params = [], ?string $route = null, ?User $actor = null, ?Company $company = null): int
    {
        $seen = [];
        $count = 0;
        try {
            foreach ($to instanceof User ? [$to] : $to as $user) {
                if (!$user instanceof User || !$user->isActive() || isset($seen[(string) $user->getId()]) || ($actor && $actor->getId() === $user->getId())) {
                    continue;
                }
                $seen[(string) $user->getId()] = true;
                $this->em->persist(new Notification($user, $kind, $key, $params, $route, $actor, $company));
                ++$count;
            }
            if ($count > 0) {
                $this->em->flush();
            }
        } catch (\Throwable $e) {
            $this->logger->error('Notification non déposée', ['key' => $key, 'exception' => $e]);
        }

        return $count;
    }

    /**
     * Administrateurs actifs (de la société si elle est donnée).
     *
     * @return list<User>
     */
    public function admins(?Company $company = null): array
    {
        $users = $this->em->getRepository(User::class)->findBy(['userType' => UserType::ADMIN, 'isActive' => true]);

        return array_values(array_filter($users, static fn (User $u) => null === $company || $u->isAuthorizedForCompany($company)));
    }

    /**
     * La personne indiquée, sinon les administrateurs (pièce créée par une tâche ou un import).
     *
     * @return list<User>
     */
    public function ownerOrAdmins(?User $owner, ?Company $company = null): array
    {
        return null !== $owner && $owner->isActive() ? [$owner] : $this->admins($company);
    }
}
