<?php

declare(strict_types=1);

namespace OpenColibri\Starter\Plugins\Remover;

use OpenColibri\Starter\Core\App;
use OpenColibri\Starter\Core\Component\RemoverInterface;
use OpenColibri\Starter\Core\Util\Docker;
use OpenColibri\Starter\Core\Util\Symfony;
use OpenColibri\Starter\Plugins\Installer\ChronopostInstaller;

use function Castor\fs;
use function Castor\io;

/**
 * The plugin adds no table or column: the shipping methods that used it lose their pickup point provider, the
 * Chronopost shipping gateways and their exports go, the pickup points already chosen stay on the shipments, and the
 * labels already saved stay in shipping_labels/.
 */
final readonly class ChronopostRemover implements RemoverInterface
{
    /** The Chronopost data the Setono and BitBag plugins would no longer handle, the exports before their gateways. */
    private const array SQL = [
        "UPDATE sylius_shipping_method SET pickup_point_provider = NULL WHERE pickup_point_provider = 'chronopost'",
        "DELETE FROM bitbag_shipping_export WHERE shipping_gateway_id IN (SELECT id FROM bitbag_shipping_gateway WHERE code = 'chronopost')",
        "DELETE FROM bitbag_shipping_gateway_method WHERE shipping_gateway_id IN (SELECT id FROM bitbag_shipping_gateway WHERE code = 'chronopost')",
        "DELETE FROM bitbag_shipping_gateway WHERE code = 'chronopost'",
    ];

    public function name(): string
    {
        return 'chronopost';
    }

    public function description(): string
    {
        return 'Remove the Chronopost relay points and shipping gateways, by Studio Waaz';
    }

    public function __invoke(App $app): void
    {
        io()->title('Removing Chronopost plugin');

        foreach (self::SQL as $sql) {
            Docker::run($app, 'bin/console dbal:run-sql ' . escapeshellarg($sql));
        }

        // The bundle first: "composer remove" clears the cache once the package is gone.
        $bundles = $app->directory() . '/config/bundles.php';
        $content = fs()->readFile($bundles);
        $replaced = preg_replace(\sprintf('/^\s*%s::class\s*=>.*\R/m', preg_quote(ChronopostInstaller::BUNDLE, '/')), '', $content);

        if (null !== $replaced && $replaced !== $content) {
            fs()->dumpFile($bundles, $replaced);
        }

        // The SOAP client the installer required, aliased, next to the plugin.
        Docker::run($app, \sprintf('composer remove %s %s', ChronopostInstaller::PACKAGE, ChronopostInstaller::SOAP_CLIENT));

        Symfony::cacheClear($app);
    }
}
