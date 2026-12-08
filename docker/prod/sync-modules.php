<?php

/*
 * Recopie les modules livrés avec l'image dans le dossier des modules
 * (volume persistant) : un module absent est ajouté, un module plus ancien
 * que celui de l'image est remplacé, un module téléchargé depuis le
 * Marketplace ou plus récent que celui de l'image n'est jamais touché.
 *
 * Usage : php sync-modules.php <modules de l'image> <dossier des modules>
 */

declare(strict_types=1);

[$self, $source, $target] = $argv + [null, null, null];
if (!is_dir((string) $source) || null === $target) {
    fwrite(STDERR, "usage: sync-modules.php <source> <target>\n");
    exit(1);
}
@mkdir($target, 0775, true);

$version = static function (string $dir): ?string {
    $file = $dir.'/module.php';
    if (!is_file($file)) {
        return null;
    }
    // Lecture du manifeste sans l'exécuter.
    return preg_match("/'version'\\s*=>\\s*'([^']+)'/", (string) file_get_contents($file), $m) ? $m[1] : null;
};
$copy = static function (string $from, string $to) use (&$copy): void {
    @mkdir($to, 0775, true);
    foreach (scandir($from) ?: [] as $name) {
        if ('.' === $name || '..' === $name) {
            continue;
        }
        is_dir("$from/$name") ? $copy("$from/$name", "$to/$name") : copy("$from/$name", "$to/$name");
    }
};
$remove = static function (string $path) use (&$remove): void {
    if (is_dir($path) && !is_link($path)) {
        foreach (scandir($path) ?: [] as $name) {
            if ('.' !== $name && '..' !== $name) {
                $remove("$path/$name");
            }
        }
        rmdir($path);
    } elseif (file_exists($path) || is_link($path)) {
        unlink($path);
    }
};

foreach (scandir($source) ?: [] as $name) {
    if ('.' === $name || '..' === $name || !is_dir("$source/$name")) {
        continue;
    }
    $bundled = $version("$source/$name");
    $present = is_dir("$target/$name") ? $version("$target/$name") : null;
    if (null === $bundled) {
        continue;
    }
    if (null === $present || version_compare($bundled, $present, '>')) {
        // Remplacement d'un seul coup : copie à côté, puis renommage.
        $staging = "$target/.$name.new";
        $remove($staging);
        $copy("$source/$name", $staging);
        if (is_dir("$target/$name")) {
            $remove("$target/$name");
        }
        rename($staging, "$target/$name");
        echo sprintf("[modules] %s %s\n", $name, null === $present ? "ajouté ($bundled)" : "$present → $bundled");
    }
}
