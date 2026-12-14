<?php

declare(strict_types=1);

namespace OpenColibri\Starter\Plugins\Installer;

use OpenColibri\Starter\Core\App;
use OpenColibri\Starter\Core\Util\Composer;
use OpenColibri\Starter\Core\Util\Database;
use OpenColibri\Starter\Core\Util\Docker;
use OpenColibri\Starter\Core\Util\Symfony;
use OpenColibri\Starter\Plugins\PluginRemoval;

use function Castor\fs;
use function Castor\io;

/**
 * The shipping gateways of the carriers (Chronopost...) and the export of the shipments to them, which returns their
 * shipping labels: a carrier plugin brings its gateway, this plugin only the admin screens.
 */
final readonly class ShippingExportInstaller implements GroupedPluginInstallerInterface, LicensedPluginInstallerInterface
{
    public const string PACKAGE = 'bitbag/shipping-export-plugin';

    /** The 4.x versions support Sylius 2. */
    public const string CONSTRAINT = '^4.0';

    public const string BUNDLE = 'BitBag\\SyliusShippingExportPlugin\\BitBagSyliusShippingExportPlugin';

    /**
     * The Symfony UX packages its 4.x versions require at 2.x, while Sylius 2.3 installs their 3.x: the only packages
     * the install changes besides it.
     *
     * TODO: require the plugin alone once BitBag allows Symfony UX 3
     *  (https://github.com/BitBagCommerce/SyliusShippingExportPlugin/pull/63).
     */
    public const array UX_PACKAGES = [
        'symfony/stimulus-bundle',
        'symfony/ux-autocomplete',
        'symfony/ux-live-component',
        'symfony/ux-twig-component',
    ];

    public const string LABEL = 'Shipping Export';

    /** Its configuration and its admin routes, at the paths of its Flex recipe, which "composer remove" unconfigures. */
    public const string CONFIG = 'config/packages/bitbag_shipping_export_plugin.yaml';

    public const string ROUTES = 'config/routes/bitbag_shipping_export_plugin.yaml';

    /** Where the shipping labels are saved (the bitbag.shipping_labels_path parameter), ignored by git. */
    public const string LABELS_DIRECTORY = '/shipping_labels/';

    public function name(): string
    {
        return 'shipping_export';
    }

    public function description(): string
    {
        return 'Shipping gateways of the carriers, export of the shipments and their labels, by BitBag';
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
        io()->title('Adding Shipping Export plugin');

        // The mapped schema before the plugin, to generate the migration of the tables it adds.
        $schema = Database::mappedSchema($app);

        Composer::allowContribRecipes($app);
        // Its contrib recipe dates from Sylius 1: write its files below, with the admin path of the application, and
        // clear the cache once they are there.
        // Until it allows Symfony UX 3, its UX packages go down to 2.x, which Sylius 2.3 also accepts: update only them
        // with it, rather than every dependency of the application.
        Docker::run($app, \sprintf('composer require %s --no-update', escapeshellarg(self::PACKAGE . ':' . self::CONSTRAINT)));
        Docker::run($app, \sprintf('composer update %s %s --no-scripts', self::PACKAGE, implode(' ', self::UX_PACKAGES)));
        Symfony::addBundle($app, self::BUNDLE);

        fs()->dumpFile($app->directory() . '/' . self::CONFIG, <<<'YAML'
            imports:
                - { resource: "@BitBagSyliusShippingExportPlugin/Resources/config/config.yml" }

            YAML);

        fs()->dumpFile($app->directory() . '/' . self::ROUTES, <<<'YAML'
            bitbag_shipping_export_plugin:
                resource: "@BitBagSyliusShippingExportPlugin/Resources/config/routing.yml"
                prefix: '/%sylius_admin.path_name%'

            YAML);

        $gitignore = $app->directory() . '/.gitignore';

        if (file_exists($gitignore) && !str_contains(fs()->readFile($gitignore), self::LABELS_DIRECTORY)) {
            fs()->appendToFile($gitignore, \sprintf("\n###> %1\$s ###\n%2\$s\n###< %1\$s ###\n", self::PACKAGE, self::LABELS_DIRECTORY));
        }

        Symfony::cacheClear($app);
        // The plugin ships no migration: generate the one of its tables, once the others are run.
        Database::migrate($app);
        Database::generatePluginMigration($app, PluginRemoval::addDescription(self::LABEL), $schema);
        Database::migrate($app);

        io()->note('Add a carrier plugin (chronopost...), then create its gateway in the admin: Configuration > Shipping gateways.');
    }
}
