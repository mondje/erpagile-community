<?php

namespace App\Controller;

use Symfony\Component\Routing\Annotation\Route;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class SecurityController
{
    #[Route('/api/login', name: 'api_login', methods: ['POST'])]
    public function login(): never
    {
        throw new \LogicException('This method can be blank - it is intercepted by the firewall.');
    }
}
