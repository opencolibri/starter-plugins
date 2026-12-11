<?php

declare(strict_types=1);

namespace OpenColibri\Starter\Plugins\Remover;

use OpenColibri\Starter\Core\App;
use OpenColibri\Starter\Core\Component\RemoverInterface;
use OpenColibri\Starter\Core\PhpFile;
use OpenColibri\Starter\Core\Util\Assets;
use OpenColibri\Starter\Core\Util\Composer;
use OpenColibri\Starter\Core\Util\Docker;
use OpenColibri\Starter\Core\Util\Entity;
use OpenColibri\Starter\Core\Util\Javascript;
use OpenColibri\Starter\Core\Util\Symfony;
use OpenColibri\Starter\Plugins\Installer\AdyenInstaller;
use OpenColibri\Starter\Plugins\PluginRemoval;

use function Castor\fs;
use function Castor\io;

final readonly class AdyenRemover implements RemoverInterface
{
    public function name(): string
    {
        return 'adyen';
    }

    public function description(): string
    {
        return 'Adyen payment gateway (cards, Apple Pay, Google Pay...), by Sylius';
    }

    public function __invoke(App $app): void
    {
        io()->title('Removing Adyen plugin');

        Composer::allowContribRecipes($app);
        // Rolls back a plugin that never left this application, or prepares the migration dropping its tables.
        $removal = PluginRemoval::start($app, 'Adyen', 'sylius/adyen-plugin', 'Sylius\AdyenPlugin\Migrations');

        (new PhpFile($app->directory() . '/' . Entity::extending($app, AdyenInstaller::PRODUCT_VARIANT)))
            ->removeTrait(AdyenInstaller::TRAIT)
            ->removeInterface(AdyenInstaller::INTERFACE)
            ->save()
        ;

        // Sylius-Standard 2.3+ imports the plugin assets in its entrypoints (the contrib recipe, by a relative path),
        // which Encore would no longer find.
        Javascript::removeVendorImports($app, 'sylius/adyen-plugin');

        foreach (['shop', 'admin'] as $section) {
            $entrypoint = \sprintf('assets/%s/entrypoint.js', $section);

            if (is_file($app->directory() . '/' . $entrypoint)) {
                Javascript::removeImport($app, $entrypoint, \sprintf('../../vendor/sylius/adyen-plugin/assets/%s/entrypoint', $section));
            }
        }

        // The Refund plugin it requires stays: the application requires it too, remove it with sylius:remove refund.
        Docker::run($app, 'composer remove sylius/adyen-plugin --no-scripts');

        // The asset build below installs the node modules again. Not "yarn remove": it needs a lockfile, which an
        // application whose assets were never installed lacks.
        self::removeAdyenWeb($app);

        Symfony::cacheClear($app);
        Docker::run($app, 'bin/console assets:install public');
        Assets::build($app);
        $removal->finish($app);
    }

    /**
     * Removes the Adyen Web drop-in its Flex recipe adds to package.json, keeping the indentation of the file.
     */
    private static function removeAdyenWeb(App $app): void
    {
        $packageJson = $app->directory() . '/package.json';

        if (!is_file($packageJson)) {
            return;
        }

        $content = fs()->readFile($packageJson);
        $package = json_decode($content, true);

        if (!\is_array($package)) {
            return;
        }

        $removed = false;

        foreach (['dependencies', 'devDependencies'] as $section) {
            if (\is_array($package[$section] ?? null) && \array_key_exists(AdyenInstaller::ADYEN_WEB, $package[$section])) {
                unset($package[$section][AdyenInstaller::ADYEN_WEB]);
                $removed = true;
            }
        }

        if (!$removed) {
            return;
        }

        $json = json_encode($package, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
        $indent = preg_match('/^( +)"/m', $content, $match) ? $match[1] : '    ';
        $json = (string) preg_replace_callback('/^(?: {4})+/m', static fn(array $spaces): string => str_repeat($indent, (int) (\strlen($spaces[0]) / 4)), $json);

        fs()->dumpFile($packageJson, $json . "\n");
    }
}
