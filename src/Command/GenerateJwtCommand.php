<?php

namespace App\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(name: 'app:generate-jwt', description: 'Génère un token JWT pour un utilisateur existant')]
class GenerateJwtCommand extends \Symfony\Component\Console\Command\Command
{
    public function __construct(
        private EntityManagerInterface $em,
        private JWTTokenManagerInterface $jwtManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument(name: 'email', mode: InputArgument::REQUIRED, description: 'Email de l\'utilisateur');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle(input: $input, output: $output);
        $email = $input->getArgument(name: 'email');

        $user = $this->em->getRepository(User::class)->findOneBy(criteria: ['email' => $email]);

        if (!$user) {
            $io->error("Aucun utilisateur trouvé avec l’email : $email");

            return self::FAILURE;
        }

        $token = $this->jwtManager->create(user: $user);

        $io->success("Token JWT généré pour $email :\n$token");

        return self::SUCCESS;
    }
}
