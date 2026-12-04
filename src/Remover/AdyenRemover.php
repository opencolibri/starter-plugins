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

        // The Refund plugin it requires stays: the application requires it too.
        Docker::run($app, 'composer remove sylius/adyen-plugin --no-scripts');

        if (self::requiresAdyenWeb($app)) {
            Docker::run($app, 'yarn remove ' . AdyenInstaller::ADYEN_WEB);
        }

        Symfony::cacheClear($app);
        Docker::run($app, 'bin/console assets:install public');
        Assets::build($app);
        $removal->finish($app);
    }

    private static function requiresAdyenWeb(App $app): bool
    {
        $packageJson = $app->directory() . '/package.json';

        if (!is_file($packageJson)) {
            return false;
        }

        $package = json_decode((string) file_get_contents($packageJson), true);

        return \is_array($package)
            && (isset($package['dependencies'][AdyenInstaller::ADYEN_WEB]) || isset($package['devDependencies'][AdyenInstaller::ADYEN_WEB]));
    }
}
