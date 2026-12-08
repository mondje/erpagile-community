<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\NotNullConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Dernier filet : une contrainte de la base refusée à l'écriture devient une
 * réponse lisible (400 ou 409, message traduit) au lieu d'une erreur 500 qui
 * affichait le SQL en développement et « erreur interne » en production.
 *
 * Les formulaires du moteur contrôlent déjà ces cas champ par champ
 * (SchemaGuard) ; ce filet couvre les écritures faites ailleurs.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class DatabaseConstraintSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Avant le rendu d'erreur de Symfony (priorité 0 et moins).
        return [KernelEvents::EXCEPTION => ['onException', 10]];
    }

    public function onException(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api/')) {
            return;
        }
        $error = $event->getThrowable();
        while (null !== $error && !$error instanceof DriverException) {
            $error = $error->getPrevious();
        }
        if (null === $error) {
            return;
        }

        [$status, $key] = match (true) {
            $error instanceof UniqueConstraintViolationException => [409, 'resource.unique'],
            $error instanceof NotNullConstraintViolationException => [400, 'resource.db.required'],
            $error instanceof ForeignKeyConstraintViolationException => [409, 'resource.db.in_use'],
            '22001' === $error->getSQLState() => [400, 'resource.db.too_long'],
            in_array($error->getSQLState(), ['22003', '22P02', '22007', '22008'], true) => [400, 'resource.db.invalid'],
            default => [null, null],
        };
        if (null === $status) {
            return;
        }

        $this->logger?->warning('Contrainte de base refusée : {message}', ['message' => $error->getMessage()]);
        $message = $this->translator->trans($key, [], 'validators');
        $event->setResponse(new JsonResponse([
            'title' => $this->translator->trans('http_error.bad_request', [], 'errors'),
            'detail' => $message,
            'status' => $status,
        ], $status));
    }
}
