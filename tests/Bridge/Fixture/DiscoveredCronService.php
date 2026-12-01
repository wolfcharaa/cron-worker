<?php

declare(strict_types=1);

namespace Wolfcharaa\Cron\Tests\Bridge\Fixture;

use Wolfcharaa\Cron\Attribute\CronTask;
use Wolfcharaa\Cron\Schedule\Frequency\EveryMinutes;

#[CronTask(new EveryMinutes(10), profiles: 'stage', name: 'explicit-root-heartbeat')]
final class DiscoveredCronService {}
