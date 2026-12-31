<?php

declare(strict_types=1);

namespace Drupal\deploy_steps;

use Drush\Drush;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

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
   * command that builds a Drupal batch, such as search-api:index, across
   * subprocesses that restart as memory fills up. A sandboxed hook_update_N()
   * is re-entered the same way.
   *
   * The sub-command runs on the entry point of the deploy: `drush`, or the `dr`
   * command line of Drupal core that Drush 15 adds its commands to.
   *
   * @param string $command
   *   The drush command name, e.g. 'migrate:import'.
   * @param array $args
   *   Positional command arguments.
   * @param array $options
   *   Command options, e.g. ['limit' => 50]. The 'uri' option selects the site
   *   on both entry points.
   *
   * @return \Symfony\Component\Process\Process
   *   The completed process.
   *
   * @SuppressWarnings("PHPMD.StaticAccess")
   *
   * @codeCoverageIgnore
   */
  protected function drush(string $command, array $args = [], array $options = []): Process {
    // Drush 15 has no `drush` entry point and no Drush class.
    if (class_exists(Drush::class)) {
      $process = Drush::drush(Drush::aliasManager()->getSelf(), $command, $args, $options + Drush::redispatchOptions());
      $process->setTimeout(NULL);
      $process->mustRun($process->showRealtime());

      return $process;
    }

    $request = \Drupal::request();
    $options += ['url' => $request->getSchemeAndHttpHost() . $request->getBaseUrl() . $request->getPathInfo()];

    $process = new Process($this->drCommandLine(\Drupal::root(), $command, $args, $options), \Drupal::root());
    $process->setTimeout(NULL);
    $process->mustRun(static function (string $type, string $buffer): void {
      echo $buffer;
    });

    return $process;
  }

  /**
   * Builds the command line that runs a sub-command with `dr`.
   *
   * @param string $root
   *   The Drupal root directory.
   * @param string $command
   *   The command name.
   * @param array $args
   *   Positional command arguments.
   * @param array $options
   *   Command options, keyed by name. TRUE passes a flag, NULL and FALSE omit
   *   the option, and an array repeats it for each value.
   *
   * @return string[]
   *   The command line.
   */
  protected function drCommandLine(string $root, string $command, array $args, array $options): array {
    $php = (new PhpExecutableFinder())->find(FALSE) ?: PHP_BINARY;
    $command_line = [$php, $root . '/core/scripts/dr', $command, '--no-interaction'];

    // `dr` selects the site with `--url`, and rejects the `--uri` of `drush`.
    if (isset($options['uri']) && $options['uri'] !== FALSE) {
      $options['url'] = $options['uri'];
    }

    unset($options['uri']);

    foreach ($options as $name => $values) {
      foreach (is_array($values) ? $values : [$values] as $value) {
        if ($value === NULL || $value === FALSE) {
          continue;
        }

        $command_line[] = $value === TRUE ? '--' . $name : '--' . $name . '=' . $value;
      }
    }

    // `--` keeps an argument that starts with a dash from becoming an option.
    return $args === [] ? $command_line : [...$command_line, '--', ...array_map(strval(...), array_values($args))];
  }

}
