<?php

declare(strict_types=1);

namespace Drupal\deploy_steps;

use Consolidation\AnnotatedCommand\AnnotatedCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;

/**
 * Runs the deploy step phases from the Console events of `deploy:hook`.
 *
 * @internal
 */
trait ConsoleDeployHookTrait {

  /**
   * Returns the deploy step runner.
   *
   * @return \Drupal\deploy_steps\DeployStepRunner
   *   The deploy step runner.
   */
  abstract protected function runner(): DeployStepRunner;

  /**
   * Runs PRE-phase plugins before a Console `deploy:hook` command.
   *
   * @param \Symfony\Component\Console\Event\ConsoleCommandEvent $event
   *   The event dispatched before the command runs.
   */
  public function runPreDeploySteps(ConsoleCommandEvent $event): void {
    if (!$this->isConsoleDeployHook($event->getCommand())) {
      return;
    }

    $this->runner()->run(DeployStepInterface::PHASE_PRE);
  }

  /**
   * Runs POST-phase plugins after a Console `deploy:hook` command succeeds.
   *
   * @param \Symfony\Component\Console\Event\ConsoleTerminateEvent $event
   *   The event dispatched after the command runs.
   */
  public function runPostDeploySteps(ConsoleTerminateEvent $event): void {
    // Post-phase steps assume the deploy hooks completed, so a failed or
    // interrupted `deploy:hook` skips them. The exit code of an interrupted
    // command can be 0.
    if ($event->getExitCode() !== Command::SUCCESS || $event->getInterruptingSignal() !== NULL || !$this->isConsoleDeployHook($event->getCommand())) {
      return;
    }

    $this->runner()->run(DeployStepInterface::PHASE_POST);
  }

  /**
   * Checks whether a command is `deploy:hook` implemented as a Console command.
   *
   * @param \Symfony\Component\Console\Command\Command|null $command
   *   The command, or NULL when the event carries none.
   *
   * @return bool
   *   TRUE for a Console `deploy:hook` command, FALSE otherwise.
   */
  protected function isConsoleDeployHook(?Command $command): bool {
    return $command instanceof Command && !$command instanceof AnnotatedCommand && $command->getName() === 'deploy:hook';
  }

}
