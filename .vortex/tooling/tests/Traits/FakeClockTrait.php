<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Traits;

/**
 * Replaces the clock of a hosting CLI, so that waiting takes no time.
 */
trait FakeClockTrait {

  /**
   * Seconds of each wait.
   *
   * @var list<int>
   */
  public array $waits = [];

  /**
   * {@inheritdoc}
   */
  protected function getTime(): float {
    return (float) array_sum($this->waits);
  }

  /**
   * {@inheritdoc}
   */
  protected function sleep(int $seconds): void {
    $this->waits[] = $seconds;
  }

}
