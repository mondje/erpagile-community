# Contribuer à ERP Agile

Merci de votre intérêt. Les contributions sont les bienvenues : corrections, traductions, nouveaux packs pays, améliorations du socle et des modules gratuits.

## Avant de commencer

- Ouvrez d'abord un sujet (issue) ou une discussion sur le forum pour toute évolution importante.
- Une contribution vise le socle ou un module sous LGPL. Les modules sous Licence Freemium ou commerciale (voir `NOTICE`) n'acceptent que des corrections.
- Votre propre module n'a pas besoin d'entrer dans ce dépôt : publiez-le sur le Marketplace ERP Agile (espace éditeur).

## Règles de code

- PHP 8.2+, Symfony 7, `declare(strict_types=1)`.
- Commentaires du code **en anglais**. Les textes affichés passent par les fichiers de traduction (français et anglais).
- Style : `vendor/bin/php-cs-fixer fix` avant chaque commit (la CI le vérifie).
- Tests : `bin/prepare-test-db` puis `php vendor/bin/phpunit`. Toute évolution vient avec ses tests.
- Aucun numéro de compte, taux, impôt ou organisme d'un pays dans le code : ils vivent dans `localization/{pays}/`.
- Ne retirez jamais la mention « Propulsé par ERP Agile » ni les mentions de copyright (`NOTICE`).

## Accord de contribution (CLA)

En proposant une contribution (pull request, correctif, traduction), vous déclarez et acceptez que :

1. vous en êtes l'auteur, ou vous avez le droit de la proposer ;
2. vous concédez à l'éditeur d'ERP Agile (N'guessan N'cho N'tamon Stéphane, Mondje) une licence mondiale, perpétuelle, gratuite, non exclusive et irrévocable de reproduire, modifier, distribuer et concéder en sous-licence votre contribution, **sous toute licence**, y compris dans les éditions commerciales d'ERP Agile ;
3. vous gardez vos droits d'auteur sur votre contribution et pouvez l'utiliser librement par ailleurs ;
4. votre contribution est fournie « en l'état », sans garantie.

Cet accord permet à l'éditeur de garder une seule base de code pour l'édition Communauté et l'édition officielle. Votre nom figure dans l'historique du dépôt.

---

**English summary:** by submitting a contribution you confirm you may do so and you grant the ERP Agile publisher a worldwide, perpetual, royalty-free, non-exclusive, irrevocable licence to use, modify, distribute and sublicense it under any licence, including in commercial editions. You keep your copyright. Code comments in English, PHP CS Fixer, tests required, never remove the "Powered by ERP Agile" notice.
