<?php

declare(strict_types=1);

namespace OpenColibri\Starter\Plugins\Installer;

use OpenColibri\Starter\Core\App;
use OpenColibri\Starter\Core\PhpFile;
use OpenColibri\Starter\Core\Util\Composer;
use OpenColibri\Starter\Core\Util\Database;
use OpenColibri\Starter\Core\Util\Docker;
use OpenColibri\Starter\Core\Util\Entity;
use OpenColibri\Starter\Core\Util\Symfony;
use OpenColibri\Starter\Plugins\PluginRemoval;
use OpenColibri\Starter\Plugins\PluginResourceCopier;

use function Castor\io;

final readonly class PickupPointInstaller implements GroupedPluginInstallerInterface, LicensedPluginInstallerInterface
{
    public const string PACKAGE = 'setono/sylius-pickup-point-plugin';

    /** The 2.x versions support Sylius 2, and only have alpha releases so far. */
    public const string CONSTRAINT = '^2.0@alpha';

    public const string BUNDLE = 'Setono\\SyliusPickupPointPlugin\\SetonoSyliusPickupPointPlugin';

    public const string LABEL = 'Pickup Point';

    /**
     * The entities the plugin needs, by the Sylius model they extend: the pickup point chosen for a shipment, the
     * provider of the shipping method that offers pickup points.
     *
     * @var array<string, array{interface: string, trait: string}>
     */
    public const array ENTITIES = [
        'Sylius\\Component\\Core\\Model\\Shipment' => [
            'interface' => 'Setono\\SyliusPickupPointPlugin\\Model\\ShipmentInterface',
            'trait' => 'Setono\\SyliusPickupPointPlugin\\Model\\PickupPointAwareTrait',
        ],
        'Sylius\\Component\\Core\\Model\\ShippingMethod' => [
            'interface' => 'Setono\\SyliusPickupPointPlugin\\Model\\ShippingMethodInterface',
            'trait' => 'Setono\\SyliusPickupPointPlugin\\Model\\PickupPointProviderAwareTrait',
        ],
    ];

    public function name(): string
    {
        return 'pickup_point';
    }

    public function description(): string
    {
        return 'Pickup point chosen at checkout, for the shipping methods of a carrier, by Setono';
    }

    public function package(): string
    {
        return self::PACKAGE;
    }

    public function license(): string
    {
        return 'MIT';
    }

    public function group(): string
    {
        return self::SHIPPING;
    }

    public function __invoke(App $app): void
    {
        io()->title('Adding Pickup Point plugin');

        // The mapped schema before the plugin, to generate the migration of the columns it adds.
        $schema = Database::mappedSchema($app);

        Composer::allowContribRecipes($app);
        // The plugin has no recipe, and its mapping needs the entities below: clear the cache once they are there.
        Docker::run($app, \sprintf('composer require %s --no-scripts', escapeshellarg(self::PACKAGE . ':' . self::CONSTRAINT)));
        Symfony::addBundle($app, self::BUNDLE);

        // Its shop route (the pickup points of the cart) and the Faker provider of the dev environment.
        PluginResourceCopier::copy($app, 'pickup_point');

        foreach (self::ENTITIES as $model => ['interface' => $interface, 'trait' => $trait]) {
            (new PhpFile($app->directory() . '/' . Entity::extending($app, $model)))
                ->addInterface($interface)
                ->addTrait($trait)
                ->save()
            ;
        }

        Symfony::cacheClear($app);
        // The script and styles of the pickup point chooser of the shipping step.
        Docker::run($app, 'bin/console assets:install public');
        // The plugin ships no migration: generate the one of its columns, once the others are run.
        Database::migrate($app);
        Database::generatePluginMigration($app, PluginRemoval::addDescription(self::LABEL), $schema);
        Database::migrate($app);
    }
}
