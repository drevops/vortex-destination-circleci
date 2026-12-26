<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * What a step is given, and what must be true after it.
 */
class Contract {

  /**
   * Constructs a contract.
   *
   * @param string $ensures
   *   What must be true after the step, such as 'the site has the new config'.
   * @param \Closure $check
   *   Returns TRUE if it is true. An exception it throws also fails the step.
   * @param array<string, string|\Closure> $given
   *   Environment variables of the step's scripts, keyed by name. A closure
   *   returns a value that is known only when the step runs.
   * @param \Closure|null $replace
   *   Receives a closure that runs the script that replaces the step, and has
   *   to call it. NULL to run the script as it is.
   */
  public function __construct(
    public readonly string $ensures,
    protected \Closure $check,
    protected array $given = [],
    protected ?\Closure $replace = NULL,
  ) {}

  /**
   * Runs the script that replaces the step.
   *
   * @param \Closure $run
   *   Runs the script.
   */
  public function runReplacement(\Closure $run): void {
    $this->replace instanceof \Closure ? ($this->replace)($run) : $run();
  }

  /**
   * Checks what must be true after the step.
   *
   * @throws \RuntimeException
   *   If it is not true.
   */
  public function verify(): void {
    try {
      $passed = ($this->check)() === TRUE;
    }
    catch (\Throwable $throwable) {
      throw new \RuntimeException(sprintf('Expected after the step: %s. %s', $this->ensures, $throwable->getMessage()), 0, $throwable);
    }

    if (!$passed) {
      throw new \RuntimeException(sprintf('Expected after the step: %s.', $this->ensures));
    }
  }

  /**
   * Gets the names of the variables that the step's scripts are given.
   *
   * @return list<string>
   *   The names.
   */
  public function getGivenNames(): array {
    return array_keys($this->given);
  }

  /**
   * Gets the variables that the step's scripts are given.
   *
   * @return array<string, string>
   *   Values keyed by variable name.
   */
  public function getGiven(): array {
    return array_map(static function (string|\Closure $value): string {
      $value = $value instanceof \Closure ? $value() : $value;

      return is_scalar($value) ? (string) $value : throw new \LogicException('A value that a step is given must be a string.');
    }, $this->given);
  }

}
