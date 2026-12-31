<?php

declare(strict_types=1);

namespace Drupal\deploy_steps\EventSubscriber;

use Drupal\Core\DrupalKernelInterface;
use Drupal\deploy_steps\ConsoleDeployHookTrait;
use Drupal\deploy_steps\DeployStepRunner;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Runs deploy step plugins around every `dr deploy:hook`.
 *
 * Drush 15 adds its commands to `dr`, the command line of Drupal core, which
 * dispatches Console events through the Drupal event dispatcher.
 */
final readonly class DeployStepSubscriber implements EventSubscriberInterface {

  use ConsoleDeployHookTrait;

  /**
   * Constructs a DeployStepSubscriber object.
   *
   * @param \Drupal\Core\DrupalKernelInterface $kernel
   *   The Drupal kernel.
   */
  public function __construct(
    protected DrupalKernelInterface $kernel,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ConsoleEvents::COMMAND => 'runPreDeploySteps',
      ConsoleEvents::TERMINATE => 'runPostDeploySteps',
    ];
  }

  /**
   * {@inheritdoc}
   */
  protected function runner(): DeployStepRunner {
    // `deploy:hook` rebuilds the container before the terminate event. An
    // injected runner would miss the steps of a module that a deploy hook
    // installed.
    return $this->kernel->getContainer()->get(DeployStepRunner::class);
  }

}
