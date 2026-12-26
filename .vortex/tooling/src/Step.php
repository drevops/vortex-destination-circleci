<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Named part of a command.
 */
class Step {

  /**
   * Constructs a step.
   *
   * @param string $name
   *   The name, unique in its command.
   * @param string $description
   *   What the step does.
   * @param \Closure $run
   *   The work. It throws an exception to fail the step.
   * @param string $changes
   *   What the step changes, such as 'the database'. Empty if nothing.
   * @param bool $independent
   *   Whether the later steps run even if this one fails.
   * @param \DrevOps\VortexTooling\Contract|null $contract
   *   What the step is given and what must be true after it.
   */
  public function __construct(
    public readonly string $name,
    public readonly string $description,
    public readonly \Closure $run,
    public readonly string $changes = '',
    public readonly bool $independent = FALSE,
    public readonly ?Contract $contract = NULL,
  ) {}

}
