<?php

declare(strict_types=1);

namespace OpenColibri\Starter\Plugins\Installer;

use OpenColibri\Starter\Core\App;
use OpenColibri\Starter\Core\Util\Assets;
use OpenColibri\Starter\Core\Util\Composer;
use OpenColibri\Starter\Core\Util\Database;
use OpenColibri\Starter\Core\Util\Docker;
use OpenColibri\Starter\Core\Util\Javascript;
use OpenColibri\Starter\Core\Util\Symfony;

use function Castor\fs;
use function Castor\io;

final readonly class RefundInstaller implements GroupedPluginInstallerInterface, LicensedPluginInstallerInterface
{
    public const string PACKAGE = 'sylius/refund-plugin';

    public const string LABEL = 'Refund';

    public const string MIGRATIONS = 'Sylius\\RefundPlugin\\Migrations';

    /**
     * The configuration of the PDF generation bundle the plugin requires, for its credit memos: Sylius-Standard ships
     * it (dompdf, which it requires), not its recipe.
     */
    public const string PDF_CONFIG = 'config/packages/sylius_pdf_generation.yaml';

    /** The admin assets of the plugin, which Sylius-Standard imports in the admin entrypoint. */
    public const string ADMIN_ENTRYPOINT = '@vendor/sylius/refund-plugin/assets/admin/entrypoint';

    public function name(): string
    {
        return 'refund';
    }

    public function description(): string
    {
        return 'Basic refunds functionality for Sylius, by Sylius';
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
        return self::ORDERS;
    }

    public function __invoke(App $app): void
    {
        io()->title('Adding Refund Plugin');

        Composer::allowContribRecipes($app);
        // Its contrib recipe imports its config and routes. The PDF generation bundle defaults to wkhtmltopdf, which the
        // application lacks: clear the cache once its configuration is there.
        Docker::run($app, \sprintf('composer require %s --no-scripts', self::PACKAGE));

        if (!is_file($app->directory() . '/' . self::PDF_CONFIG)) {
            fs()->copy(\dirname(__DIR__, 2) . '/resources/refund/' . self::PDF_CONFIG, $app->directory() . '/' . self::PDF_CONFIG);
        }

        Symfony::cacheClear($app);
        Database::migrate($app);

        // Sylius-Standard imports its admin assets (the refund form), but not an application it was removed from.
        if (!self::importsAdminAssets($app)) {
            Javascript::addImport($app, 'assets/admin/entrypoint.js', self::ADMIN_ENTRYPOINT);
            Assets::build($app);
        }
    }

    private static function importsAdminAssets(App $app): bool
    {
        $entrypoint = $app->directory() . '/assets/admin/entrypoint.js';

        return !is_file($entrypoint) || str_contains(fs()->readFile($entrypoint), '@vendor/sylius/refund-plugin/assets');
    }
}
