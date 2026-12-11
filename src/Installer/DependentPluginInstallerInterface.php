<?php

declare(strict_types=1);

namespace OpenColibri\Starter\Plugins\Installer;

/**
 * A plugin installer whose plugin needs other plugins: sylius:plugin:add installs them first, when they are missing,
 * and sylius:plugin:remove refuses to remove them while this plugin stays (see PluginDependencies).
 */
interface DependentPluginInstallerInterface extends PluginInstallerInterface
{
    /**
     * @return list<string> the names of the plugins this plugin requires, such as "pickup_point"
     */
    public function requires(): array;
}
