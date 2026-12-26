<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\HostingCli;

use DrevOps\VortexTooling\Tool;
use DrevOps\VortexTooling\ToolDownloader;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Runs the Lagoon CLI for 1 project.
 */
class LagoonCli extends HostingCli {

  /**
   * Seconds that a database dump can take.
   */
  const DUMP_LIMIT = 6000;

  /**
   * Constructs the CLI.
   *
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output to report progress to.
   * @param \DrevOps\VortexTooling\ToolDownloader $downloader
   *   Finds or downloads the executable.
   * @param \DrevOps\VortexTooling\Tool $tool
   *   The executable, from createTool().
   * @param string $project
   *   The Lagoon project.
   * @param string $instance
   *   Name of the Lagoon instance.
   * @param string $graphql
   *   URL of the instance's GraphQL endpoint.
   * @param string $sshHost
   *   The instance's SSH host.
   * @param string $sshPort
   *   The instance's SSH port.
   * @param string $sshKeyFile
   *   The SSH key file, or an empty string to use the keys in the SSH agent.
   */
  public function __construct(
    OutputInterface $output,
    ToolDownloader $downloader,
    Tool $tool,
    protected string $project,
    protected string $instance,
    protected string $graphql,
    protected string $sshHost,
    protected string $sshPort,
    protected string $sshKeyFile = '',
  ) {
    parent::__construct($output, $downloader, $tool);
  }

  /**
   * Describes the executable for the current computer.
   *
   * @param string $version
   *   The version to download, such as 'v0.33.0'.
   * @param string $directory
   *   Directory to download to.
   * @param string $system
   *   Name of the operating system.
   * @param string $machine
   *   The processor architecture.
   *
   * @return \DrevOps\VortexTooling\Tool
   *   The tool.
   */
  public static function createTool(string $version, string $directory, string $system = PHP_OS_FAMILY, string $machine = ''): Tool {
    $release = 'https://github.com/uselagoon/lagoon-cli/releases/download/' . $version;
    $architecture = strtr($machine === '' ? php_uname('m') : $machine, ['x86_64' => 'amd64', 'aarch64' => 'arm64']);

    return new Tool('lagoon', $version, sprintf('%s/lagoon-cli-%s-%s-%s', $release, $version, strtolower($system), $architecture), $release . '/checksums.txt', $directory, 'VORTEX_LAGOONCLI_PATH');
  }

  /**
   * Starts one of Lagoon's own tasks in an environment.
   *
   * @param string $task
   *   Name of the task, such as 'drush-sqldump'.
   * @param string $environment
   *   Name of the environment.
   *
   * @return string
   *   The ID of the task.
   */
  public function startTask(string $task, string $environment): string {
    $response = $this->run('run', $task, '--environment', $environment);
    $id = is_array($response['data'] ?? NULL) ? $response['data']['id'] ?? '' : '';

    if (!is_scalar($id) || (string) $id === '') {
      throw new \RuntimeException(sprintf('Lagoon did not start the task "%s" in the environment "%s".', $task, $environment));
    }

    return (string) $id;
  }

  /**
   * {@inheritdoc}
   */
  public function waitForTask(string $id, int $limit = self::DUMP_LIMIT, int $interval = self::INTERVAL): void {
    $task = sprintf('The Lagoon task "%s"', $id);

    $this->poll($task, function () use ($id, $task): ?string {
      $tasks = $this->run('get', 'task-by-id', '--id', $id)['data'] ?? NULL;
      $found = is_array($tasks) ? $tasks[0] ?? NULL : NULL;
      $status = is_array($found) ? $found['status'] ?? '' : '';

      if (in_array($status, ['failed', 'cancelled', 'error'], TRUE)) {
        throw new \RuntimeException(sprintf('%s has the status "%s".', $task, $status));
      }

      return $status === 'complete' ? $status : NULL;
    }, $limit, $interval);
  }

  /**
   * {@inheritdoc}
   */
  protected function logIn(): void {
    // The CLI stops when it is given an empty file.
    file_put_contents($this->getConfigurationFile(), "lagoons: {}\n");
    $this->createKnownHosts((string) getenv('HOME'));

    $command = [
      'config',
      'add',
      '--force',
      '--lagoon',
      $this->instance,
      '--graphql',
      $this->graphql,
      '--hostname',
      $this->sshHost,
      '--port',
      $this->sshPort,
    ];
    $this->execute(['--config-file', $this->getConfigurationFile(), '--skip-update-check', ...$command], $command);
  }

  /**
   * {@inheritdoc}
   */
  protected function getGlobalArguments(): array {
    $key = $this->sshKeyFile === '' ? [] : ['--ssh-key', $this->sshKeyFile];

    return [
      '--config-file',
      $this->getConfigurationFile(),
      '--force',
      '--skip-update-check',
      '--output-json',
      ...$key,
      '--lagoon',
      $this->instance,
      '--project',
      $this->project,
    ];
  }

  /**
   * Gets the path of the temporary configuration file.
   *
   * @return string
   *   The path.
   */
  protected function getConfigurationFile(): string {
    return $this->configuration?->path . '/lagoon.yml';
  }

  /**
   * Creates the file with known SSH hosts when there is none.
   *
   * The CLI stops without the file, and has no option for another path.
   *
   * @param string $home
   *   The home directory.
   */
  protected function createKnownHosts(string $home): void {
    $directory = $home . '/.ssh';

    if ($home === '' || file_exists($directory . '/known_hosts')) {
      return;
    }

    if (!is_dir($directory)) {
      @mkdir($directory, 0700);
    }

    if (@touch($directory . '/known_hosts')) {
      chmod($directory . '/known_hosts', 0600);
    }
  }

}
