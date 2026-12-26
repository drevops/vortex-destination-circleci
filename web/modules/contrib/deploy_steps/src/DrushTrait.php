<?php

declare(strict_types=1);

namespace Drupal\deploy_steps;

use Consolidation\SiteProcess\SiteProcess;
use Drush\Drush;

/**
 * Redispatches a Drush sub-command in its own process.
 *
 * Opt-in capability for steps that run heavy or long-running Drush work;
 * compose it with `use DrushTrait;` and call ::drush().
 */
trait DrushTrait {

  /**
   * Runs a drush sub-command in its own process.
   *
   * Suits heavy or long-running work such as migrations, source-DB import or
   * bulk reindex. The sub-command gets a fresh process with its own memory
   * ceiling and bootstrap. Output streams to the deploy log, the timeout is
   * disabled, and a non-zero exit throws and aborts the deploy.
   *
   * The invoked command owns memory and timeout safety. Drush processes a
   * command that builds a Drupal batch, such as migrate:import or
   * search-api:index, across subprocesses that restart as memory fills up. A
   * sandboxed hook_update_N() is re-entered the same way.
   *
   * @param string $command
   *   The drush command name, e.g. 'migrate:import'.
   * @param array $args
   *   Positional command arguments.
   * @param array $options
   *   Command options, e.g. ['limit' => 50].
   *
   * @return \Consolidation\SiteProcess\SiteProcess
   *   The completed process.
   *
   * @SuppressWarnings("PHPMD.StaticAccess")
   *
   * @codeCoverageIgnore
   */
  protected function drush(string $command, array $args = [], array $options = []): SiteProcess {
    $process = Drush::drush(Drush::aliasManager()->getSelf(), $command, $args, $options + Drush::redispatchOptions());
    $process->setTimeout(NULL);
    $process->mustRun($process->showRealtime());

    return $process;
  }

}
