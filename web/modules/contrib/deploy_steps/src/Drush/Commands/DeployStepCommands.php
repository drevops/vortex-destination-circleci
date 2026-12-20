<?php

declare(strict_types=1);

namespace Drupal\deploy_steps\Drush\Commands;

use Consolidation\AnnotatedCommand\CommandData;
use Consolidation\AnnotatedCommand\ExitCodeInterface;
use Consolidation\AnnotatedCommand\Hooks\HookManager;
use Drupal\deploy_steps\DeployStepInterface;
use Drupal\deploy_steps\DeployStepRunner;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Runs deploy step plugins around every `drush deploy:hook`.
 *
 * Run-once hooks (hook_update_N(), hook_post_update_NAME(), hook_deploy_NAME())
 * never run twice, so they cannot express "run on every deploy". deploy_steps
 * owns the single pair of pre/post command hooks on `deploy:hook`. The
 * pre-phase runs before the `deploy:hook` body and the post-phase after it
 * succeeds.
 *
 * These hooks reach `deploy:hook` only while it is an annotated command.
 * Drush 14 implements it as a Symfony Console command, which
 * \Drupal\deploy_steps\Drush\Listeners\DeployStepListener covers instead.
 */
final class DeployStepCommands extends DrushCommands {

  /**
   * Constructs a DeployStepCommands object.
   *
   * @param \Drupal\deploy_steps\DeployStepRunner $deployStepRunner
   *   The deploy step runner.
   */
  public function __construct(
    protected readonly DeployStepRunner $deployStepRunner,
  ) {
    parent::__construct();
  }

  /**
   * Creates an instance of the command handler.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   *
   * @return self
   *   The command handler instance.
   */
  public static function create(ContainerInterface $container): self {
    return new self($container->get(DeployStepRunner::class));
  }

  /**
   * Runs PRE-phase plugins before every `drush deploy:hook`.
   *
   * @param \Consolidation\AnnotatedCommand\CommandData $command_data
   *   The command data.
   *
   * @SuppressWarnings("PHPMD.UnusedFormalParameter")
   */
  #[CLI\Hook(type: HookManager::PRE_COMMAND_HOOK, target: 'deploy:hook')]
  public function runPreDeploySteps(CommandData $command_data): void {
    $this->deployStepRunner->run(DeployStepInterface::PHASE_PRE);
  }

  /**
   * Runs POST-phase plugins after a `drush deploy:hook` succeeds.
   *
   * @param mixed $result
   *   The result returned by the `deploy:hook` command.
   * @param \Consolidation\AnnotatedCommand\CommandData $command_data
   *   The command data.
   *
   * @SuppressWarnings("PHPMD.UnusedFormalParameter")
   */
  #[CLI\Hook(type: HookManager::POST_COMMAND_HOOK, target: 'deploy:hook')]
  public function runPostDeploySteps(mixed $result, CommandData $command_data): void {
    // Post-command hooks run even when `deploy:hook` returns a non-zero exit
    // code. Post-phase steps assume the deploy hooks completed, so a failure
    // skips them.
    if ($this->isFailure($result)) {
      return;
    }

    $this->deployStepRunner->run(DeployStepInterface::PHASE_POST);
  }

  /**
   * Checks whether a command result reports a non-zero exit code.
   *
   * @param mixed $result
   *   The result returned by an annotated command.
   *
   * @return bool
   *   TRUE when the result carries a non-zero exit code, FALSE otherwise.
   */
  protected function isFailure(mixed $result): bool {
    if ($result instanceof ExitCodeInterface) {
      return $result->getExitCode() !== 0;
    }

    return is_int($result) && $result !== 0;
  }

}
