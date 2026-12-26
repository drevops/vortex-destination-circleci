<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\HostingCli;

use DrevOps\VortexTooling\Tests\Traits\FakeCliTrait;
use DrevOps\VortexTooling\Tests\Unit\UnitTestCase;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Base class for tests that run a hosting's CLI.
 */
abstract class HostingCliTestCase extends UnitTestCase {

  use FakeCliTrait;

  /**
   * Working directory to return to after a test.
   */
  protected string $originalDir;

  /**
   * The output of the CLI.
   */
  protected BufferedOutput $output;

  protected function setUp(): void {
    parent::setUp();

    $this->output = new BufferedOutput();

    mkdir(self::$tmp . '/bin');
    mkdir(self::$tmp . '/home');
    self::envSet('PATH', self::$tmp . '/bin');
    self::envSet('HOME', self::$tmp . '/home');

    $this->originalDir = (string) getcwd();
    chdir(self::$tmp);
  }

  protected function tearDown(): void {
    chdir($this->originalDir);

    parent::tearDown();
  }

  /**
   * Gets the command of each call, without the global arguments.
   *
   * @param int $length
   *   Number of arguments at the end of the call.
   *
   * @return list<string>
   *   The commands.
   */
  protected function getCommands(int $length): array {
    return array_map(static fn(array $call): string => implode(' ', array_slice($call['arguments'], -$length)), $this->getCliCalls());
  }

  /**
   * Asserts that nothing is left of the temporary configuration.
   */
  protected function assertConfigurationIsRemoved(): void {
    $this->assertSame([], glob('cache/*'));

    foreach ($this->getCliCalls() as $call) {
      $this->assertDirectoryDoesNotExist($call['directory']);
    }
  }

}
