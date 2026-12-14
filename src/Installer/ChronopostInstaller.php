<?php

declare(strict_types=1);

namespace OpenColibri\Starter\Plugins\Installer;

use OpenColibri\Starter\Core\App;
use OpenColibri\Starter\Core\Util\Composer;
use OpenColibri\Starter\Core\Util\Docker;
use OpenColibri\Starter\Core\Util\Symfony;

use function Castor\io;

/**
 * Chronopost for the shipments: its relay points ("Points Relais") as a provider of the Setono Pickup Point plugin,
 * and its shipping labels as a gateway of the BitBag Shipping Export plugin. Studio Waaz took over the plugin of Ikuzo
 * for Sylius 2, under the "waaz" vendor but in the Ikuzo namespace.
 */
final readonly class ChronopostInstaller implements GroupedPluginInstallerInterface, LicensedPluginInstallerInterface, DependentPluginInstallerInterface
{
    public const string PACKAGE = 'waaz/chronopost-plugin';

    /** The 2.x versions support Sylius 2. */
    public const string CONSTRAINT = '^2.0';

    public const string BUNDLE = 'Ikuzo\\SyliusChronopostPlugin\\IkuzoSyliusChronopostPlugin';

    /**
     * Its SOAP client: the 2.x versions the plugin requires do not load on PHP 8.4+ (SoapClient::__doRequest() gained
     * an argument), the 4.x versions fix it with the same API.
     */
    public const string SOAP_CLIENT = 'debuss-a/mtomsoapclient';

    public const string SOAP_CLIENT_CONSTRAINT = '4.0.1 as 2.1.1';

    public function name(): string
    {
        return 'chronopost';
    }

    public function description(): string
    {
        return 'Chronopost relay points at checkout and shipping labels, by Studio Waaz';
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
        return ['pickup_point', 'shipping_export'];
    }

    public function __invoke(App $app): void
    {
        io()->title('Adding Chronopost plugin');

        Composer::allowContribRecipes($app);
        // The plugin has no recipe and no configuration: clear the cache once its bundle is there.
        // TODO: drop the SOAP client alias once the plugin allows debuss-a/mtomsoapclient 4.x, which loads on PHP 8.4+
        //  (https://github.com/StudioWaaz/SyliusChronopostPlugin/pull/2).
        Docker::run($app, \sprintf(
            'composer require %s %s --no-scripts',
            escapeshellarg(self::PACKAGE . ':' . self::CONSTRAINT),
            escapeshellarg(self::SOAP_CLIENT . ':' . self::SOAP_CLIENT_CONSTRAINT),
        ));
        Symfony::addBundle($app, self::BUNDLE);
        Symfony::cacheClear($app);

        io()->note('Choose Chronopost as the pickup point provider of a shipping method, and create a Chronopost shipping gateway with your contract number and password in the admin (Configuration > Shipping gateways) to export the labels.');
    }
}
