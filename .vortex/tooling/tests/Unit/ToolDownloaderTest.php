<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\Tool;
use DrevOps\VortexTooling\ToolDownloader;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Tests finding, downloading and verifying a tool.
 */
#[CoversClass(Tool::class)]
#[CoversClass(ToolDownloader::class)]
#[Group('cli')]
class ToolDownloaderTest extends UnitTestCase {

  const BINARY = "#!/bin/sh\necho example\n";

  /**
   * Requests that were sent.
   *
   * @var list<array{request: \Psr\Http\Message\RequestInterface, options: array<string, mixed>}>
   */
  protected array $requests = [];

  /**
   * The output of the downloader.
   */
  protected BufferedOutput $output;

  /**
   * The search path to return to after a test.
   */
  protected string $originalPath;

  protected function setUp(): void {
    parent::setUp();

    $this->originalPath = (string) getenv('PATH');
    $this->requests = [];
    $this->output = new BufferedOutput();

    mkdir(self::$tmp . '/bin');
    putenv('PATH=' . self::$tmp . '/bin');
  }

  protected function tearDown(): void {
    putenv('PATH=' . $this->originalPath);

    parent::tearDown();
  }

  public function testInstalledIsUsed(): void {
    $installed = self::$tmp . '/bin/example';
    file_put_contents($installed, self::BINARY);
    chmod($installed, 0755);

    $this->assertSame($installed, $this->createDownloader()->find($this->createTool()));
    $this->assertSame([], $this->requests);
    $this->assertDirectoryDoesNotExist(self::$tmp . '/cache');
  }

  #[DataProvider('dataProviderDownload')]
  public function testDownload(string $checksums): void {
    $path = self::$tmp . '/cache/tools/example-1.2.3';

    $actual = $this->createDownloader(new Response(200, [], $checksums), new Response(200, [], self::BINARY))->find($this->createTool());

    $this->assertSame($path, $actual);
    $this->assertStringEqualsFile($path, self::BINARY);
    $this->assertTrue(is_executable($path));
    $this->assertSame(['example-1.2.3'], $this->findSaved());
    $this->assertSame(['https://example.com/1.2.3/sums.txt', 'https://example.com/1.2.3/example.phar'], $this->findRequestedUrls());
    $this->assertSame(sprintf('Downloading example 1.2.3 to "%s".' . PHP_EOL, $path), $this->output->fetch());
  }

  public static function dataProviderDownload(): array {
    $hash = hash('sha256', self::BINARY);
    $other = str_repeat('0', 64);

    return [
      'only entry' => [$hash . '  example.phar' . "\n"],
      'no final newline' => [$hash . '  example.phar'],
      'binary mode' => [$hash . ' *example.phar' . "\n"],
      'Windows line endings' => [$hash . "  example.phar\r\n"],
      'upper case' => [strtoupper($hash) . '  example.phar' . "\n"],
      'among similar names' => [sprintf("%s  my-example.phar\n%s  example-phar\n%s  example.phar\n%s  example.phar.asc\n", $other, $other, $hash, $other)],
    ];
  }

  public function testDownloadIsReused(): void {
    $downloader = $this->createDownloader(new Response(200, [], $this->createChecksums()), new Response(200, [], self::BINARY));

    $first = $downloader->find($this->createTool());
    $second = $downloader->find($this->createTool());

    $this->assertSame($first, $second);
    $this->assertCount(2, $this->requests);
  }

  public function testOtherVersionIsDownloaded(): void {
    $responses = [new Response(200, [], $this->createChecksums()), new Response(200, [], self::BINARY)];
    $downloader = $this->createDownloader(...$responses, ...$responses);

    $downloader->find($this->createTool());
    $downloader->find($this->createTool('1.3.0-rc.1'));

    $this->assertSame(['example-1.2.3', 'example-1.3.0-rc.1'], $this->findSaved());
  }

  #[DataProvider('dataProviderDownloadFails')]
  public function testDownloadFails(array $responses, string $expected): void {
    try {
      $this->createDownloader(...$responses)->find($this->createTool());
      $this->fail('The download did not fail.');
    }
    catch (\RuntimeException $exception) {
      $this->assertStringContainsString($expected, $exception->getMessage());
    }

    $this->assertSame([], $this->findSaved(), 'Nothing is left behind.');
  }

