<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\HttpClient;
use Symfony\Component\Process\Process;

/**
 * Gives a customizer command a terminal that the test chooses.
 */
trait StubTerminalTrait {

  /**
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   * @param bool $hasTerminal
   *   Whether a person can answer.
   * @param bool $hasTerminalOutput
   *   Whether a person can see the questions.
   */
  public function __construct(HttpClient $http, protected bool $hasTerminal, protected bool $hasTerminalOutput = TRUE) {
    parent::__construct($http);
  }

  /**
   * {@inheritdoc}
   */
  protected function hasTerminal(): bool {
    return $this->hasTerminal;
  }

  /**
   * {@inheritdoc}
   */
  protected function hasTerminalOutput(): bool {
    return $this->hasTerminalOutput;
  }

  /**
   * {@inheritdoc}
   */
  protected function runInTerminal(array $command_line): Process {
    file_put_contents('runs.txt', 'terminal ' . implode(' ', array_slice($command_line, 2)) . "\n", FILE_APPEND);

    $process = new Process([PHP_BINARY, '-v']);
    $process->run();

    return $process;
  }

}
