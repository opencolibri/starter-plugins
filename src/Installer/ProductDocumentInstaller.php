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
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt;

use function Castor\io;

final readonly class ProductDocumentInstaller implements GroupedPluginInstallerInterface, LicensedPluginInstallerInterface
{
    public const string PACKAGE = 'bitexpert/sylius-product-document-plugin';

    /** The 0.x versions support Sylius 2. */
    public const string CONSTRAINT = '^0.2';

    public const string BUNDLE = 'BitExpert\\SyliusProductDocumentPlugin\\BitExpertSyliusProductDocumentPlugin';

    public const string LABEL = 'Product Document';

    public const string PRODUCT = 'Sylius\\Component\\Core\\Model\\Product';

    public const string INTERFACE = 'BitExpert\\SyliusProductDocumentPlugin\\Model\\HasProductDocumentsInterface';

    public const string TRAIT = 'BitExpert\\SyliusProductDocumentPlugin\\Entity\\Trait\\HasProductDocumentsTrait';

    /** The statement the product constructor runs for the plugin. */
    public const string DOCUMENTS_INITIALIZATION = '$this->initializeProductDocumentsCollection();';

    public function name(): string
    {
        return 'product_document';
    }

    public function description(): string
    {
        return 'Documents (PDF, images...) attached to the products, by type, to download, by bitExpert';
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
        io()->title('Adding Product Document plugin');

        // The mapped schema before the plugin, to generate the migration of its tables.
        $schema = Database::mappedSchema($app);

        Composer::allowContribRecipes($app);
        // The plugin has no recipe, and its mapping needs the product to implement its interface: clear the cache once
        // both are there.
        Docker::run($app, \sprintf('composer require %s --no-scripts', escapeshellarg(self::PACKAGE . ':' . self::CONSTRAINT)));
        Symfony::addBundle($app, self::BUNDLE);

        // Its config (the document storage) and its routes: the document types of the admin and the downloads.
        PluginResourceCopier::copy($app, 'product_document');

        $product = new PhpFile($app->directory() . '/' . Entity::extending($app, self::PRODUCT));
        $product->addInterface(self::INTERFACE)->addTrait(self::TRAIT);
        self::initializeProductDocuments($product);
        $product->save();

        Symfony::cacheClear($app);
        // The migrations the plugin ships are written for MySQL, and the application never runs them (their namespace
        // is not the one the plugin registers): generate the one of its tables, once the others are run.
        Database::migrate($app);
        Database::generatePluginMigration($app, PluginRemoval::addDescription(self::LABEL), $schema);
        Database::migrate($app);
    }

    /**
     * The product initializes the collection of the plugin: in a constructor of its own, or at the end of the one it
     * has.
     */
    private static function initializeProductDocuments(PhpFile $product): void
    {
        try {
            $constructor = $product->findMethod('__construct');
        } catch (\RuntimeException) {
            $product->addConstructor(<<<'PHP'

                    public function __construct()
                    {
                        parent::__construct();

                        $this->initializeProductDocumentsCollection();
                    }

                PHP);

            return;
        }

        foreach ($constructor->stmts ?? [] as $statement) {
            if (self::isProductDocumentsInitialization($statement)) {
                return;
            }
        }

        $product->appendToMethod('__construct', self::DOCUMENTS_INITIALIZATION);
    }

    public static function isProductDocumentsInitialization(Stmt $statement): bool
    {
        return $statement instanceof Stmt\Expression
            && $statement->expr instanceof MethodCall
            && $statement->expr->name instanceof Identifier
            && 'initializeProductDocumentsCollection' === $statement->expr->name->toString();
    }
}
