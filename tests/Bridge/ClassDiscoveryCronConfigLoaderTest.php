<?php

declare(strict_types=1);

namespace Wolfcharaa\Cron\Tests\Bridge;

use Testo\Assert;
use Testo\Expect;
use Testo\Test;
use Wolfcharaa\ClassDiscovery\ClassAttributeMatch;
use Wolfcharaa\ClassDiscovery\ClassAttributeTarget;
use Wolfcharaa\ClassDiscovery\DiscoveredClass;
use Wolfcharaa\ClassDiscovery\DiscoveryFailed;
use Wolfcharaa\ClassDiscovery\DiscoverySource;
use Wolfcharaa\ClassDiscovery\ExplicitRootSource;
use Wolfcharaa\ClassDiscovery\MatchCollection;
use Wolfcharaa\ClassDiscovery\SourceCollector;
use Wolfcharaa\Cron\Attribute\CronTask;
use Wolfcharaa\Cron\Bridge\ClassDiscovery\ClassDiscoveryCronConfigLoader;
use Wolfcharaa\Cron\Configuration\CronTaskDefinition;
use Wolfcharaa\Cron\Configuration\Loader\AttributeCronConfigLoader;
use Wolfcharaa\Cron\Discovery\ClassListProvider;
use Wolfcharaa\Cron\Exception\InvalidCronConfiguration;
use Wolfcharaa\Cron\Internal\Bridge\ClassDiscovery\CronAttributeDefinitionListener;
use Wolfcharaa\Cron\Schedule\Frequency\EveryMinutes;

#[Test]
final class ClassDiscoveryCronConfigLoaderTest
{
    public function preservesLegacyAttributeLoaderDefinitionsAndRepeatedAttributes(): void
    {
        $classes = [RepeatedCronService::class, UnrelatedService::class];
        $expected = $this->signatures(
            (new AttributeCronConfigLoader(new ClassListProvider($classes)))->load()->definitions(),
        );

        $actual = $this->signatures(
            (new ClassDiscoveryCronConfigLoader(new TestDiscoverySource($classes)))->load()->definitions(),
        );

        Assert::same($actual, $expected);
        Assert::same(array_column($actual, 'name'), ['heartbeat-fast', 'heartbeat-slow']);
    }

    public function returnsAnEmptyImmutableMapWhenNothingMatches(): void
    {
        $map = (new ClassDiscoveryCronConfigLoader(
            new TestDiscoverySource([UnrelatedService::class]),
        ))->load();

        Assert::same($map->definitions(), []);
        Assert::same($map->profiles(), []);
    }

    public function loadsAnAttributedServiceFromAnExplicitRoot(): void
    {
        $map = (new ClassDiscoveryCronConfigLoader(
            new ExplicitRootSource([__DIR__ . '/Fixture']),
        ))->load();
        $definition = $map->forProfile('stage')[0]
            ?? throw new \LogicException('The explicit-root Cron definition is missing.');

        Assert::same($definition->name, 'explicit-root-heartbeat');
        Assert::same($definition->expression->toString(), '*/10 * * * *');
    }

    public function preservesAProtectedDiscoveryFailureWithoutLeakingItsMessage(): void
    {
        $sourceFailure = new \RuntimeException('private source failure details');

        try {
            (new ClassDiscoveryCronConfigLoader(
                new TestDiscoverySource([RepeatedCronService::class], $sourceFailure),
            ))->load();

            throw new \LogicException('A failing Class Discovery source unexpectedly loaded Cron configuration.');
        } catch (InvalidCronConfiguration $failure) {
            Assert::true(!str_contains($failure->getMessage(), $sourceFailure->getMessage()));
            Assert::true(str_contains($failure->getMessage(), 'CD010'));
            Assert::instanceOf($failure->getPrevious(), DiscoveryFailed::class);
            Assert::same($failure->getPrevious()->getPrevious(), $sourceFailure);
        }
    }

