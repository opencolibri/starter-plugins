<?php

declare(strict_types=1);

namespace OpenColibri\Starter\Plugins\Remover;

use OpenColibri\Starter\Core\App;
use OpenColibri\Starter\Core\Component\RemoverInterface;
use OpenColibri\Starter\Core\PhpFile;
use OpenColibri\Starter\Core\Util\Docker;
use OpenColibri\Starter\Core\Util\Entity;
use OpenColibri\Starter\Core\Util\Symfony;
use OpenColibri\Starter\Plugins\Installer\TierPricingInstaller;
use OpenColibri\Starter\Plugins\PluginRemoval;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;

use function Castor\fs;
use function Castor\io;

final readonly class TierPricingRemover implements RemoverInterface
{
    public function name(): string
    {
        return 'tier_pricing';
    }

    public function description(): string
    {
        return 'Remove the Tier Pricing plugin and the price tiers, by Setono';
    }

    public function __invoke(App $app): void
    {
        io()->title('Removing Tier Pricing plugin');

        // Rolls back a plugin that never left this application, or prepares the migration dropping its table.
        $removal = PluginRemoval::start($app, TierPricingInstaller::LABEL, TierPricingInstaller::PACKAGE);

        // The product first: the cache cleared by Composer must not find a trait the package no longer ships.
        $product = new PhpFile($app->directory() . '/' . Entity::extending($app, TierPricingInstaller::PRODUCT));
        self::stopInitializingPriceTiers($product);
        $product->removeTrait(TierPricingInstaller::TRAIT)->removeInterface(TierPricingInstaller::INTERFACE)->save();

        $bundles = $app->directory() . '/config/bundles.php';
        $content = fs()->readFile($bundles);
        $replaced = preg_replace(\sprintf('/^\s*%s::class\s*=>.*\R/m', preg_quote(TierPricingInstaller::BUNDLE, '/')), '', $content);

        if (null !== $replaced && $replaced !== $content) {
            fs()->dumpFile($bundles, $replaced);
        }

        Docker::run($app, 'composer remove ' . TierPricingInstaller::PACKAGE);
        Symfony::cacheClear($app);
        $removal->finish($app);
    }

    /**
     * Takes the plugin statement out of the product constructor, and the constructor itself when the installer added
     * it (nothing else than the parent call is left).
     */
    private static function stopInitializingPriceTiers(PhpFile $product): void
    {
        try {
            $constructor = $product->findMethod('__construct');
        } catch (\RuntimeException) {
            return;
        }

        $statements = array_values(array_filter(
            $constructor->stmts ?? [],
            static fn(Stmt $statement): bool => !TierPricingInstaller::isPriceTiersInitialization($statement),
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
