<?php

declare(strict_types=1);

namespace OpenColibri\Starter\Plugins\Installer;

use OpenColibri\Starter\Core\App;
use OpenColibri\Starter\Core\Util\Composer;
use OpenColibri\Starter\Core\Util\Database;
use OpenColibri\Starter\Core\Util\Docker;
use OpenColibri\Starter\Core\Util\Symfony;
use OpenColibri\Starter\Plugins\PluginRemoval;
use OpenColibri\Starter\Plugins\PluginResourceCopier;

use function Castor\io;

final readonly class TermsInstaller implements GroupedPluginInstallerInterface
{
    public const string PACKAGE = 'setono/sylius-terms-plugin';

    /** The 3.x versions support Sylius 2, and only have beta releases so far. */
    public const string CONSTRAINT = '^3.0@beta';

    public const string BUNDLE = 'Setono\\SyliusTermsPlugin\\SetonoSyliusTermsPlugin';

    public const string LABEL = 'Terms';

    public function name(): string
    {
        return 'terms';
    }

    public function description(): string
    {
        return 'Terms checkboxes on checkout, registration and contact, and a page per terms, by Setono';
    }

    public function package(): string
    {
        return self::PACKAGE;
    }

    public function group(): string
    {
        return self::ORDERS;
    }

    public function __invoke(App $app): void
    {
        io()->title('Adding Terms plugin');

        // The mapped schema before the plugin, to generate the migration of its tables.
        $schema = Database::mappedSchema($app);

        Composer::allowContribRecipes($app);
        // The plugin has no recipe, and does not compile without its routes: clear the cache once they are there.
        // Its 3.0 beta still requires doctrine/persistence 3 and Symfony UX 2: --with-all-dependencies downgrades them
        // (and doctrine/doctrine-bundle to 2.x) until the plugin allows the newer ones (opencolibri/colibri-starter#78).
        Docker::run($app, \sprintf('composer require %s --with-all-dependencies --no-scripts', escapeshellarg(self::PACKAGE . ':' . self::CONSTRAINT)));
        Symfony::addBundle($app, self::BUNDLE);

        // Its routes: the admin pages and the shop page of each terms.
        PluginResourceCopier::copy($app, 'terms');

        Symfony::cacheClear($app);
        // The scripts of its admin content editor.
        Docker::run($app, 'bin/console assets:install public');
        // The plugin ships no migration: generate the one of its tables, once the others are run.
        Database::migrate($app);
        Database::generatePluginMigration($app, PluginRemoval::addDescription(self::LABEL), $schema);
        Database::migrate($app);
    }
}
