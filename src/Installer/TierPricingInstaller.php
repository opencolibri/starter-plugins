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
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt;

use function Castor\io;

/**
 * Quantity discounts per product: a B2C need ("10% off from 5 units", for every customer). B2B tier pricing (price
 * lists per customer group or organization) belongs to Sylius Plus, which the starter does not overlap.
 */
final readonly class TierPricingInstaller implements GroupedPluginInstallerInterface, LicensedPluginInstallerInterface
{
    public const string PACKAGE = 'setono/sylius-tier-pricing-plugin';

    /**
     * The 2.x versions support Sylius 2, and only have alpha releases so far: from alpha.3, the trait initializes the
     * collection in initializePriceTiers() instead of a constructor of its own.
     */
    public const string CONSTRAINT = '^2.0.0-alpha.3@alpha';

    public const string BUNDLE = 'Setono\\SyliusTierPricingPlugin\\SetonoSyliusTierPricingPlugin';

    public const string LABEL = 'Tier Pricing';

    public const string PRODUCT = 'Sylius\\Component\\Core\\Model\\Product';

    public const string INTERFACE = 'Setono\\SyliusTierPricingPlugin\\Model\\ProductInterface';

    public const string TRAIT = 'Setono\\SyliusTierPricingPlugin\\Model\\ProductTrait';

    /** The statement the product constructor runs for the plugin. */
    public const string PRICE_TIERS_INITIALIZATION = '$this->initializePriceTiers();';

    public function name(): string
    {
        return 'tier_pricing';
    }

    public function description(): string
    {
        return 'Quantity discounts per product, for every customer (B2C), by Setono';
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
        io()->title('Adding Tier Pricing plugin');

        // The mapped schema before the plugin, to generate the migration of its tables.
        $schema = Database::mappedSchema($app);

        Composer::allowContribRecipes($app);
        // The plugin has no recipe, and its mapping needs the product to implement its interface: clear the cache once
        // both are there.
        Docker::run($app, \sprintf('composer require %s --no-scripts', escapeshellarg(self::PACKAGE . ':' . self::CONSTRAINT)));
        Symfony::addBundle($app, self::BUNDLE);

        $product = new PhpFile($app->directory() . '/' . Entity::extending($app, self::PRODUCT));
        $product->addInterface(self::INTERFACE)->addTrait(self::TRAIT);
        self::initializePriceTiers($product);
        $product->save();

        Symfony::cacheClear($app);
        // The plugin ships no migration: generate the one of its table, once the others are run.
        Database::migrate($app);
        Database::generatePluginMigration($app, PluginRemoval::addDescription(self::LABEL), $schema);
        Database::migrate($app);
    }

    /**
     * The product initializes the collection of the plugin: in a constructor of its own, or at the end of the one it
     * has.
     */
    private static function initializePriceTiers(PhpFile $product): void
    {
        try {
            $constructor = $product->findMethod('__construct');
        } catch (\RuntimeException) {
            $product->addConstructor(<<<'PHP'

                    public function __construct()
                    {
                        parent::__construct();

                        $this->initializePriceTiers();
                    }

                PHP);

            return;
        }

        foreach ($constructor->stmts ?? [] as $statement) {
            if (self::isPriceTiersInitialization($statement)) {
                return;
            }
        }

        $product->appendToMethod('__construct', self::PRICE_TIERS_INITIALIZATION);
    }

    public static function isPriceTiersInitialization(Stmt $statement): bool
    {
        return $statement instanceof Stmt\Expression
            && $statement->expr instanceof MethodCall
            && $statement->expr->name instanceof Identifier
            && 'initializePriceTiers' === $statement->expr->name->toString();
    }
}
