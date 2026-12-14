<?php

declare(strict_types=1);

namespace OpenColibri\Starter\Plugins\Tests\Unit\Installer;

use Castor\Container;
use OpenColibri\Starter\Core\App;
use OpenColibri\Starter\Plugins\Installer\MediaInstaller;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

#[CoversClass(MediaInstaller::class)]
final class MediaInstallerTest extends TestCase
{
    private string $root;

    private Filesystem $filesystem;

    private App $app;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/castor-media-installer-' . uniqid('', true);
        $this->filesystem = new Filesystem();
        $this->filesystem->mkdir($this->root);
        $this->app = new App('app', $this->root);

        $container = (new \ReflectionClass(Container::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(Container::class, 'fs'))->setValue($container, $this->filesystem);
        Container::set($container);
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove($this->root);
    }

    public function testItCreatesTheMenuListenerInTheSyliusStandardLayout(): void
    {
        $this->filesystem->dumpFile($this->root . '/composer.json', '{"autoload": {"psr-4": {"App\\\\": "src/"}}}');

        $this->createMediaLibraryMenu();

        $listener = (string) file_get_contents($this->root . '/src/Menu/Admin/MediaLibraryMenuListener.php');
        static::assertStringContainsString('namespace App\\Menu\\Admin;', $listener);
        static::assertStringContainsString("'joli_media_sylius_admin_explore'", $listener);
    }

    public function testItCreatesTheMenuListenerNextToTheAdminMenuListenersOfTheApplication(): void
    {
        $this->filesystem->dumpFile($this->root . '/composer.json', '{"autoload": {"psr-4": {"Acme\\\\": "src/"}}}');
        $this->filesystem->dumpFile($this->root . '/src/Shared/Infrastructure/Sylius/Admin/Menu/AdminMenuListener.php', "<?php #[AsEventListener(event: 'sylius.menu.admin.main')]");

        $this->createMediaLibraryMenu();

        static::assertDirectoryDoesNotExist($this->root . '/src/Menu');
        static::assertStringContainsString(
            'namespace Acme\\Shared\\Infrastructure\\Sylius\\Admin\\Menu;',
            (string) file_get_contents($this->root . '/src/Shared/Infrastructure/Sylius/Admin/Menu/MediaLibraryMenuListener.php'),
        );
    }

    public function testItCreatesNoMenuListenerWhenTheApplicationAlreadyAddsTheLibrary(): void
    {
        $this->filesystem->dumpFile($this->root . '/src/Admin/ContentMenuListener.php', "<?php ['route' => 'joli_media_sylius_admin_explore'];");

        $this->createMediaLibraryMenu();

        static::assertSame([], glob($this->root . '/src/*/*/MediaLibraryMenuListener.php'));
        static::assertFileDoesNotExist($this->root . '/src/Admin/MediaLibraryMenuListener.php');
    }

    private function createMediaLibraryMenu(): void
    {
        (new \ReflectionMethod(MediaInstaller::class, 'createMediaLibraryMenu'))->invoke(new MediaInstaller(), $this->app);
    }
}
