<?php

declare(strict_types=1);

namespace App\Modules\Discuss\Installer;

use App\Core\Localization\Localization;
use App\Core\Module\ModuleInstallerInterface;
use App\Core\View\DescriptorSeeder;
use App\Entity\Company;
use App\Entity\User;
use App\Modules\Discuss\Domain\Entity\Channel;
use App\Modules\Discuss\Domain\Enum\ChannelKind;
use App\Modules\Discuss\Domain\Enum\MemberRole;
use App\Modules\Discuss\Seed\DiscussMenuSeeder;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Installation de la discussion : menu, et un canal public « Général » où
 * chaque utilisateur actif est inscrit, pour écrire dès le premier jour.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class Installer implements ModuleInstallerInterface
{
    /** Nom du canal de bienvenue, dans la langue de la première société. */
    private const GENERAL = ['fr' => 'Général', 'en' => 'General'];

    public function install(EntityManagerInterface $em): void
    {
        $this->upgrade($em, '', '');
    }

    public function uninstall(EntityManagerInterface $em): void
    {
        DescriptorSeeder::purge($em, 'discuss');
    }

    public function upgrade(EntityManagerInterface $em, string $fromVersion, string $toVersion): void
    {
        (new DiscussMenuSeeder())->run($em);

        if (null === $em->getRepository(Channel::class)->findOneBy(['kind' => ChannelKind::PUBLIC])) {
            $company = $em->getRepository(Company::class)->findOneBy([], ['createdAt' => 'ASC']);
            $language = null === $company ? 'fr' : Localization::language($company);
            $channel = (new Channel())->setName(self::GENERAL[$language] ?? self::GENERAL['en'])->setKind(ChannelKind::PUBLIC);
            $first = true;
            foreach ($em->getRepository(User::class)->findBy(['isActive' => true], ['createdAt' => 'ASC']) as $user) {
                $channel->addMember($user, $first ? MemberRole::OWNER : MemberRole::MEMBER);
                $first = false;
            }
            $em->persist($channel);
        }
        $em->flush();
    }
}
