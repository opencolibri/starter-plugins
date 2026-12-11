<?php

declare(strict_types=1);

namespace OpenColibri\Starter\Plugins\Remover;

use OpenColibri\Starter\Core\App;
use OpenColibri\Starter\Core\Component\RemoverInterface;
use OpenColibri\Starter\Core\Util\Docker;
use OpenColibri\Starter\Core\Util\Symfony;
use OpenColibri\Starter\Plugins\Installer\MondialRelayInstaller;

use function Castor\fs;
use function Castor\io;

/**
 * The plugin adds no table or column: the shipping methods that used it lose their pickup point provider, and the
 * pickup points already chosen stay on the shipments.
 */
final readonly class MondialRelayRemover implements RemoverInterface
{
    public function name(): string
    {
        return 'mondial_relay';
    }

    public function description(): string
    {
        return 'Remove the Mondial Relay pickup points, by OpenColibri';
    }

    public function __invoke(App $app): void
    {
        io()->title('Removing Mondial Relay plugin');

        // A provider the Setono plugin would no longer find: these shipping methods stop asking for a pickup point.
        Docker::run($app, \sprintf(
            'bin/console dbal:run-sql %s',
            escapeshellarg("UPDATE sylius_shipping_method SET pickup_point_provider = NULL WHERE pickup_point_provider = 'mondial_relay'"),
        ));

        // The configuration and the bundle first: "composer remove" clears the cache once the package is gone.
        fs()->remove($app->directory() . '/' . MondialRelayInstaller::CONFIG);

        $bundles = $app->directory() . '/config/bundles.php';
        $content = fs()->readFile($bundles);
        $replaced = preg_replace(\sprintf('/^\s*%s::class\s*=>.*\R/m', preg_quote(MondialRelayInstaller::BUNDLE, '/')), '', $content);

        if (null !== $replaced && $replaced !== $content) {
            fs()->dumpFile($bundles, $replaced);
        }

        $env = $app->directory() . '/.env';

        if (file_exists($env)) {
            $content = fs()->readFile($env);
            $replaced = preg_replace(\sprintf(
                '/\R?###> %1$s ###.*?###< %1$s ###\R?/s',
                preg_quote(MondialRelayInstaller::PACKAGE, '/'),
            ), '', $content);

            if (null !== $replaced && $replaced !== $content) {
                fs()->dumpFile($env, $replaced);
            }
        }

        Docker::run($app, 'composer remove ' . MondialRelayInstaller::PACKAGE);

        Symfony::cacheClear($app);
    }
}
