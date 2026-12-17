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
use OpenColibri\Starter\Plugins\Installer\MinimumOrderValueInstaller;
use OpenColibri\Starter\Plugins\PluginRemoval;

use function Castor\finder;
use function Castor\fs;
use function Castor\io;

final readonly class MinimumOrderValueRemover implements RemoverInterface
{
    public function name(): string
    {
        return 'minimum_order_value';
    }

    public function description(): string
    {
        return 'Remove the minimum order value of the channels, by bitExpert';
    }

    public function __invoke(App $app): void
    {
        io()->title('Removing Minimum Order Value plugin');

        // Rolls back a plugin that never left this application, or prepares the migration dropping its column.
        $removal = PluginRemoval::start($app, MinimumOrderValueInstaller::LABEL, MinimumOrderValueInstaller::PACKAGE);

        Composer::allowContribRecipes($app);

        // The channel first: the cache cleared by Composer must not find a trait the package no longer ships.
        (new PhpFile($app->directory() . '/' . Entity::extending($app, MinimumOrderValueInstaller::CHANNEL)))
            ->removeTrait(MinimumOrderValueInstaller::TRAIT)
            ->removeInterface(MinimumOrderValueInstaller::INTERFACE)
            ->save()
        ;

        foreach (finder()->files()->in(\dirname(__DIR__, 2) . '/resources/minimum_order_value') as $file) {
            fs()->remove($app->directory() . '/' . $file->getRelativePathname());
        }

        $bundles = $app->directory() . '/config/bundles.php';
        $content = fs()->readFile($bundles);
        $replaced = preg_replace(\sprintf('/^\s*%s::class\s*=>.*\R/m', preg_quote(MinimumOrderValueInstaller::BUNDLE, '/')), '', $content);

        if (null !== $replaced && $replaced !== $content) {
            fs()->dumpFile($bundles, $replaced);
        }

        Docker::run($app, 'composer remove ' . MinimumOrderValueInstaller::PACKAGE);
        Symfony::cacheClear($app);
        $removal->finish($app);
    }
}
