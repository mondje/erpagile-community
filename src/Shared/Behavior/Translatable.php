<?php

namespace App\Shared\Behavior;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
trait Translatable
{
    private ?TranslatorInterface $translator = null;

    /**
     * Définit le service de traduction.
     * Cette méthode doit être appelée après l'instanciation de la classe utilisatrice,
     * idéalement via un constructeur ou un setter avec injection de dépendances.
     */
    public function setTranslator(TranslatorInterface $translator): void
    {
        $this->translator = $translator;
    }

    /**
     * Génère et lance une InvalidArgumentException avec un message traduit.
     */
    protected function throwTranslatableException(string $translationKey, array $parameters = [], string $domain = 'errors'): void
    {
        if (null === $this->translator) {
            // Optionnel: Gérer le cas où le traducteur n'est pas configuré (par ex. pour les tests unitaires sans conteneur Symfony)
            throw new \LogicException($this->getTranslator()->trans('department.company.missing', [], 'errors'));
        }

        $message = $this->translator->trans($translationKey, $parameters, $domain);

        throw new \InvalidArgumentException($message);
    }
}
