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

final readonly class MinimumOrderValueInstaller implements GroupedPluginInstallerInterface, LicensedPluginInstallerInterface
{
    public const string PACKAGE = 'bitexpert/sylius-minimum-order-value';

    /** The package has no release so far: its main branch supports Sylius 2. */
    public const string CONSTRAINT = 'dev-master';

    public const string BUNDLE = 'BitExpert\\SyliusMinimumOrderValuePlugin\\BitExpertSyliusMinimumOrderValuePlugin';

    public const string LABEL = 'Minimum Order Value';

    public const string CHANNEL = 'Sylius\\Component\\Core\\Model\\Channel';

    public const string INTERFACE = 'BitExpert\\SyliusMinimumOrderValuePlugin\\Entity\\MinimumOrderValueAwareInterface';

    public const string TRAIT = 'BitExpert\\SyliusMinimumOrderValuePlugin\\Entity\\MinimumOrderValueTrait';

    public function name(): string
    {
        return 'minimum_order_value';
    }

    public function description(): string
    {
        return 'Minimum order value per channel, required to complete the checkout, by bitExpert';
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
        return self::ORDERS;
    }

    public function __invoke(App $app): void
    {
        io()->title('Adding Minimum Order Value plugin');

        // The mapped schema before the plugin, to generate the migration of the column it adds.
        $schema = Database::mappedSchema($app);

        Composer::allowContribRecipes($app);
        // The plugin has no recipe, and its channel form field needs the channel to implement its interface: clear the
        // cache once both are there.
        Docker::run($app, \sprintf('composer require %s --no-scripts', escapeshellarg(self::PACKAGE . ':' . self::CONSTRAINT)));
        Symfony::addBundle($app, self::BUNDLE);

        // Its config: the channel form field and the warnings of the cart.
        PluginResourceCopier::copy($app, 'minimum_order_value');

        (new PhpFile($app->directory() . '/' . Entity::extending($app, self::CHANNEL)))
            ->addInterface(self::INTERFACE)
            ->addTrait(self::TRAIT)
            ->save()
        ;

        Symfony::cacheClear($app);
        // The plugin ships no migration: generate the one of its column, once the others are run.
        Database::migrate($app);
        Database::generatePluginMigration($app, PluginRemoval::addDescription(self::LABEL), $schema);
        Database::migrate($app);
    }
}
