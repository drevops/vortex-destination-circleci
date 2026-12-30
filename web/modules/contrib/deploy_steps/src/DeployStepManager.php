<?php

declare(strict_types=1);

namespace Drupal\deploy_steps;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;
use Drupal\deploy_steps\Attribute\DeployStep;

/**
 * Plugin manager for deploy step plugins.
 *
 * Discovers DeployStep plugins from `Plugin/DeployStep/` in every enabled
 * module. Discovery is keyed on the live enabled-module list, so a module
 * contributes steps without registering its own Drush hook. Only deploy_steps
 * is wired into Drush.
 */
class DeployStepManager extends DefaultPluginManager {

  /**
   * The valid phases, in run order.
   */
  public const array PHASES = [DeployStepInterface::PHASE_PRE, DeployStepInterface::PHASE_POST];

  /**
   * Constructs a DeployStepManager object.
   *
   * @param \Traversable<string, string> $namespaces
   *   An object that implements \Traversable which contains the root paths
   *   keyed by the corresponding namespace to look for plugin implementations.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache_backend
   *   Cache backend instance to use.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $module_handler
   *   The module handler.
   */
  public function __construct(\Traversable $namespaces, CacheBackendInterface $cache_backend, ModuleHandlerInterface $module_handler) {
    parent::__construct('Plugin/DeployStep', $namespaces, $module_handler, DeployStepInterface::class, DeployStep::class);

    $this->setCacheBackend($cache_backend, 'deploy_step_plugins', ['deploy_step_plugins']);
    $this->alterInfo('deploy_step_info');
  }

  /**
   * Returns deploy step instances for a phase, ordered by ascending weight.
   *
   * A step that inherits ::getPhase() from DeployStepBase is created only for
   * the phase of its definition. A step with its own ::getPhase() is created in
   * both phases, because only the instance can return its phase.
   *
   * Steps are ordered by ::getWeight(). Steps of equal weight keep the order of
   * their definitions.
   *
   * @param string $phase
   *   The phase to filter by: DeployStepInterface::PHASE_PRE or ::PHASE_POST.
   *
   * @return \Drupal\deploy_steps\DeployStepInterface[]
   *   Deploy step plugin instances for the phase, keyed by plugin ID.
   */
  public function getSortedSteps(string $phase): array {
    $steps = [];
    foreach ($this->getDefinitions() as $id => $definition) {
      $has_own_phase = $this->hasOwnPhase($definition);

      if (!$has_own_phase && ($definition['phase'] ?? DeployStepInterface::PHASE_POST) !== $phase) {
        continue;
      }

      $instance = $this->createInstance($id);

      if (!$instance instanceof DeployStepInterface || ($has_own_phase && $instance->getPhase() !== $phase)) {
        continue;
      }

      $steps[$id] = $instance;
    }

    uasort($steps, static fn(DeployStepInterface $a, DeployStepInterface $b): int => $a->getWeight() <=> $b->getWeight());

    return $steps;
  }

  /**
   * Returns the phase of each step whose phase is not a valid one.
   *
   * A step that inherits ::getPhase() from DeployStepBase is not created: its
   * phase comes from its definition.
   *
   * @return array<string, string>
   *   The invalid phases, keyed by plugin ID.
   */
  public function getInvalidPhases(): array {
    $invalid = [];
    foreach ($this->getDefinitions() as $id => $definition) {
      $instance = $this->hasOwnPhase($definition) ? $this->createInstance($id) : NULL;
      $phase = $instance instanceof DeployStepInterface ? $instance->getPhase() : ($definition['phase'] ?? DeployStepInterface::PHASE_POST);

      if (in_array($phase, self::PHASES, TRUE)) {
        continue;
      }

      // An alter hook can set a phase of any type.
      $invalid[$id] = is_scalar($phase) ? (string) $phase : get_debug_type($phase);
    }

    return $invalid;
  }

  /**
   * Checks whether a step class has a ::getPhase() other than the base one.
   *
   * @param array $definition
   *   The plugin definition.
   *
   * @return bool
   *   FALSE if the class inherits ::getPhase() from DeployStepBase, TRUE
   *   otherwise.
   */
  protected function hasOwnPhase(array $definition): bool {
    $class = $definition['class'] ?? '';

    if (!is_subclass_of($class, DeployStepBase::class)) {
      return TRUE;
    }

    // PHP reports the class that uses a trait as the declaring class of the
    // trait's methods.
    return (new \ReflectionMethod($class, 'getPhase'))->getDeclaringClass()->getName() !== DeployStepBase::class;
  }

}
