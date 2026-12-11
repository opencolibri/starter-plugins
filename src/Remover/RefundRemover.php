<?php

declare(strict_types=1);

namespace OpenColibri\Starter\Plugins\Remover;

use OpenColibri\Starter\Core\App;
use OpenColibri\Starter\Core\Component\RemoverInterface;
use OpenColibri\Starter\Core\Util\Assets;
use OpenColibri\Starter\Core\Util\Composer;
use OpenColibri\Starter\Core\Util\Docker;
use OpenColibri\Starter\Core\Util\Javascript;
use OpenColibri\Starter\Core\Util\Symfony;
use OpenColibri\Starter\Plugins\Installer\RefundInstaller;
use OpenColibri\Starter\Plugins\PluginRemoval;

use function Castor\fs;
use function Castor\io;

/**
 * Sylius-Standard requires the Refund plugin, which the Adyen plugin requires: sylius:plugin:remove refuses to remove
 * it while Adyen stays (see AdyenInstaller::requires()).
 */
final readonly class RefundRemover implements RemoverInterface
{
    public function name(): string
    {
        return 'refund';
    }

    public function description(): string
    {
        return 'Remove the refunds and their credit memos, by Sylius';
    }

    public function __invoke(App $app): void
    {
        io()->title('Removing Refund plugin');

        // Rolls back a plugin that never left this application, or prepares the migration dropping its tables. Its
        // MySQL migration is not skipped on PostgreSQL, so its down() cannot run there: roll back from the mapping.
        $removal = PluginRemoval::start($app, RefundInstaller::LABEL, RefundInstaller::PACKAGE, RefundInstaller::MIGRATIONS, rollbackWithDiff: true);

        // Sylius-Standard imports its admin assets in the admin entrypoint, which Encore would no longer find.
        Javascript::removeVendorImports($app, RefundInstaller::PACKAGE);

        Composer::allowContribRecipes($app);
        // Its contrib recipe unconfigures its config and routes. Clear the cache once the configuration of the PDF
        // generation bundle is gone with it.
        Docker::run($app, \sprintf('composer remove %s --no-scripts', RefundInstaller::PACKAGE));

        // Sylius-Standard configures the PDF generation bundle, which no recipe unconfigures: drop it unless another
        // plugin (Invoicing...) keeps the bundle.
        if (!is_dir($app->directory() . '/vendor/sylius/pdf-generation-bundle')) {
            fs()->remove($app->directory() . '/' . RefundInstaller::PDF_CONFIG);
        }

        Symfony::cacheClear($app);
        Assets::build($app);
        $removal->finish($app);
    }
}
