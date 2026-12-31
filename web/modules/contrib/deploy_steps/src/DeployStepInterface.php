<?php

declare(strict_types=1);

namespace Drupal\deploy_steps;

use Drupal\Component\Plugin\PluginInspectionInterface;

/**
 * Interface for deploy step plugins.
 *
 * A deploy step plugin is a unit of idempotent, repeatable work that runs on
 * every `drush deploy:hook`, in every environment. The runner groups plugins by
 * phase (pre/post), orders each phase by weight, calls ::skip() to decide
 * whether each plugin runs, and calls ::run() for the ones that should run.
 *
 * This is the repeatable counterpart to run-once hook_deploy_NAME(): a plugin
 * runs on every deploy, so it must be idempotent.
 */
interface DeployStepInterface extends PluginInspectionInterface {

  /**
   * Phase that runs before the `deploy:hook` command body.
   */
  public const PHASE_PRE = 'pre';

  /**
   * Phase that runs after the `deploy:hook` command body.
   */
  public const PHASE_POST = 'post';

  /**
   * Returns the reason to skip this step, or NULL to run it.
   *
   * A step states its conditions here, typically the environment, a feature
   * flag or the presence of data. The return value is a reason, not a boolean,
   * so every skip is explained in the deploy log.
   *
   * @return string|null
   *   NULL to run the step, or a short human-readable reason to skip it (logged
   *   verbatim, e.g. "production environment" or "migration source DB absent").
   */
  public function skip(): ?string;

  /**
   * Runs the step.
   *
   * Must be idempotent, because it runs on every deploy. An exception aborts
   * the deploy.
   */
  public function run(): void;

  /**
   * Returns the step weight.
   *
   * @return int
   *   Run order within the phase; steps run in ascending weight (lower first).
   */
  public function getWeight(): int;

  /**
   * Returns the deploy phase this step runs in.
   *
   * @return string
   *   One of self::PHASE_PRE (before the deploy hook body) or self::PHASE_POST
   *   (after it). A step with any other phase does not run.
   */
  public function getPhase(): string;

  /**
   * Returns the human-readable step label used in deploy logs.
   *
   * @return string
   *   The label, falling back to the plugin ID.
   */
  public function label(): string;

}
