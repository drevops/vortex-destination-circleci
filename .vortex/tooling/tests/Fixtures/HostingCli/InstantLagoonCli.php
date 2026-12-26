<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Fixtures\HostingCli;

use DrevOps\VortexTooling\HostingCli\LagoonCli;
use DrevOps\VortexTooling\Tests\Traits\FakeClockTrait;

/**
 * The Lagoon CLI with a clock that does not wait.
 */
class InstantLagoonCli extends LagoonCli {

  use FakeClockTrait;

}
