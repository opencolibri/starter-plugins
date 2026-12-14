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
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt;

use function Castor\io;

final readonly class ProductBundleInstaller implements GroupedPluginInstallerInterface, LicensedPluginInstallerInterface
{
    public const string LABEL = 'Product Bundle';

    public const string PACKAGE = 'sylius/product-bundle-plugin';

    /** The namespace of the migrations the plugin ships (MySQL and PostgreSQL). */
    public const string MIGRATIONS = 'Sylius\\ProductBundlePlugin\\Migrations';

    /** The statement the order item constructor runs for the plugin. */
    public const string ORDER_ITEM_INITIALIZATION = '$this->initializeProductBundleOrderItems();';

    /** @var array<string, array{interface: string, traits: list<string>}> the plugin wiring, by Sylius model */
    public const array ENTITIES = [
        'Sylius\\Component\\Core\\Model\\OrderItem' => [
            'interface' => 'Sylius\\ProductBundlePlugin\\Entity\\OrderItemInterface',
            'traits' => ['Sylius\\ProductBundlePlugin\\Entity\\ProductBundleOrderItemsAwareTrait'],
        ],
        'Sylius\\Component\\Core\\Model\\Product' => [
            'interface' => 'Sylius\\ProductBundlePlugin\\Entity\\ProductInterface',
            'traits' => ['Sylius\\ProductBundlePlugin\\Entity\\ProductBundlesAwareTrait'],
        ],
    ];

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
        return self::PACKAGE;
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
        Docker::run($app, 'composer require ' . self::PACKAGE);

        foreach (self::ENTITIES as $model => ['interface' => $interface, 'traits' => $traits]) {
            $file = new PhpFile($app->directory() . '/' . Entity::extending($app, $model));
            $file->addInterface($interface);

            foreach ($traits as $trait) {
                $file->addTrait($trait);
            }

            if ('Sylius\\Component\\Core\\Model\\OrderItem' === $model) {
                self::initializeOrderItems($file);
            }

            $file->save();
        }

        Docker::run($app, 'yarn install');
        Assets::build($app);
        Symfony::cacheClear($app);

        // The plugin migrations are run with the others, unless the application does not let Sylius plugins prepend
        // theirs (sylius_core.prepend_doctrine_migrations: false): then generate the migration of the tables still
        // missing.
        Database::migrate($app);
        Database::generatePluginMigration($app, PluginRemoval::addDescription(self::LABEL), $schema);
        Database::migrate($app);
    }

    /**
     * The order item initializes the collection of the plugin: in a constructor of its own, or at the end of the one it
     * has.
     */
    private static function initializeOrderItems(PhpFile $orderItem): void
    {
        try {
            $constructor = $orderItem->findMethod('__construct');
        } catch (\RuntimeException) {
            $orderItem->addConstructor(<<<'PHP'

                    public function __construct()
                    {
                        parent::__construct();

                        $this->initializeProductBundleOrderItems();
                    }

                PHP);

            return;
        }

        foreach ($constructor->stmts ?? [] as $statement) {
            if (self::isOrderItemInitialization($statement)) {
                return;
            }
        }

        $orderItem->appendToMethod('__construct', self::ORDER_ITEM_INITIALIZATION);
    }

    public static function isOrderItemInitialization(Stmt $statement): bool
    {
        return $statement instanceof Stmt\Expression
            && $statement->expr instanceof MethodCall
            && $statement->expr->name instanceof Identifier
            && 'initializeProductBundleOrderItems' === $statement->expr->name->toString();
    }
}
