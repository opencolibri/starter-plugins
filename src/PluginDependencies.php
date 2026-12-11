<?php

declare(strict_types=1);

namespace OpenColibri\Starter\Plugins;

/**
 * The plugins each plugin requires (see DependentPluginInstallerInterface): adding a plugin adds the ones it requires
 * first, and a plugin cannot be removed while a plugin that requires it stays.
 */
final readonly class PluginDependencies
{
    /**
     * @param array<string, list<string>> $requirements the plugins each plugin requires, by name
     */
    public function __construct(
        private array $requirements,
    ) {}

    /**
     * @return array<string, list<string>> the plugins each plugin requires, by name
     */
    public function all(): array
    {
        return $this->requirements;
    }

    /**
     * @return list<string> the plugins the plugin requires directly
     */
    public function requirements(string $plugin): array
    {
        return $this->requirements[$plugin] ?? [];
    }

    /**
     * The plugins with the ones they require, each required plugin before the plugins that require it, otherwise in
     * the given order.
     *
     * @param list<string> $plugins
     *
     * @return list<string>
     *
     * @throws \LogicException when a plugin requires itself, through others or not
     */
    public function withRequirements(array $plugins): array
    {
        $ordered = [];

        foreach ($plugins as $plugin) {
            $this->visit($plugin, $ordered, []);
        }

        return array_keys($ordered);
    }

    /**
     * @param list<string> $plugins
     *
     * @return list<string> the plugins withRequirements() adds to these, in the order they are installed
     */
    public function missingRequirements(array $plugins): array
    {
        return array_values(array_diff($this->withRequirements($plugins), $plugins));
    }

    /**
     * @param list<string> $among the plugins to look into, such as the installed ones
     *
     * @return list<string> the plugins among these that require the plugin, directly or through others, sorted by name
     */
    public function dependents(string $plugin, array $among): array
    {
        $dependents = array_values(array_filter(
            $among,
            fn(string $candidate): bool => $candidate !== $plugin && \in_array($plugin, $this->withRequirements([$candidate]), true),
        ));
        sort($dependents);

        return $dependents;
    }

    /**
     * The plugins in the order to remove them: each one before the plugins it requires, otherwise in the given order.
     *
     * @param list<string> $plugins
     *
     * @return list<string>
     */
    public function removalOrder(array $plugins): array
    {
        $installOrder = array_values(array_intersect($this->withRequirements($plugins), $plugins));

        return array_reverse($installOrder);
    }

    /**
     * Why the plugins cannot be removed: the plugins that stay and require one of them.
     *
     * @param list<string> $plugins   the plugins to remove
     * @param list<string> $installed the installed plugins
     *
     * @return array<string, list<string>> the plugins that stay and require it, by plugin to remove
     */
    public function blockedRemovals(array $plugins, array $installed): array
    {
        $staying = array_values(array_diff($installed, $plugins));
        $blocked = [];

        foreach ($plugins as $plugin) {
            $dependents = $this->dependents($plugin, $staying);

            if ([] !== $dependents) {
                $blocked[$plugin] = $dependents;
            }
        }

        return $blocked;
    }

    /**
     * @return list<string> what is wrong with the requirements: a plugin requiring an unknown one, or a cycle
     */
    public function errors(): array
    {
        $errors = [];

        foreach ($this->requirements as $plugin => $requirements) {
            foreach ($requirements as $requirement) {
                if (!\array_key_exists($requirement, $this->requirements)) {
                    $errors[] = \sprintf('The "%s" plugin requires the unknown "%s" plugin.', $plugin, $requirement);
                }
            }

            try {
                $this->withRequirements([$plugin]);
            } catch (\LogicException $exception) {
                $errors[] = $exception->getMessage();
            }
        }

        return array_values(array_unique($errors));
    }

    /**
     * @param array<string, true> $ordered the plugins already ordered
     * @param list<string>        $path    the plugins being visited, to detect a cycle
     */
    private function visit(string $plugin, array &$ordered, array $path): void
    {
        if (isset($ordered[$plugin])) {
            return;
        }

        if (\in_array($plugin, $path, true)) {
            throw new \LogicException(\sprintf('The plugins require each other: %s.', implode(' → ', [...\array_slice($path, (int) array_search($plugin, $path, true)), $plugin])));
        }

        foreach ($this->requirements($plugin) as $requirement) {
            $this->visit($requirement, $ordered, [...$path, $plugin]);
        }

        $ordered[$plugin] = true;
    }
}
