<?php

declare(strict_types=1);

namespace Wolfcharaa\Cron\Bridge\ClassDiscovery;

use Wolfcharaa\ClassDiscovery\DiscoveryEngine;
use Wolfcharaa\ClassDiscovery\DiscoveryFailed;
use Wolfcharaa\ClassDiscovery\DiscoverySource;
use Wolfcharaa\Cron\Configuration\CronProfileMap;
use Wolfcharaa\Cron\Configuration\Loader\CronConfigLoaderInterface;
use Wolfcharaa\Cron\Exception\InvalidCronConfiguration;
use Wolfcharaa\Cron\Internal\Bridge\ClassDiscovery\CronAttributeDefinitionListener;

/** Loads built-in Cron attributes from one explicit Class Discovery source. */
final readonly class ClassDiscoveryCronConfigLoader implements CronConfigLoaderInterface
{
    public function __construct(private DiscoverySource $source) {}

    public function load(): CronProfileMap
    {
        $listener = new CronAttributeDefinitionListener();

        try {
            (new DiscoveryEngine())->run([$this->source], [$listener]);
        } catch (DiscoveryFailed $failure) {
            $diagnostic = $failure->diagnostics()[0];

            throw InvalidCronConfiguration::at(
                '<class-discovery>',
                '$.discovery',
                \sprintf(
                    'Class Discovery stopped with code %s during %s; inspect the protected previous cause.',
                    $diagnostic->code,
                    $diagnostic->phase->value,
                ),
                $failure,
            );
        }

        return $listener->profileMap();
    }
}
