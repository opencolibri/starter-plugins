<?php

declare(strict_types=1);

namespace OpenColibri\Starter\Plugins\Remover;

use OpenColibri\Starter\Core\App;
use OpenColibri\Starter\Core\Component\RemoverInterface;
use OpenColibri\Starter\Core\Util\Composer;
use OpenColibri\Starter\Core\Util\Docker;
use OpenColibri\Starter\Core\Util\Symfony;
use OpenColibri\Starter\Plugins\Installer\ShippingExportInstaller;
use OpenColibri\Starter\Plugins\PluginRemoval;

use function Castor\fs;
use function Castor\io;

/**
 * Drops the shipping gateways and the shipment exports. The shipping labels already saved stay in shipping_labels/.
 * sylius:plugin:remove refuses to remove it while a carrier plugin that requires it stays (Chronopost...).
 */
final readonly class ShippingExportRemover implements RemoverInterface
{
    public function name(): string
    {
        return 'shipping_export';
    }

    public function description(): string
    {
        return 'Remove the shipping gateways and the shipment exports, by BitBag';
    }

    public function __invoke(App $app): void
    {
        io()->title('Removing Shipping Export plugin');

        // Rolls back a plugin that never left this application, or prepares the migration dropping its tables.
        $removal = PluginRemoval::start($app, ShippingExportInstaller::LABEL, ShippingExportInstaller::PACKAGE);

        // The configuration and the bundle first: "composer remove" clears the cache once the package is gone.
        fs()->remove([
            $app->directory() . '/' . ShippingExportInstaller::CONFIG,
            $app->directory() . '/' . ShippingExportInstaller::ROUTES,
        ]);

        $bundles = $app->directory() . '/config/bundles.php';
        $content = fs()->readFile($bundles);
        $replaced = preg_replace(\sprintf('/^\s*%s::class\s*=>.*\R/m', preg_quote(ShippingExportInstaller::BUNDLE, '/')), '', $content);

        if (null !== $replaced && $replaced !== $content) {
            fs()->dumpFile($bundles, $replaced);
        }

        $gitignore = $app->directory() . '/.gitignore';

        if (file_exists($gitignore)) {
            $content = fs()->readFile($gitignore);
            $replaced = preg_replace(\sprintf(
                '/\R?###> %1$s ###.*?###< %1$s ###\R?/s',
                preg_quote(ShippingExportInstaller::PACKAGE, '/'),
            ), "\n", $content);

            if (null !== $replaced && $replaced !== $content) {
                fs()->dumpFile($gitignore, $replaced);
            }
        }

        Composer::allowContribRecipes($app);
        Docker::run($app, 'composer remove ' . ShippingExportInstaller::PACKAGE);
        // The Symfony UX packages its install took down to 2.x go back up to the versions Sylius installs.
        Docker::run($app, \sprintf('composer update %s --no-scripts', implode(' ', ShippingExportInstaller::UX_PACKAGES)));
        Symfony::cacheClear($app);
        $removal->finish($app);
    }
}
