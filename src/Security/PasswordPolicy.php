<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Règle de mot de passe, appliquée au mot de passe en clair avant hachage.
 *
 * Les contraintes posées sur User::$password portaient sur l'empreinte (un
 * hachage est toujours long et « robuste ») : elles ne refusaient jamais rien.
 * Toute saisie de mot de passe — installation, création, modification,
 * réinitialisation — passe désormais par ce service.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 8;
    public const MAX_LENGTH = 100;

    public function __construct(
        private readonly ValidatorInterface $validator,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** @return list<string> messages traduits ; vide si le mot de passe est accepté */
    public function violations(?string $plain): array
    {
        if (null === $plain || '' === $plain) {
            return [$this->translator->trans('user.password.required', [], 'validators')];
        }

        $violations = $this->validator->validate($plain, [
            new Assert\Length(min: self::MIN_LENGTH, max: self::MAX_LENGTH, minMessage: 'user.password.too_short', maxMessage: 'user.password.too_long'),
            new Assert\PasswordStrength(minScore: Assert\PasswordStrength::STRENGTH_MEDIUM, message: 'user.password.weak'),
        ]);

        $messages = [];
        foreach ($violations as $violation) {
            $messages[] = (string) $violation->getMessage();
        }

        return array_values(array_unique($messages));
    }
}
