#!/usr/bin/env php
<?php

/**
 * @file
 * Manual runner for the hosting CLIs.
 *
 * Without more arguments, it only checks the login. With them, it starts a
 * real task and waits for it: a database dump in Lagoon, or a database backup
 * in Acquia.
 *
 * Usage:
 *   ./playground/hosting-cli.php lagoon [<environment>]
 *   ./playground/hosting-cli.php acquia [<environment-id> <database>]
 *
 * Settings are read from the environment:
 *   lagoon    VORTEX_HOSTING_LAGOON_PROJECT, and optionally
 *             VORTEX_HOSTING_LAGOON_INSTANCE, _INSTANCE_GRAPHQL, _SSH_HOST,
 *             _SSH_PORT, _SSH_FILE and _SSH_FINGERPRINT
 *   acquia    VORTEX_HOSTING_ACQUIA_KEY and VORTEX_HOSTING_ACQUIA_SECRET
 */

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use DrevOps\VortexTooling\Command\AcquiaCliTrait;
use DrevOps\VortexTooling\Command\LagoonCliTrait;
use DrevOps\VortexTooling\Command\VortexCommand;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;

require_once __DIR__ . '/../vendor/autoload.php';

/**
 * The command line.
 *
 * @var list<string> $arguments
 */
$arguments = $_SERVER['argv'] ?? [];

if (!in_array($arguments[1] ?? '', ['lagoon', 'acquia'], TRUE)) {
  echo "Skipping: name the hosting, 'lagoon' or 'acquia'.\n";
  echo "See the file header for the settings of each hosting.\n";
  exit(0);
}

// The command reads '.env' of its working directory, so it runs in one that
// has none.
$scratch = dirname(__DIR__, 3) . '/.artifacts/tmp/playground-hosting-cli';
if (!is_dir($scratch)) {
  mkdir($scratch, 0755, TRUE);
}
chdir($scratch);

$command = new #[AsCommand('hosting-cli', 'Check a hosting CLI')] class() extends VortexCommand {

  use AcquiaCliTrait;
  use LagoonCliTrait;

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();
    $this->addArgument('hosting', InputArgument::REQUIRED);
    $this->addArgument('environment', InputArgument::OPTIONAL, '', '');
    $this->addArgument('database', InputArgument::OPTIONAL, '', '');
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->step('run-cli', 'Run the CLI', function (): void {
      $environment = $this->input->getArgument('environment');
      $database = $this->input->getArgument('database');
      $environment = is_string($environment) ? $environment : '';
      $database = is_string($database) ? $database : '';

      $this->input->getArgument('hosting') === 'lagoon' ? $this->checkLagoon($environment) : $this->checkAcquia($environment, $database);
    });
  }

  /**
   * Checks the login, or dumps the database of an environment.
   */
  protected function checkLagoon(string $environment): void {
    $cli = $this->createLagoonCli();

    if ($environment === '') {
      $this->output->writeln((string) json_encode($cli->run('list', 'environments'), JSON_PRETTY_PRINT));

      return;
    }

    $id = $cli->startTask('drush-sqldump', $environment);
    $this->output->writeln(sprintf('Started the task "%s".', $id));
    $cli->waitForTask($id);
    $this->output->writeln('The task succeeded.');
  }

  /**
   * Checks the login, or creates a backup of a database.
   */
  protected function checkAcquia(string $environment_id, string $database): void {
    $cli = $this->createAcquiaCli();

    if ($environment_id === '') {
      $this->output->writeln((string) json_encode(array_column($cli->list('api:applications:list'), 'name'), JSON_PRETTY_PRINT));

      return;
    }

    $this->output->writeln(sprintf('Created the backup "%s".', $cli->createBackup($environment_id, $database)));
  }

};

$application = new Application();
$application->addCommands([$command]);
$application->setDefaultCommand('hosting-cli', TRUE);
$application->run();
