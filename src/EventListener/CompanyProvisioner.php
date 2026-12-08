<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Audit\AuditTrail;
use App\Core\Localization\Localization;
use App\Core\Module\ModuleManager;
use App\Entity\Company;
use App\Entity\Module;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;

/**
 * Donne à toute nouvelle société les données de référence des modules installés.
 *
 * Un module crée ses données de référence (types d'absence, plan comptable,
 * journaux, entrepôt…) pour chaque société présente au moment de son
 * installation. Une société créée ensuite — y compris la première, créée par
 * l'assistant d'installation après les modules — en restait dépourvue : aucun
 * congé ne pouvait être saisi faute de type d'absence.
 *
 * Chaque installeur de module peut exposer `provisionCompany(EntityManagerInterface, Company)` ;
 * il est appelé après l'écriture de la société, hors du flush qui l'a créée.
 *
 * Avant l'écriture, une société sans pays reçoit celui des sociétés déjà
 * présentes (une filiale est le plus souvent dans le pays du siège), et une
 * société sans devise celle de son pays : son pack pays est ainsi toujours
 * déterminé quand les modules la dotent.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsDoctrineListener(event: Events::prePersist)]
#[AsDoctrineListener(event: Events::postPersist)]
#[AsDoctrineListener(event: Events::postFlush)]
final class CompanyProvisioner
{
    /** @var list<Company> */
    private array $pending = [];

    private bool $running = false;

    public function __construct(private readonly ModuleManager $modules)
    {
    }

    public function prePersist(PrePersistEventArgs $args): void
    {
        $company = $args->getObject();
        if (!$company instanceof Company) {
            return;
        }

        if (null === $company->getCountryCode()) {
            $sibling = $args->getObjectManager()->getRepository(Company::class)->findOneBy([], ['createdAt' => 'ASC']);
            $company->setCountryCode(Localization::has($sibling?->getCountryCode()) ? $sibling->getCountryCode() : Localization::FALLBACK_COUNTRY);
        }

        if (!Localization::isCurrency($company->getCurrency())) {
            $company->setCurrency(Localization::currency($company->setCurrency(null)));
        }
    }

    public function postPersist(PostPersistEventArgs $args): void
    {
        if ($args->getObject() instanceof Company) {
            $this->pending[] = $args->getObject();
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if ($this->running || [] === $this->pending) {
            return;
        }

        $this->running = true;
        $companies = $this->pending;
        $this->pending = [];
        $em = $args->getObjectManager();

        try {
            // Données de référence du système (plan comptable, entrepôt…) : pas un acte à tracer.
            AuditTrail::suspend(fn () => $this->provision($em, $companies));
        } finally {
            $this->running = false;
        }
    }

    /** @param list<Company> $companies */
    private function provision(EntityManagerInterface $em, array $companies): void
    {
        foreach ($em->getRepository(Module::class)->findBy(['installed' => true]) as $module) {
            $installer = $this->modules->installerFor($module->getCode());

            if (null === $installer || !method_exists($installer, 'provisionCompany')) {
                continue;
            }

            foreach ($companies as $company) {
                $installer->provisionCompany($em, $company);
            }
        }

        $em->flush();
    }
}
