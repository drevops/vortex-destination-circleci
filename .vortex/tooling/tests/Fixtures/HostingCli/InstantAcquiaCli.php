<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Fixtures\HostingCli;

use DrevOps\VortexTooling\HostingCli\AcquiaCli;
use DrevOps\VortexTooling\Tests\Traits\FakeClockTrait;

/**
 * The Acquia CLI with a clock that does not wait.
 */
class InstantAcquiaCli extends AcquiaCli {

  use FakeClockTrait;

}
