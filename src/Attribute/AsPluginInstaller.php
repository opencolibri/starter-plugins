<?php

declare(strict_types=1);

namespace OpenColibri\Starter\Plugins\Attribute;

#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_FUNCTION)]
class AsPluginInstaller
{
    public function __construct(
        public string $name,
        public ?string $description = null,
        /** The Composer package the plugin requires, to tell from composer.json whether it is installed (dev-kit). */
        public ?string $package = null,
        /** The category of the plugin (GroupedPluginInstallerInterface constants, see PluginCategory), such as PAYMENT for a payment gateway. */
        public ?string $group = null,
        /** The SPDX identifier of the license of the plugin (MIT, BUSL-1.1...), displayed next to it in the plugin lists. */
        public ?string $license = null,
        /** @var list<string> the plugins this plugin requires (see DependentPluginInstallerInterface), installed first */
        public array $requires = [],
    ) {}
}
