<?php

declare(strict_types=1);

namespace OpenColibri\Starter\Plugins\Installer;

use OpenColibri\Starter\Core\App;
use OpenColibri\Starter\Core\PhpFile;
use OpenColibri\Starter\Core\Util\Assets;
use OpenColibri\Starter\Core\Util\Composer;
use OpenColibri\Starter\Core\Util\Database;
use OpenColibri\Starter\Core\Util\Docker;
use OpenColibri\Starter\Core\Util\Entity;
use OpenColibri\Starter\Core\Util\Symfony;

use function Castor\io;

/**
 * The checkout of Sylius on a single page, updated live, by Sylius. Its license (BUSL-1.1) allows production use only
 * with the Sylius telemetry enabled.
 */
final readonly class LiveOnePageCheckoutInstaller implements GroupedPluginInstallerInterface, LicensedPluginInstallerInterface
{
    public const string PACKAGE = 'sylius/live-one-page-checkout-plugin';

    public const string MIGRATIONS = 'Sylius\\LiveOnePageCheckoutPlugin\\Migrations';

    /**
     * The interfaces and traits the plugin needs on the entities of the application, by the Sylius model they extend
     * (the set of the plugin in sylius/sylius-rector, which only applies to its 0.1 versions).
     *
     * @var array<string, array{interface: string, traits: list<string>}>
     */
    public const array ENTITIES = [
        'Sylius\\Component\\Core\\Model\\Channel' => [
            'interface' => 'Sylius\\LiveOnePageCheckoutPlugin\\Entity\\ChannelOnePageCheckoutAwareInterface',
            'traits' => ['Sylius\\LiveOnePageCheckoutPlugin\\Entity\\ChannelOnePageCheckoutAwareTrait'],
        ],
        'Sylius\\Component\\Core\\Model\\Order' => [
            'interface' => 'Sylius\\LiveOnePageCheckoutPlugin\\Entity\\OrderAndItemPromotionTotalAwareInterface',
            'traits' => [
                'Sylius\\LiveOnePageCheckoutPlugin\\Entity\\OrderAndItemPromotionTotalAwareTrait',
                // Overrides getShippingTaxTotal(), which sums the shipping charge in Sylius core.
                'Sylius\\LiveOnePageCheckoutPlugin\\Entity\\OrderShippingTaxTotalTrait',
            ],
        ],
    ];

    public function name(): string
    {
        return 'live_one_page_checkout';
    }

    public function description(): string
    {
        return 'Checkout on a single page, updated live, enabled per channel, by Sylius';
    }

    public function package(): string
    {
        return self::PACKAGE;
    }

    public function license(): string
    {
        return 'BUSL-1.1';
    }

    public function group(): string
    {
        return self::ORDERS;
    }

    public function __invoke(App $app): void
    {
        io()->title('Adding Live One Page Checkout plugin');

        // Its contrib recipe registers the bundle, copies its config and routes, and imports its shop assets. The
        // mapping of the plugin needs the entities below: clear the cache once they are there.
        Composer::allowContribRecipes($app);
        Docker::run($app, 'composer require ' . self::PACKAGE . ' --no-scripts');

        foreach (self::ENTITIES as $model => ['interface' => $interface, 'traits' => $traits]) {
            $file = (new PhpFile($app->directory() . '/' . Entity::extending($app, $model)))->addInterface($interface);

            foreach ($traits as $trait) {
                $file->addTrait($trait);
            }

            $file->save();
        }

        Symfony::cacheClear($app);
        // The plugin ships its migration: the one_page_checkout_enabled column of the channels.
        Database::migrate($app);
        Docker::run($app, 'bin/console assets:install public');
        Docker::run($app, 'yarn install');
        Assets::build($app);
    }
}
