<?php

declare(strict_types=1);

namespace Drupal\deploy_steps_example\Plugin\DeployStep;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\deploy_steps\Attribute\DeployStep;
use Drupal\deploy_steps\DeployStepBase;
use Drupal\deploy_steps\DeployStepInterface;
use Drupal\deploy_steps\DrushTrait;
use Drupal\deploy_steps\EnvTrait;

/**
 * Imports migrations on every deploy by redispatching `migrate:import`.
 *
 * Demonstrates the bulk-work pattern. `migrate:import` runs in its own process
 * with its own memory ceiling. The step passes no `--batch-size`, so the
 * command builds no Drupal batch and the whole import runs in that process.
 *
 * Also demonstrates deploy-time configuration read from the environment
 * variables a deploy pipeline exports. `DRUPAL_MIGRATION_SKIP=1` skips the
 * step, and `DRUPAL_MIGRATION_IMPORT_LIMIT` and `DRUPAL_MIGRATION_UPDATE` shape
 * the `migrate:import` options.
 */
#[DeployStep(
  id: 'import_migrations',
  label: new TranslatableMarkup('Import migrations'),
  weight: 10,
  phase: DeployStepInterface::PHASE_POST,
)]
class ImportMigrationsDeployStep extends DeployStepBase {

  use DrushTrait;
  use EnvTrait;

  /**
   * {@inheritdoc}
   */
  public function skip(): ?string {
    if ($this->env('DRUPAL_MIGRATION_SKIP', '0') === '1') {
      return 'DRUPAL_MIGRATION_SKIP is set';
    }

    return $this->moduleHandler->moduleExists('migrate_tools') ? NULL : 'migrate_tools module is not enabled';
  }

  /**
   * {@inheritdoc}
   */
  public function run(): void {
    $options = ['all' => TRUE];

    $limit = $this->env('DRUPAL_MIGRATION_IMPORT_LIMIT');

    if ($limit === '') {
      $limit = '50';
    }

    if (!ctype_digit($limit)) {
      throw new \InvalidArgumentException(sprintf('DRUPAL_MIGRATION_IMPORT_LIMIT must be a whole number, 0 or greater, but it is "%s".', $limit));
    }

    // A limit of 0 imports everything; a positive value caps each migration.
    $limit = (int) $limit;

    if ($limit > 0) {
      $options['limit'] = $limit;
    }

    if ($this->env('DRUPAL_MIGRATION_UPDATE', '0') === '1') {
      $options['update'] = TRUE;
    }

    $this->drush('migrate:import', [], $options);
  }

}
