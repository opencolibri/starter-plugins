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
use OpenColibri\Starter\Plugins\Installer\PickupPointInstaller;
use OpenColibri\Starter\Plugins\PluginRemoval;

use function Castor\finder;
use function Castor\fs;
use function Castor\io;

final readonly class PickupPointRemover implements RemoverInterface
{
    public function name(): string
    {
        return 'pickup_point';
    }

    public function description(): string
    {
        return 'Remove the Pickup Point plugin and the chosen pickup points, by Setono';
    }

    public function __invoke(App $app): void
    {
        io()->title('Removing Pickup Point plugin');

        // Rolls back a plugin that never left this application, or prepares the migration dropping its columns.
        $removal = PluginRemoval::start($app, PickupPointInstaller::LABEL, PickupPointInstaller::PACKAGE);

        Composer::allowContribRecipes($app);

        foreach (PickupPointInstaller::ENTITIES as $model => ['interface' => $interface, 'trait' => $trait]) {
            (new PhpFile($app->directory() . '/' . Entity::extending($app, $model)))
                ->removeTrait($trait)
                ->removeInterface($interface)
                ->save()
            ;
        }

        foreach (finder()->files()->in(\dirname(__DIR__, 2) . '/resources/pickup_point') as $file) {
            fs()->remove($app->directory() . '/' . $file->getRelativePathname());
        }

        $bundles = $app->directory() . '/config/bundles.php';
        $content = fs()->readFile($bundles);
        $replaced = preg_replace(\sprintf('/^\s*%s::class\s*=>.*\R/m', preg_quote(PickupPointInstaller::BUNDLE, '/')), '', $content);

        if (null !== $replaced && $replaced !== $content) {
            fs()->dumpFile($bundles, $replaced);
        }

        Docker::run($app, 'composer remove ' . PickupPointInstaller::PACKAGE);
        Symfony::cacheClear($app);
        $removal->finish($app);
    }
}
