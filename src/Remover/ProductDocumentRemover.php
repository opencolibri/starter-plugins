<?php

declare(strict_types=1);

namespace OpenColibri\Starter\Plugins\Remover;

use OpenColibri\Starter\Core\App;
use OpenColibri\Starter\Core\Component\RemoverInterface;
use OpenColibri\Starter\Core\PhpFile;
use OpenColibri\Starter\Core\Util\Composer;
use OpenColibri\Starter\Core\Util\Docker;
use OpenColibri\Starter\Core\Util\Entity;
use OpenColibri\Starter\Core\Util\Symfony;
use OpenColibri\Starter\Plugins\Installer\ProductDocumentInstaller;
use OpenColibri\Starter\Plugins\PluginRemoval;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;

use function Castor\finder;
use function Castor\fs;
use function Castor\io;

final readonly class ProductDocumentRemover implements RemoverInterface
{
    public function name(): string
    {
        return 'product_document';
    }

    public function description(): string
    {
        return 'Remove the product documents and their types, by bitExpert';
    }

    public function __invoke(App $app): void
    {
        io()->title('Removing Product Document plugin');

        // Rolls back a plugin that never left this application, or prepares the migration dropping its tables.
        $removal = PluginRemoval::start($app, ProductDocumentInstaller::LABEL, ProductDocumentInstaller::PACKAGE);

        Composer::allowContribRecipes($app);

        // The product first: the cache cleared by Composer must not find a trait the package no longer ships.
        $product = new PhpFile($app->directory() . '/' . Entity::extending($app, ProductDocumentInstaller::PRODUCT));
        self::stopInitializingProductDocuments($product);
        $product->removeTrait(ProductDocumentInstaller::TRAIT)->removeInterface(ProductDocumentInstaller::INTERFACE)->save();

        foreach (finder()->files()->in(\dirname(__DIR__, 2) . '/resources/product_document') as $file) {
            fs()->remove($app->directory() . '/' . $file->getRelativePathname());
        }

        $bundles = $app->directory() . '/config/bundles.php';
        $content = fs()->readFile($bundles);
        $replaced = preg_replace(\sprintf('/^\s*%s::class\s*=>.*\R/m', preg_quote(ProductDocumentInstaller::BUNDLE, '/')), '', $content);

        if (null !== $replaced && $replaced !== $content) {
            fs()->dumpFile($bundles, $replaced);
        }

        // The uploaded documents (public/media/documents) stay, like the product images.
        Docker::run($app, 'composer remove ' . ProductDocumentInstaller::PACKAGE);
        Symfony::cacheClear($app);
        $removal->finish($app);
    }

    /**
     * Takes the plugin statement out of the product constructor, and the constructor itself when the installer added
     * it (nothing else than the parent call is left).
     */
    private static function stopInitializingProductDocuments(PhpFile $product): void
    {
        try {
            $constructor = $product->findMethod('__construct');
        } catch (\RuntimeException) {
            return;
        }

        $statements = array_values(array_filter(
            $constructor->stmts ?? [],
            static fn(Stmt $statement): bool => !ProductDocumentInstaller::isProductDocumentsInitialization($statement),
        ));

        if ([] === $statements || (1 === \count($statements) && self::isParentConstructorCall($statements[0]))) {
            $product->removeConstructor();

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
