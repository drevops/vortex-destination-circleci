<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Application;
use DrevOps\VortexTooling\Tests\Unit\UnitTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Base class for tests that run commands in a project directory.
 */
abstract class CommandTestCase extends UnitTestCase {

  /**
   * Working directory to return to after a test.
   */
  protected string $originalDir;

  protected function setUp(): void {
    parent::setUp();

    self::envUnsetPrefix('VORTEX_');
    self::envUnsetPrefix('AH_');
    self::envUnset('CI');
    // Hides the Docker of the machine that runs the tests. The project's
    // scripts need the other 2 programs.
    mkdir(self::$tmp . '/bin');
    symlink((string) (new ExecutableFinder())->find('bash'), self::$tmp . '/bin/bash');
    symlink(PHP_BINARY, self::$tmp . '/bin/php');
    self::envSet('PATH', self::$tmp . '/bin');

    $this->originalDir = (string) getcwd();
    chdir(self::$tmp);
  }

  protected function tearDown(): void {
    chdir($this->originalDir);

    parent::tearDown();
  }

  /**
   * Runs a command of the application.
   *
   * @param array<string, mixed> $input
   *   The input, with the command name under 'command'.
   * @param \Symfony\Component\Console\Command\Command ...$commands
   *   Commands to add to the application.
   *
   * @return \Symfony\Component\Console\Tester\ApplicationTester
   *   The tester with the result.
   */
  protected function runCommand(array $input, Command ...$commands): ApplicationTester {
    $application = new Application();
    $application->setAutoExit(FALSE);
    $application->addCommands($commands);

    $tester = new ApplicationTester($application);
    $tester->run($input, ['capture_stderr_separately' => TRUE, 'decorated' => FALSE]);

    return $tester;
  }

  /**
   * Creates a Docker client that runs commands in a separate environment.
   *
   * It writes the arguments of each call to 'docker.log' as a JSON line.
   *
   * @param array<string, string> $environment
   *   Variables of the container, keyed by name.
   */
  protected function createDocker(array $environment = []): void {
    $script = <<<'PHP'
    #!%s
    <?php
    $arguments = array_slice($argv, 1);
    file_put_contents("docker.log", json_encode($arguments) . "\n", FILE_APPEND);
    $service = (int) array_search("cli", $arguments, TRUE);
    $passed = array_filter(array_slice($arguments, 3, $service - 3), static fn(string $argument): bool => $argument !== "-e");
    $environment = array_intersect_key(getenv(), array_flip($passed)) + json_decode(%s, TRUE);
    exit(proc_close(proc_open(array_slice($arguments, $service + 1), [1 => STDOUT, 2 => STDERR], $pipes, NULL, $environment)));
    PHP;

    file_put_contents('bin/docker', sprintf($script, PHP_BINARY, var_export(json_encode($environment, JSON_THROW_ON_ERROR), TRUE)));
    chmod('bin/docker', 0755);
  }

  /**
   * Gets the calls of the Docker client.
   *
   * @return list<array<mixed>>
   *   The arguments of each call.
   */
  protected function getDockerCalls(): array {
    $lines = file_exists('docker.log') ? file('docker.log', FILE_IGNORE_NEW_LINES) : [];

    return array_map(static fn(string $line): array => (array) json_decode($line, TRUE, flags: JSON_THROW_ON_ERROR), $lines ?: []);
  }

}
