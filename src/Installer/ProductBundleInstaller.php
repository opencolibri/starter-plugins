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
use OpenColibri\Starter\Plugins\PluginRemoval;

use function Castor\io;

final readonly class ProductBundleInstaller implements GroupedPluginInstallerInterface, LicensedPluginInstallerInterface
{
    public function name(): string
    {
        return 'product_bundle';
    }

    public function description(): string
    {
        return 'Product bundle for Sylius, by Sylius';
    }

    public function package(): string
    {
        return 'sylius/product-bundle-plugin';
    }

    public function license(): string
    {
        return 'MIT';
    }

    public function group(): string
    {
        return self::CATALOG;
    }

    public function __invoke(App $app): void
    {
        io()->title('Adding Product Bundle plugin');

        // The mapped schema before the plugin, to generate the migration of its tables if its own are not run.
        $schema = Database::mappedSchema($app);

        Composer::allowContribRecipes($app);
        Docker::run($app, 'composer require sylius/product-bundle-plugin');

        (new PhpFile($app->directory() . '/' . Entity::extending($app, 'Sylius\\Component\\Core\\Model\\OrderItem')))
            ->addInterface(\Sylius\ProductBundlePlugin\Entity\OrderItemInterface::class) // @phpstan-ignore class.notFound
            ->addTrait(\Sylius\ProductBundlePlugin\Entity\ProductBundleOrderItemsAwareTrait::class) // @phpstan-ignore class.notFound
            ->addConstructor(<<<'PHP'

                    public function __construct()
                    {
                        parent::__construct();

                        $this->initializeProductBundleOrderItems();
                    }

                PHP)
            ->save()
        ;

        (new PhpFile($app->directory() . '/' . Entity::extending($app, 'Sylius\\Component\\Core\\Model\\Product')))
            ->addInterface(\Sylius\ProductBundlePlugin\Entity\ProductInterface::class) // @phpstan-ignore class.notFound
            ->addTrait(\Sylius\ProductBundlePlugin\Entity\ProductBundlesAwareTrait::class) // @phpstan-ignore class.notFound
            ->save()
        ;

        Docker::run($app, 'yarn install');
        Assets::build($app);
        Symfony::cacheClear($app);

        // The plugin migrations are run with the others, unless the application does not let Sylius plugins prepend
        // theirs (sylius_core.prepend_doctrine_migrations: false): then generate the migration of the tables still
        // missing.
        Database::migrate($app);
        Database::generatePluginMigration($app, PluginRemoval::addDescription('Product Bundle'), $schema);
        Database::migrate($app);
    }
}
