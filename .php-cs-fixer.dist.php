<?php

// Coding standard of the project, checked by the CI (vendor/bin/php-cs-fixer fix --dry-run).
$finder = (new PhpCsFixer\Finder())
    ->in(__DIR__)
    ->exclude(['docker', 'phpstan', 'var', 'node_modules', 'public']);

return (new PhpCsFixer\Config())
    ->setRules([
        '@Symfony' => true,
    ])
    ->setFinder($finder)
;
