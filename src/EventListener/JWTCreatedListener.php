<?php

namespace App\EventListener;

use App\Entity\User;
use App\Entity\UserModuleAccess;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTCreatedEvent;
use Psr\Log\LoggerInterface;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class JWTCreatedListener
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function onJWTCreated(JWTCreatedEvent $event): void
    {
        /** @var User $user */
        $user = $event->getUser();
        $this->logger->info('[JWT] Création du token pour : '.$user->getEmail());

        /** @var UserModuleAccess $userModuleAccess */
        $userModuleAccess = $event->getUser();

        $payload = $event->getData();

        $payload['id'] = $user->getId();
        $payload['email'] = $user->getEmail();
        $payload['username'] = $user->getEmail();
        $payload['user_name'] = $user->getUsername();
        $payload['firstName'] = $user->getFirstName();
        $payload['lastName'] = $user->getLastName();
        $payload['roles'] = $user->getRoles();
        $payload['companyId'] = $user->getDefaultCompany()->getId();
        // $payload['userRole'] = $userModuleAccess->getRole();
        // $payload['modulePermissions'] = $userModuleAccess->getPermissions();

        if ($user->getUserType()) {
            $payload['userType'] = $user->getUserType()->value;
        }

        $event->setData($payload);
    }
}
