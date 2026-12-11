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

final readonly class AdyenInstaller implements GroupedPluginInstallerInterface, LicensedPluginInstallerInterface, DependentPluginInstallerInterface
{
    /** The model the plugin adds the commodity code of Level 2/3 card data to. */
    public const string PRODUCT_VARIANT = 'Sylius\\Component\\Core\\Model\\ProductVariant';

    public const string INTERFACE = 'Sylius\\AdyenPlugin\\Entity\\CommodityCodeAwareInterface';

    public const string TRAIT = 'Sylius\\AdyenPlugin\\Entity\\CommodityCodeAwareTrait';

    /** The Adyen Web drop-in the plugin assets import, which its Flex recipe adds to package.json. */
    public const string ADYEN_WEB = '@adyen/adyen-web';

    public function name(): string
    {
        return 'adyen';
    }

    public function description(): string
    {
        return 'Adyen payment gateway (cards, Apple Pay, Google Pay...), by Sylius';
    }

    public function package(): string
    {
        return 'sylius/adyen-plugin';
    }

    public function license(): string
    {
        return 'MIT';
    }

    public function group(): string
    {
        return self::PAYMENT;
    }

    /**
     * Its composer.json requires the Refund plugin: sylius:plugin:add installs it first, so the application requires
     * it too, the way Sylius-Standard does, and removing Adyen keeps it.
     */
    public function requires(): array
    {
        return ['refund'];
    }

    public function __invoke(App $app): void
    {
        io()->title('Adding Adyen plugin');

        Composer::allowContribRecipes($app);
        // The Refund plugin it requires is installed first (see requires()). Clear the cache once the product variant
        // maps the commodity code.
        Docker::run($app, 'composer require sylius/adyen-plugin --no-scripts');

        (new PhpFile($app->directory() . '/' . Entity::extending($app, self::PRODUCT_VARIANT)))
            ->addInterface(self::INTERFACE)
            ->addTrait(self::TRAIT)
            ->save()
        ;

        // Its contrib recipe imports the plugin assets in the shop and admin entrypoints, and adds the Adyen Web drop-in.
        Docker::run($app, 'yarn install');
        Symfony::cacheClear($app);
        Docker::run($app, 'bin/console assets:install public');
        Database::migrate($app);
        Assets::build($app);
    }
}
