<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\SanitizerTrait;
use DrevOps\VortexTooling\Tests\Fixtures\Command\SanitizerCommand;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Http\Message\RequestInterface;

/**
 * Tests finding 'sanitizer' from a command.
 */
#[CoversTrait(SanitizerTrait::class)]
#[Group('cli')]
class SanitizerTraitTest extends CommandTestCase {

  /**
   * The search path to return to after a test.
   */
  protected string $originalPath;

  protected function setUp(): void {
    parent::setUp();

    $this->originalPath = (string) getenv('PATH');

    mkdir('bin');
    putenv('PATH=' . self::$tmp . '/bin');
  }

  protected function tearDown(): void {
    putenv('PATH=' . $this->originalPath);

    parent::tearDown();
  }

  public function testInstalledIsUsed(): void {
    $installed = self::$tmp . '/bin/sanitizer';
    file_put_contents($installed, '');
    chmod($installed, 0755);

    $tester = $this->runCommand(['command' => 'sanitizer'], new SanitizerCommand());

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('found: ' . $installed . PHP_EOL, $tester->getDisplay());
  }

  #[DataProvider('dataProviderDownload')]
  public function testDownload(string $env, string $version, string $path): void {
    file_put_contents('.env', $env);

    $urls = [];
    $stack = HandlerStack::create(new MockHandler([
      new Response(200, [], hash('sha256', 'phar') . '  sanitizer.phar'),
      new Response(200, [], 'phar'),
    ]));
    $stack->push(Middleware::tap(function (RequestInterface $request) use (&$urls): void {
      $urls[] = (string) $request->getUri();
    }));
    $command = new SanitizerCommand(new Client(['handler' => $stack]));

    foreach (['downloads', 'uses it again'] as $message) {
      $tester = $this->runCommand(['command' => 'sanitizer'], $command);

      $this->assertSame(0, $tester->getStatusCode(), $message . ': ' . $tester->getErrorOutput());
      $this->assertStringContainsString('found: ' . $path . PHP_EOL, $tester->getDisplay(), $message);
    }

    $release = 'https://github.com/drevops/sanitizer/releases/download/' . $version;
    $this->assertSame([$release . '/sanitizer-php-' . $version . '.sha256', $release . '/sanitizer.phar'], $urls);
    $this->assertStringEqualsFile($path, 'phar');
  }

  public static function dataProviderDownload(): array {
    return [
      'defaults' => ['', '0.1.0', '.artifacts/tmp/sanitizer-0.1.0'],
      'settings' => ["VORTEX_SANITIZER_VERSION=2.0.0\nVORTEX_SANITIZER_PATH=tools/cache", '2.0.0', 'tools/cache/sanitizer-2.0.0'],
    ];
  }

  public function testWrongChecksumStopsCommand(): void {
    $handler = new MockHandler([
      new Response(200, [], str_repeat('0', 64) . '  sanitizer.phar'),
      new Response(200, [], 'phar'),
    ]);

    $tester = $this->runCommand(['command' => 'sanitizer'], new SanitizerCommand(new Client(['handler' => HandlerStack::create($handler)])));

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringNotContainsString('found:', $tester->getDisplay());
    $this->assertStringContainsString('The checksum of', $tester->getErrorOutput());
    $this->assertSame([], glob('.artifacts/tmp/*'));
  }

}
