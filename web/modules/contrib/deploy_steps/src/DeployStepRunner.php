<?php

declare(strict_types=1);

namespace Drupal\deploy_steps;

use Psr\Log\LoggerInterface;

/**
 * Runs deploy step plugins.
 */
class DeployStepRunner {

  /**
   * Constructs a DeployStepRunner object.
   *
   * @param \Drupal\deploy_steps\DeployStepManager $manager
   *   The deploy step plugin manager.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger.
   */
  public function __construct(
    protected readonly DeployStepManager $manager,
    protected readonly LoggerInterface $logger,
  ) {}

  /**
   * Runs the deploy steps for one phase, or for all phases.
   *
   * The pre phase also logs a warning for each step with an invalid phase.
   *
   * @param string|null $phase
   *   A single phase (DeployStepInterface::PHASE_PRE or ::PHASE_POST), or NULL
   *   to run every phase in order (pre, then post).
   */
  public function run(?string $phase = NULL): void {
    $phases = $phase !== NULL ? [$phase] : DeployStepManager::PHASES;

    foreach ($phases as $current_phase) {
      $this->runPhase($current_phase);
    }
  }

  /**
   * Runs the deploy steps of a phase that do not skip, in weight order.
   *
   * @param string $phase
   *   The phase to run.
   */
  protected function runPhase(string $phase): void {
    // Each deploy runs the pre phase, but a failed deploy hook skips the post
    // phase.
    if ($phase === DeployStepInterface::PHASE_PRE) {
      $this->warnInvalidPhases();
    }

    foreach ($this->manager->getSortedSteps($phase) as $step) {
      $skip_reason = $step->skip();

      if ($skip_reason !== NULL) {
        $this->logger->notice('Skipped deploy step "@label": @reason', [
          '@label' => $step->label(),
          '@reason' => $skip_reason,
        ]);

        continue;
      }

      $this->logger->notice('Running deploy step "@label".', ['@label' => $step->label()]);
      $step->run();
    }
  }

  /**
   * Logs a warning for each step that has an invalid phase.
   *
   * The warning has the plugin ID instead of the label, because reading a label
   * can fail and would then stop the deploy.
   */
  protected function warnInvalidPhases(): void {
    foreach ($this->manager->getInvalidPhases() as $id => $phase) {
      $this->logger->warning('Deploy step "@id" does not run, because its phase "@phase" is invalid. Valid phases: @valid_phases.', [
        '@id' => $id,
        '@phase' => $phase,
        '@valid_phases' => implode(', ', DeployStepManager::PHASES),
      ]);
    }
  }

}
