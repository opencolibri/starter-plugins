<?php

declare(strict_types=1);

namespace OpenColibri\Starter\Plugins\Installer;

/**
 * A plugin installer that tells the license of the plugin, displayed next to it in the plugin lists, so nobody installs
 * a plugin whose license does not fit the shop (a source-available one restricting production use, say).
 */
interface LicensedPluginInstallerInterface extends PluginInstallerInterface
{
    /**
     * The SPDX identifier of the license of the plugin (MIT, BUSL-1.1...), or null when unknown.
     */
    public function license(): ?string;
}
