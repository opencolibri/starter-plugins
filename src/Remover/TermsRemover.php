<?php

declare(strict_types=1);

namespace OpenColibri\Starter\Plugins\Remover;

use OpenColibri\Starter\Core\App;
use OpenColibri\Starter\Core\Component\RemoverInterface;
use OpenColibri\Starter\Core\Util\Composer;
use OpenColibri\Starter\Core\Util\Docker;
use OpenColibri\Starter\Core\Util\Symfony;
use OpenColibri\Starter\Plugins\Installer\TermsInstaller;
use OpenColibri\Starter\Plugins\PluginRemoval;

use function Castor\finder;
use function Castor\fs;
use function Castor\io;

final readonly class TermsRemover implements RemoverInterface
{
    public function name(): string
    {
        return 'terms';
    }

    public function description(): string
    {
        return 'Remove the Terms plugin and its terms, by Setono';
    }

    public function __invoke(App $app): void
    {
        io()->title('Removing Terms plugin');

        // Rolls back a plugin that never left this application, or prepares the migration dropping its tables.
        $removal = PluginRemoval::start($app, TermsInstaller::LABEL, TermsInstaller::PACKAGE);

        Composer::allowContribRecipes($app);

        foreach (finder()->files()->in(\dirname(__DIR__, 2) . '/resources/terms') as $file) {
            fs()->remove($app->directory() . '/' . $file->getRelativePathname());
        }

        $bundles = $app->directory() . '/config/bundles.php';
        $content = fs()->readFile($bundles);
        $replaced = preg_replace(\sprintf('/^\s*%s::class\s*=>.*\R/m', preg_quote(TermsInstaller::BUNDLE, '/')), '', $content);

        if (null !== $replaced && $replaced !== $content) {
            fs()->dumpFile($bundles, $replaced);
        }

        // The images uploaded in the terms contents (public/media/terms) stay, like the product images.
        Docker::run($app, 'composer remove ' . TermsInstaller::PACKAGE);
        Symfony::cacheClear($app);
        $removal->finish($app);
    }
}
