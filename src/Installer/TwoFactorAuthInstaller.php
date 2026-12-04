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
use OpenColibri\Starter\Plugins\PluginResourceCopier;
use OpenColibri\Starter\Plugins\PluginRemoval;

use function Castor\io;

final readonly class TwoFactorAuthInstaller implements GroupedPluginInstallerInterface, LicensedPluginInstallerInterface
{
    public const string INTERFACE = 'BitExpert\\SyliusTwoFactorAuthPlugin\\Entity\\TwoFactorAuthInterface';

    public const string TRAIT = 'BitExpert\\SyliusTwoFactorAuthPlugin\\Entity\\TwoFactorAuthTrait';

    /** The Sylius models of the users, whose entities get the second factor. */
    public const array ENTITIES = ['Sylius\\Component\\Core\\Model\\AdminUser', 'Sylius\\Component\\Core\\Model\\ShopUser'];

    public function name(): string
    {
        return '2fa';
    }

    public function description(): string
    {
        return 'Two-factor authentication (authenticator app or email) for admin and shop users, by bitExpert';
    }

    public function package(): string
    {
        return 'bitexpert/sylius-2fa-plugin';
    }

    public function license(): string
    {
        return 'MIT';
    }

    public function group(): string
    {
        return self::SECURITY;
    }

    public function __invoke(App $app): void
    {
        io()->title('Adding 2FA plugin');

        // The mapped schema before the plugin, to generate the migration of the tables it changes.
        $schema = Database::mappedSchema($app);

        // The scheb/2fa-bundle and endroid/qr-code-bundle recipes register their bundles; the plugin has none.
        Composer::allowContribRecipes($app);
        // endroid/qr-code-bundle pulls the endroid/installer Composer plugin, whose trust prompt would block the
        // install: Flex already registers its bundle, so the plugin stays disabled.
        Docker::run($app, 'composer config allow-plugins.endroid/installer false');
        // Without its config (copied below), the plugin bundle does not compile: clear the cache once it is there.
        Docker::run($app, 'composer require bitexpert/sylius-2fa-plugin --no-scripts');
        Symfony::addBundle($app, 'Scheb\\TwoFactorBundle\\SchebTwoFactorBundle');
        Symfony::addBundle($app, 'Endroid\\QrCodeBundle\\EndroidQrCodeBundle');
        Symfony::addBundle($app, 'BitExpert\\SyliusTwoFactorAuthPlugin\\BitExpertSyliusTwoFactorAuthPlugin');

        // The plugin config, the admin and shop firewalls second factor and its routes.
        PluginResourceCopier::copy($app, '2fa');

        foreach (self::ENTITIES as $model) {
            (new PhpFile($app->directory() . '/' . Entity::extending($app, $model)))
                ->addInterface(self::INTERFACE)
                ->addTrait(self::TRAIT)
                ->save()
            ;
        }

        Symfony::cacheClear($app);
        Docker::run($app, 'bin/console assets:install public');
        // The columns of the second factor, in a migration generated once the others are run.
        Database::migrate($app);
        Database::generatePluginMigration($app, PluginRemoval::addDescription('2FA'), $schema);
        Database::migrate($app);
    }
}