    public function rejectsAttributedNonInstantiableClassesThroughTheCronFailureContract(): void
    {
        try {
            (new ClassDiscoveryCronConfigLoader(
                new TestDiscoverySource([AbstractCronService::class]),
            ))->load();

            throw new \LogicException('An abstract attributed Cron service unexpectedly loaded.');
        } catch (InvalidCronConfiguration $failure) {
            Assert::true(str_contains($failure->getMessage(), 'CD040'));
            Assert::instanceOf($failure->getPrevious(), DiscoveryFailed::class);
            Assert::instanceOf($failure->getPrevious()->getPrevious(), InvalidCronConfiguration::class);
        }
    }

    public function candidateListenerRejectsReadingBeforeFinalization(): void
    {
        $listener = new CronAttributeDefinitionListener();

        Expect::exception(\LogicException::class)
            ->withMessage('Cron attribute definitions are not finalized.');

        $listener->profileMap();
    }

    public function candidateListenerRejectsDeliveryAfterFinalization(): void
    {
        $listener = new CronAttributeDefinitionListener();
        $listener->finalize();

        Expect::exception(\LogicException::class)
            ->withMessage('Cron attribute definitions are already finalized.');

        $listener->listen(
            $this->discovered(UnexpectedCronService::class),
            $this->unexpectedMatch(),
        );
    }

    public function candidateListenerRejectsRepeatedFinalization(): void
    {
        $listener = new CronAttributeDefinitionListener();
        $listener->finalize();

        Expect::exception(\LogicException::class)
            ->withMessage('Cron attribute definitions are already finalized.');

        $listener->finalize();
    }

    public function candidateListenerRejectsUnexpectedAttributeMatch(): void
    {
        $listener = new CronAttributeDefinitionListener();

        Expect::exception(\LogicException::class)
            ->withMessage('Unexpected Cron class-attribute match: ' . UnexpectedCronAttribute::class);

        $listener->listen(
            $this->discovered(UnexpectedCronService::class),
            $this->unexpectedMatch(),
        );
    }

    /**
     * @param list<CronTaskDefinition> $definitions
     * @return list<array{name: string, expression: string, profiles: list<string>, task: string}>
     */
    private function signatures(array $definitions): array
    {
        return array_map(
            static fn(CronTaskDefinition $definition): array => [
                'name' => $definition->name,
                'expression' => $definition->expression->toString(),
                'profiles' => array_map(
                    static fn($profile): string => $profile->name,
                    $definition->profiles,
                ),
                'task' => $definition->task::class,
            ],
            $definitions,
        );
    }

    private function unexpectedMatch(): MatchCollection
    {
        $attribute = (new \ReflectionClass(UnexpectedCronService::class))
            ->getAttributes(UnexpectedCronAttribute::class)[0]
            ?? throw new \LogicException('The unexpected Cron test attribute is missing.');

        return new MatchCollection([
            new ClassAttributeMatch(new ClassAttributeTarget(CronTask::class), $attribute),
        ]);
    }

    /** @param class-string<object> $class */
    private function discovered(string $class): DiscoveredClass
    {
        return new DiscoveredClass(new \ReflectionClass($class), __FILE__);
    }
}

#[CronTask(new EveryMinutes(5), profiles: 'prod', name: 'heartbeat-fast')]
#[CronTask(new EveryMinutes(15), profiles: ['dev', 'prod'], name: 'heartbeat-slow')]
final class RepeatedCronService {}

final class UnrelatedService {}

#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class UnexpectedCronAttribute {}

#[UnexpectedCronAttribute]
final class UnexpectedCronService {}

#[CronTask(new EveryMinutes(5), name: 'abstract-heartbeat')]
abstract class AbstractCronService {}

final readonly class TestDiscoverySource implements DiscoverySource
{
    /** @param list<class-string> $classes */
    public function __construct(
        private array $classes,
        private ?\Throwable $failure = null,
    ) {}

    public function collect(SourceCollector $collector): void
    {
        if ($this->failure instanceof \Throwable) {
            throw $this->failure;
        }
        foreach ($this->classes as $class) {
            $collector->autoload($class);
        }
    }
}
