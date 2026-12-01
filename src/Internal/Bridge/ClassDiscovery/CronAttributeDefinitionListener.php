<?php

declare(strict_types=1);

namespace Wolfcharaa\Cron\Internal\Bridge\ClassDiscovery;

use Wolfcharaa\ClassDiscovery\ClassAttributeTarget;
use Wolfcharaa\ClassDiscovery\DiscoveredClass;
use Wolfcharaa\ClassDiscovery\DiscoveryListener;
use Wolfcharaa\ClassDiscovery\MatchCollection;
use Wolfcharaa\Cron\Attribute\CronTask;
use Wolfcharaa\Cron\Attribute\SymfonyTask;
use Wolfcharaa\Cron\Configuration\CronProfileMap;
use Wolfcharaa\Cron\Configuration\CronTaskDefinition;
use Wolfcharaa\Cron\Exception\InvalidCronConfiguration;

/** @internal */
#[ClassAttributeTarget(CronTask::class)]
#[ClassAttributeTarget(SymfonyTask::class)]
final class CronAttributeDefinitionListener implements DiscoveryListener
{
    /** @var list<CronTaskDefinition> */
    private array $definitions = [];

    private ?CronProfileMap $profileMap = null;

    public function listen(DiscoveredClass $class, MatchCollection $matches): void
    {
        if ($this->profileMap instanceof CronProfileMap) {
            throw new \LogicException('Cron attribute definitions are already finalized.');
        }
        if (!$class->reflection->isInstantiable()) {
            throw InvalidCronConfiguration::at(
                '<class-discovery>',
                '$.classes.' . $class->name(),
                'attributed cron services must be instantiable.',
            );
        }

        foreach ($matches->classAttributes() as $match) {
            $attribute = $match->attribute->newInstance();
            if (!$attribute instanceof CronTask && !$attribute instanceof SymfonyTask) {
                throw new \LogicException('Unexpected Cron class-attribute match: ' . $attribute::class);
            }

            $this->definitions[] = $attribute->toDefinition($class->name());
        }
    }

    public function finalize(): void
    {
        if ($this->profileMap instanceof CronProfileMap) {
            throw new \LogicException('Cron attribute definitions are already finalized.');
        }

        $this->profileMap = new CronProfileMap($this->definitions);
    }

    public function profileMap(): CronProfileMap
    {
        return $this->profileMap
            ?? throw new \LogicException('Cron attribute definitions are not finalized.');
    }
}
