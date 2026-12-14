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
use OpenColibri\Starter\Core\Util\Symfony;
use OpenColibri\Starter\Plugins\Installer\ProductBundleInstaller;
use OpenColibri\Starter\Plugins\PluginRemoval;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;

use function Castor\io;

final readonly class ProductBundleRemover implements RemoverInterface
{
    public function name(): string
    {
        return 'product_bundle';
    }

    public function description(): string
    {
        return 'Remove the product bundles, by Sylius';
    }

    public function __invoke(App $app): void
    {
        io()->title('Removing Product Bundle plugin');

        // Rolls back a plugin that never left this application, or prepares the migration dropping its tables.
        $removal = PluginRemoval::start($app, ProductBundleInstaller::LABEL, ProductBundleInstaller::PACKAGE, ProductBundleInstaller::MIGRATIONS);

        // The entities first: the cache cleared by Composer must not find traits the package no longer ships.
        foreach (ProductBundleInstaller::ENTITIES as $model => ['interface' => $interface, 'traits' => $traits]) {
            $file = new PhpFile($app->directory() . '/' . Entity::extending($app, $model));

            if ('Sylius\\Component\\Core\\Model\\OrderItem' === $model) {
                self::stopInitializingOrderItems($file);
            }

            foreach ($traits as $trait) {
                $file->removeTrait($trait);
            }

            $file->removeInterface($interface)->save();
        }

        // Its recipe takes back the bundle, its config, its routes and the imports of its assets.
        Composer::allowContribRecipes($app);
        Docker::run($app, 'composer remove ' . ProductBundleInstaller::PACKAGE);
        Docker::run($app, 'yarn install');
        Assets::build($app);
        Symfony::cacheClear($app);
        $removal->finish($app);
    }

    /**
     * Takes the plugin statement out of the order item constructor, and the constructor itself when the installer
     * added it (nothing else than the parent call is left).
     */
    private static function stopInitializingOrderItems(PhpFile $orderItem): void
    {
        try {
            $constructor = $orderItem->findMethod('__construct');
        } catch (\RuntimeException) {
            return;
        }

        $statements = array_values(array_filter(
            $constructor->stmts ?? [],
            static fn(Stmt $statement): bool => !ProductBundleInstaller::isOrderItemInitialization($statement),
        ));

        if ([] === $statements || (1 === \count($statements) && self::isParentConstructorCall($statements[0]))) {
            $orderItem->removeConstructor();

            return;
        }

        $constructor->stmts = $statements;
    }

    private static function isParentConstructorCall(Stmt $statement): bool
    {
        return $statement instanceof Stmt\Expression
            && $statement->expr instanceof StaticCall
            && $statement->expr->class instanceof Name
            && 'parent' === $statement->expr->class->toLowerString()
            && $statement->expr->name instanceof Identifier
            && '__construct' === $statement->expr->name->toLowerString();
    }
}
