<?php

declare(strict_types=1);

namespace OpenColibri\Starter\Plugins\Remover;

use OpenColibri\Starter\Core\App;
use OpenColibri\Starter\Core\Component\RemoverInterface;
use OpenColibri\Starter\Core\PhpFile;
use OpenColibri\Starter\Core\Util\Assets;
use OpenColibri\Starter\Core\Util\Composer;
use OpenColibri\Starter\Core\Util\Docker;
use OpenColibri\Starter\Core\Util\Entity;
use OpenColibri\Starter\Core\Util\Symfony;
use OpenColibri\Starter\Plugins\Installer\LiveOnePageCheckoutInstaller;
use OpenColibri\Starter\Plugins\PluginRemoval;

use function Castor\io;

final readonly class LiveOnePageCheckoutRemover implements RemoverInterface
{
    public function name(): string
    {
        return 'live_one_page_checkout';
    }

    public function description(): string
    {
        return 'Remove the one page checkout, back to the checkout steps, by Sylius';
    }

    public function __invoke(App $app): void
    {
        io()->title('Removing Live One Page Checkout plugin');

        // Rolls back a plugin that never left this application, or prepares the migration dropping its column.
        $removal = PluginRemoval::start($app, 'Live One Page Checkout', LiveOnePageCheckoutInstaller::PACKAGE, LiveOnePageCheckoutInstaller::MIGRATIONS);

        // The entities first: the cache cleared by Composer must not find traits the package no longer ships.
        foreach (LiveOnePageCheckoutInstaller::ENTITIES as $model => ['interface' => $interface, 'traits' => $traits]) {
            $file = new PhpFile($app->directory() . '/' . Entity::extending($app, $model));

            foreach ($traits as $trait) {
                $file->removeTrait($trait);
            }

            $file->removeInterface($interface)->save();
        }

        // Its recipe takes back the bundle, its config, its routes and the import of its shop assets.
        Composer::allowContribRecipes($app);
        Docker::run($app, 'composer remove ' . LiveOnePageCheckoutInstaller::PACKAGE);
        Docker::run($app, 'yarn install');
        Assets::build($app);
        Symfony::cacheClear($app);
        $removal->finish($app);
    }
}
