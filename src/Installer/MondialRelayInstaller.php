<?php

declare(strict_types=1);

namespace OpenColibri\Starter\Plugins\Installer;

use OpenColibri\Starter\Core\App;
use OpenColibri\Starter\Core\Util\Composer;
use OpenColibri\Starter\Core\Util\Docker;
use OpenColibri\Starter\Core\Util\Symfony;

use function Castor\fs;
use function Castor\io;

final readonly class MondialRelayInstaller implements GroupedPluginInstallerInterface, LicensedPluginInstallerInterface, DependentPluginInstallerInterface
{
    public const string PACKAGE = 'opencolibri/sylius-mondial-relay-plugin';

    public const string BUNDLE = 'OpenColibri\\SyliusMondialRelayPlugin\\OpenColibriSyliusMondialRelayPlugin';

    /** The 0.x versions, until the plugin is stable. */
    public const string CONSTRAINT = '^0.1';

    public const string CONFIG = 'config/packages/opencolibri_sylius_mondial_relay.yaml';

    /** The block of the merchant credentials in .env, marked like the ones of the Flex recipes. */
    public const string ENV_BLOCK = <<<'DOTENV'
        ###> opencolibri/sylius-mondial-relay-plugin ###
        # The brand code ("code enseigne") and the private key ("clé privée") of your Mondial Relay merchant account:
        # set them in .env.local, or in the environment of the server.
        MONDIAL_RELAY_BRAND=
        MONDIAL_RELAY_PRIVATE_KEY=
        ###< opencolibri/sylius-mondial-relay-plugin ###

        DOTENV;

    public function name(): string
    {
        return 'mondial_relay';
    }

    public function description(): string
    {
        return 'Mondial Relay pickup points at checkout, a provider of the Setono Pickup Point plugin, by OpenColibri';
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

    public function requires(): array
    {
        return ['pickup_point'];
    }

    public function __invoke(App $app): void
    {
        io()->title('Adding Mondial Relay plugin');

        Composer::allowContribRecipes($app);
        // The plugin has no recipe, and its configuration needs the bundle: clear the cache once it is there.
        Docker::run($app, \sprintf('composer require %s --no-scripts', escapeshellarg(self::PACKAGE . ':' . self::CONSTRAINT)));
        Symfony::addBundle($app, self::BUNDLE);

        fs()->dumpFile($app->directory() . '/' . self::CONFIG, <<<'YAML'
            opencolibri_sylius_mondial_relay:
                brand: '%env(MONDIAL_RELAY_BRAND)%'
                private_key: '%env(MONDIAL_RELAY_PRIVATE_KEY)%'
                # limit: 10    # relay points offered at checkout, nearest first (1 to 30)
                # timeout: 5   # seconds to wait for Mondial Relay before showing no relay point

            YAML);

        $env = $app->directory() . '/.env';

        if (file_exists($env) && !str_contains(fs()->readFile($env), '###> ' . self::PACKAGE . ' ###')) {
            fs()->appendToFile($env, "\n" . self::ENV_BLOCK);
        }

        Symfony::cacheClear($app);

        io()->note('Set MONDIAL_RELAY_BRAND and MONDIAL_RELAY_PRIVATE_KEY in .env.local, then choose Mondial Relay as the pickup point provider of a shipping method in the admin.');
    }
}