  public static function dataProviderDownloadFails(): array {
    $checksums = new Response(200, [], hash('sha256', self::BINARY) . '  example.phar');

    return [
      'wrong checksum' => [[$checksums, new Response(200, [], 'changed')], 'The checksum of "https://example.com/1.2.3/example.phar" does not match the one in "https://example.com/1.2.3/sums.txt". The download was removed.'],
      'empty download' => [[$checksums, new Response(200)], 'does not match'],
      'no entry in the checksums' => [[new Response(200, [], str_repeat('0', 64) . '  other.phar')], '"https://example.com/1.2.3/sums.txt" has no checksum of "example.phar".'],
      'invalid checksum' => [[new Response(200, [], 'abc  example.phar')], 'has no checksum of "example.phar"'],
      'no checksums' => [[new Response(404, [], '<html>')], 'Failed to download "https://example.com/1.2.3/sums.txt": the server answered 404 Not Found.'],
      'no file' => [[$checksums, new Response(404, [], 'Not Found')], 'Failed to download "https://example.com/1.2.3/example.phar": the server answered 404 Not Found.'],
      'no connection' => [[$checksums, new ConnectException('Connection refused', new Request('GET', 'https://example.com'))], 'Connection refused'],
    ];
  }

  public function testOnlyHttpsRedirects(): void {
    $this->createDownloader(new Response(200, [], $this->createChecksums()), new Response(200, [], self::BINARY))->find($this->createTool());

    foreach ($this->requests as $request) {
      $this->assertIsArray($request['options']['allow_redirects']);
      $this->assertSame(['https'], $request['options']['allow_redirects']['protocols']);
    }
  }

  #[DataProvider('dataProviderDirectoryNotWritable')]
  public function testDirectoryNotWritable(string $directory): void {
    file_put_contents(self::$tmp . '/file', '');
    mkdir(self::$tmp . '/locked', 0555);

    if (is_writable(self::$tmp . '/locked')) {
      $this->markTestSkipped('The current user can write to a directory without write permissions.');
    }

    $directory = $directory === '' ? '' : self::$tmp . '/' . $directory;

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage(sprintf('Cannot download example: the directory "%s" is not writable. Set VORTEX_EXAMPLE_PATH to a writable directory.', $directory));

    $this->createDownloader()->find($this->createTool('1.2.3', $directory));
  }

  public static function dataProviderDirectoryNotWritable(): array {
    return [
      'exists' => ['locked'],
      'cannot be created' => ['locked/new'],
      'is under a file' => ['file/new'],
      'empty' => [''],
    ];
  }

  #[DataProvider('dataProviderInvalidVersion')]
  public function testInvalidVersion(string $version): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage(sprintf('"%s" is not a valid version of example.', $version));

    $this->createTool($version);
  }

  public static function dataProviderInvalidVersion(): array {
    return [
      'empty' => [''],
      'path' => ['../../other'],
      'starts with a dot' => ['..'],
      'space' => ['1.2.3 '],
      'new line' => ["1.2.3\n"],
      'query' => ['1.2.3?a=b'],
    ];
  }

  protected function createTool(string $version = '1.2.3', ?string $directory = NULL): Tool {
    $release = 'https://example.com/' . $version;

    return new Tool('example', $version, $release . '/example.phar', $release . '/sums.txt', $directory ?? self::$tmp . '/cache/tools/', 'VORTEX_EXAMPLE_PATH');
  }

  protected function createDownloader(Response|\Throwable ...$responses): ToolDownloader {
    $stack = HandlerStack::create(new MockHandler(array_values($responses)));
    $stack->push(Middleware::tap(function (RequestInterface $request, array $options): void {
      $this->requests[] = ['request' => $request, 'options' => $options];
    }));

    return new ToolDownloader($this->output, new Client(['handler' => $stack]));
  }

  protected function createChecksums(): string {
    return hash('sha256', self::BINARY) . '  example.phar' . "\n";
  }

  protected function findSaved(): array {
    return array_map(basename(...), glob(self::$tmp . '/cache/tools/*') ?: []);
  }

  protected function findRequestedUrls(): array {
    return array_map(static fn(array $request): string => (string) $request['request']->getUri(), $this->requests);
  }

}
