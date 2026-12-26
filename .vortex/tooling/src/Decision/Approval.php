<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Decision;

use AlexSkrypnyk\Prompty\Prompty;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Waits for the approval that a decision needs.
 */
class Approval {

  /**
   * Constructs the approval.
   *
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The command output.
   * @param bool $hasTerminal
   *   Whether a person can answer.
   * @param bool $isApproved
   *   Whether '--yes' was given.
   * @param int $delay
   *   Seconds to wait before a corrected command runs.
   */
  public function __construct(
    protected OutputInterface $output,
    protected bool $hasTerminal,
    protected bool $isApproved,
    protected int $delay,
  ) {}

  /**
   * Asks for the approval of a level.
   *
   * @param \DrevOps\VortexTooling\Decision\Level $level
   *   The level.
   * @param string $environment
   *   The real name of the environment that is changed. Only 'Strict' uses it.
   *
   * @return string|null
   *   Why the command must not run, or NULL if it may.
   */
  public function request(Level $level, string $environment = ''): ?string {
    return match ($level) {
      Level::None => NULL,
      Level::Timeout => $this->requestTimeout(),
      Level::Confirm => $this->requestConfirm(),
      Level::Strict => $this->requestStrict($environment),
    };
  }

  /**
   * Waits, so that a person can stop a corrected command.
   */
  protected function requestTimeout(): null {
    if ($this->delay > 0) {
      $this->output->writeln(sprintf('Running in %d %s. Press Ctrl+C to stop.', $this->delay, $this->delay === 1 ? 'second' : 'seconds'));
      $this->wait($this->delay);
    }

    return NULL;
  }

  /**
   * Asks yes or no.
   *
   * @return string|null
   *   Why the command must not run, or NULL if it may.
   */
  protected function requestConfirm(): ?string {
    if ($this->isApproved || !$this->hasTerminal) {
      return NULL;
    }

    $this->configurePrompts();

    return Prompty::confirm('Continue?', default: FALSE) === TRUE ? NULL : 'Cancelled. Nothing was changed.';
  }

  /**
   * Asks a person to type the environment's name.
   *
   * @param string $environment
   *   The real name of the environment.
   *
   * @return string|null
   *   Why the command must not run, or NULL if it may.
   */
  protected function requestStrict(string $environment): ?string {
    if ($environment === '') {
      throw new \LogicException('A strict approval needs the name of the environment.');
    }

    if ($this->isApproved || !$this->hasTerminal) {
      return sprintf('A person has to approve this by typing "%s" in a terminal, and without --yes.', $environment);
    }

    $this->configurePrompts();

    $answer = Prompty::text(
      sprintf('Type "%s" to continue', $environment),
      transform: trim(...),
      validate: static fn(string $answer): ?string => $answer === $environment ? NULL : sprintf('Type "%s", or press Ctrl+C to stop.', $environment),
    );

    return $answer === $environment ? NULL : 'Cancelled. Nothing was changed.';
  }

  /**
   * Draws the questions on the command output.
   */
  protected function configurePrompts(): void {
    Prompty::configure(
      ansi: $this->output->isDecorated(),
      output: fn(string $chunk) => $this->output->write($chunk, FALSE, OutputInterface::OUTPUT_RAW),
      interactive: TRUE,
    );
  }

  /**
   * Waits for a number of seconds.
   *
   * @param int $seconds
   *   The number of seconds.
   */
  protected function wait(int $seconds): void {
    sleep($seconds);
  }

}
