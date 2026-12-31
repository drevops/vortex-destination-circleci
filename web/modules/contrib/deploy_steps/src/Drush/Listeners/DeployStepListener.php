<?php

declare(strict_types=1);

namespace Drupal\deploy_steps\Drush\Listeners;

use Drupal\deploy_steps\ConsoleDeployHookTrait;
use Drupal\deploy_steps\DeployStepRunner;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Runs deploy step plugins around a Symfony Console `drush deploy:hook`.
 *
 * Drush 14 implements `deploy:hook` as a Console command, which annotated
 * command hooks do not reach. This listener runs the phases from the Console
 * command and terminate events instead. An annotated `deploy:hook` is skipped,
 * since DeployStepCommands already hooks it.
 *
 * The `drush` entry point dispatches these events through its own dispatcher.
 * \Drupal\deploy_steps\EventSubscriber\DeployStepSubscriber covers `dr`.
 */
#[AsEventListener(method: 'runPreDeploySteps')]
#[AsEventListener(method: 'runPostDeploySteps')]
final readonly class DeployStepListener {

  use ConsoleDeployHookTrait;

  /**
   * Constructs a DeployStepListener object.
   *
   * @param \Drupal\deploy_steps\DeployStepRunner $deployStepRunner
   *   The deploy step runner.
   */
  public function __construct(
    protected DeployStepRunner $deployStepRunner,
  ) {}

  /**
   * Creates an instance of the listener.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   *
   * @return self
   *   The listener instance.
   */
  public static function create(ContainerInterface $container): self {
    return new self($container->get(DeployStepRunner::class));
  }

  /**
   * {@inheritdoc}
   */
  protected function runner(): DeployStepRunner {
    return $this->deployStepRunner;
  }

}
