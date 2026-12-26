<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Notify;

use DrevOps\VortexTooling\Notify\DeploymentLog;
use DrevOps\VortexTooling\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests collecting the logs of a deployment.
 */
#[CoversClass(DeploymentLog::class)]
#[Group('cli')]
#[RunTestsInSeparateProcesses]
class DeploymentLogTest extends UnitTestCase {

  /**
   * The owner that lstat() reports, keyed by path.
   *
   * @var array<string, int>
   */
  protected array $owners = [];

  /**
   * The directory with the logs.
   */
  protected string $dir;

  protected function setUp(): void {
    parent::setUp();

    $this->dir = self::$tmp . '/logs';

    $this->getFunctionMock('DrevOps\VortexTooling\Notify', 'lstat')
      ->expects($this->any())
      ->willReturnCallback(fn(string $path): array|false => isset($this->owners[$path]) ? ['uid' => $this->owners[$path]] : \lstat($path));
  }

  public function testCollects(): void {
    $this->createDirectoryStructure($this->dir, [
      'provision.log' => "provision line\n",
      'deploy.log' => "deploy line one\ndeploy line two\n",
      'empty.log' => '',
      'notes.txt' => 'not a log',
      'nested.log' => ['a.log' => 'nested'],
    ]);

    $log = new DeploymentLog($this->dir);

    $this->assertSame("## deploy.log ##\n\ndeploy line one\ndeploy line two\n\n## provision.log ##\n\nprovision line", $log->getText());
    $this->assertSame('deploy.log, provision.log', $log->describe());
  }

  public function testNoDirectory(): void {
    $this->assertLogIsEmpty('<missing>');
  }

  public function testNoLogs(): void {
    mkdir($this->dir);

    $this->assertLogIsEmpty('<missing>');
  }

  public function testSymlinkedLog(): void {
    $this->createDirectoryStructure($this->dir, ['provision.log' => 'provision line']);
    file_put_contents(self::$tmp . '/secret.txt', 'secret line');
    symlink(self::$tmp . '/secret.txt', $this->dir . '/planted.log');

    $this->assertSame("## provision.log ##\n\nprovision line", (new DeploymentLog($this->dir))->getText());
  }

  public function testLogOfAnotherAccount(): void {
    $this->createDirectoryStructure($this->dir, ['provision.log' => 'provision line', 'planted.log' => 'planted line']);
    $this->owners[$this->dir . '/planted.log'] = -1;

    $this->assertSame('provision.log', (new DeploymentLog($this->dir))->describe());
  }

  public function testSymlinkedDirectory(): void {
    $this->createDirectoryStructure(self::$tmp . '/elsewhere', ['provision.log' => 'provision line']);
    symlink(self::$tmp . '/elsewhere', $this->dir);

    $this->assertLogIsEmpty(sprintf('<skipped: %s is not a directory owned by the current user>', $this->dir));
  }

  public function testDirectoryOfAnotherAccount(): void {
    $this->createDirectoryStructure($this->dir, ['provision.log' => 'provision line']);
    $this->owners[$this->dir] = -1;

    $this->assertLogIsEmpty(sprintf('<skipped: %s is not a directory owned by the current user>', $this->dir));
  }

  /**
   * Checks that nothing is collected.
   */
  protected function assertLogIsEmpty(string $description): void {
    $log = new DeploymentLog($this->dir);

    $this->assertSame('', $log->getText());
    $this->assertSame($description, $log->describe());
  }

}
