<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Curl;
use DrevOps\VortexTooling\FtpClient;
use DrevOps\VortexTooling\Tests\Traits\LocalServerTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Process;

/**
 * Tests the FTP client against a local server.
 */
#[CoversClass(Curl::class)]
#[CoversClass(FtpClient::class)]
#[Group('cli')]
class FtpClientTest extends UnitTestCase {

  use LocalServerTrait;

  /**
   * The local server.
   */
  protected Process $server;

  /**
   * Port of the local server.
   */
  protected string $port;

  protected function setUp(): void {
    parent::setUp();

    $this->createDirectoryStructure(self::$tmp . '/ftp', [
      'root.sql' => 'root',
      'my dir' => ['db' => ['a.sql' => 'content of a', 'b.sql' => 'content of b', 'b.sql.cut' => '']],
      'empty' => [],
    ]);

    $this->port = (string) self::findFreePort();
    $this->server = self::startFtpServer('127.0.0.1:' . $this->port, self::$tmp . '/ftp');
  }

  protected function tearDown(): void {
    $this->server->stop(0);

    parent::tearDown();
  }

  #[DataProvider('dataProviderListNames')]
  public function testListNames(string $dir, array $expected): void {
    $this->assertSame($expected, $this->createClient()->listNames($dir));
  }

  public static function dataProviderListNames(): array {
    return [
      'login directory' => ['', ['empty', 'my dir', 'root.sql']],
      'only a slash' => ['/', ['empty', 'my dir', 'root.sql']],
      'nested directory' => ['my dir/db', ['a.sql', 'b.sql', 'b.sql.cut']],
      'slashes around' => ['/my dir/db/', ['a.sql', 'b.sql', 'b.sql.cut']],
      'empty directory' => ['empty', []],
    ];
  }

  #[DataProvider('dataProviderDownload')]
  public function testDownload(string $dir, string $name, string $expected): void {
    $this->createClient()->download($dir, $name, self::$tmp . '/file');

    $this->assertStringEqualsFile(self::$tmp . '/file', $expected);
  }

  public static function dataProviderDownload(): array {
    return [
      'login directory' => ['', 'root.sql', 'root'],
      'nested directory' => ['/my dir/db/', 'a.sql', 'content of a'],
    ];
  }

  #[DataProvider('dataProviderFailures')]
  public function testFailures(\Closure $run, string $expected): void {
    try {
      $run($this->createClient(), self::$tmp . '/file');
      $this->fail('Nothing was thrown.');
    }
    catch (\RuntimeException $exception) {
      $this->assertStringContainsString($expected, $exception->getMessage());
    }
  }

  public static function dataProviderFailures(): array {
    return [
      'missing directory' => [static fn(FtpClient $client): array => $client->listNames('missing'), 'Unable to list the directory "missing" on 127.0.0.1: FTP status 550'],
      'missing file' => [static fn(FtpClient $client, string $path) => $client->download('', 'missing.sql', $path), 'Unable to download missing.sql from 127.0.0.1: FTP status 550'],
      'interrupted download' => [static fn(FtpClient $client, string $path) => $client->download('my dir/db', 'b.sql', $path), 'Unable to download b.sql from 127.0.0.1'],
    ];
  }

  public function testWrongLogin(): void {
    $client = new FtpClient('127.0.0.1', $this->port, 'user', 'SECRET', FALSE);

    try {
      $client->listNames('');
      $this->fail('Nothing was thrown.');
    }
    catch (\RuntimeException $exception) {
      $this->assertStringContainsString('FTP status 530', $exception->getMessage());
      $this->assertStringNotContainsString('SECRET', $exception->getMessage());
    }
  }

  public function testLoginIsNotSentWithoutTls(): void {
    try {
      (new FtpClient('127.0.0.1', $this->port, 'user', 'pass', TRUE))->listNames('');
      $this->fail('Nothing was thrown.');
    }
    catch (\RuntimeException $exception) {
      $this->assertStringContainsString('Unable to list the directory', $exception->getMessage());
    }

    $this->assertStringContainsString('AUTH', $this->server->getOutput());
    $this->assertStringNotContainsString('USER', $this->server->getOutput());
    $this->assertStringNotContainsString('PASS', $this->server->getOutput());
  }

  /**
   * Creates a client for the local server.
   */
  protected function createClient(): FtpClient {
    return new FtpClient('127.0.0.1', $this->port, 'user', 'pass', FALSE);
  }

}
