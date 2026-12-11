<?php

declare(strict_types=1);

namespace OpenColibri\Starter\Plugins\Tests\Unit;

use OpenColibri\Starter\Plugins\Installer\AdyenInstaller;
use OpenColibri\Starter\Plugins\Installer\RefundInstaller;
use OpenColibri\Starter\Plugins\PluginDependencies;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PluginDependencies::class)]
final class PluginDependenciesTest extends TestCase
{
    private PluginDependencies $dependencies;

    protected function setUp(): void
    {
        $this->dependencies = new PluginDependencies([
            'pickup_point' => [],
            'mondial_relay' => ['pickup_point'],
            'relay_tracking' => ['mondial_relay'],
            'refund' => [],
            'adyen' => ['refund'],
            'cms' => [],
        ]);
    }

    public function testItPutsTheRequiredPluginsBeforeThePluginsThatRequireThem(): void
    {
        static::assertSame(['cms', 'pickup_point', 'mondial_relay'], $this->dependencies->withRequirements(['cms', 'mondial_relay']));
        static::assertSame(['pickup_point', 'mondial_relay', 'relay_tracking', 'refund', 'adyen'], $this->dependencies->withRequirements(['relay_tracking', 'adyen']));
        static::assertSame(['pickup_point', 'mondial_relay'], $this->dependencies->withRequirements(['pickup_point', 'mondial_relay', 'pickup_point']));
    }

    public function testItListsTheRequirementsMissingFromThePlugins(): void
    {
        static::assertSame(['pickup_point', 'mondial_relay'], $this->dependencies->missingRequirements(['relay_tracking']));
        static::assertSame([], $this->dependencies->missingRequirements(['pickup_point', 'mondial_relay', 'unknown']));
    }

    public function testItListsThePluginsThatRequireAPluginDirectlyOrNot(): void
    {
        static::assertSame(['mondial_relay', 'relay_tracking'], $this->dependencies->dependents('pickup_point', ['relay_tracking', 'cms', 'mondial_relay', 'pickup_point']));
        static::assertSame([], $this->dependencies->dependents('cms', ['relay_tracking', 'adyen']));
    }

    public function testItRemovesThePluginsThatRequireOthersFirst(): void
    {
        static::assertSame(['relay_tracking', 'mondial_relay', 'pickup_point'], $this->dependencies->removalOrder(['pickup_point', 'relay_tracking', 'mondial_relay']));
        static::assertSame(['cms', 'adyen'], $this->dependencies->removalOrder(['adyen', 'cms']));
    }

    public function testItBlocksTheRemovalOfAPluginAnInstalledOneRequires(): void
    {
        $installed = ['pickup_point', 'mondial_relay', 'refund', 'adyen'];

        static::assertSame(['pickup_point' => ['mondial_relay']], $this->dependencies->blockedRemovals(['pickup_point'], $installed));
        static::assertSame([], $this->dependencies->blockedRemovals(['pickup_point', 'mondial_relay'], $installed));
        static::assertSame([], $this->dependencies->blockedRemovals(['mondial_relay'], $installed));
        static::assertSame(['refund' => ['adyen']], $this->dependencies->blockedRemovals(['refund', 'pickup_point', 'mondial_relay'], $installed));
    }

    public function testItReportsACycleAndAnUnknownRequirement(): void
    {
        $dependencies = new PluginDependencies([
            'a' => ['b'],
            'b' => ['c'],
            'c' => ['a'],
            'd' => ['missing'],
        ]);

        static::assertSame([
            'The plugins require each other: a → b → c → a.',
            'The plugins require each other: b → c → a → b.',
            'The plugins require each other: c → a → b → c.',
            'The "d" plugin requires the unknown "missing" plugin.',
        ], $dependencies->errors());

        $this->expectException(\LogicException::class);
        $dependencies->withRequirements(['a']);
    }

    public function testTheBuiltinRequirementsAreValid(): void
    {
        $adyen = new AdyenInstaller();
        $refund = new RefundInstaller();
        $dependencies = new PluginDependencies([$adyen->name() => $adyen->requires(), $refund->name() => []]);

        static::assertSame([], $dependencies->errors());
        static::assertSame(['refund', 'adyen'], $dependencies->withRequirements(['adyen']));
    }
}
