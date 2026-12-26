<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\Tests\Fixtures\RecordingHttpClient;
use DrevOps\VortexTooling\Tool;
use DrevOps\VortexTooling\ToolDownloader;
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
   * The HTTP client of the downloader.
   */
  protected RecordingHttpClient $http;

  /**
   * The output of the downloader.
   */
  protected BufferedOutput $output;

  protected function setUp(): void {
    parent::setUp();

    $this->http = new RecordingHttpClient();
    $this->output = new BufferedOutput();

    mkdir(self::$tmp . '/bin');
    putenv('PATH=' . self::$tmp . '/bin');
  }

  public function testInstalledIsUsed(): void {
    $installed = self::$tmp . '/bin/example';
    file_put_contents($installed, self::BINARY);
    chmod($installed, 0755);

    $this->assertSame($installed, $this->createDownloader()->find($this->createTool()));
    $this->assertSame([], $this->http->requests);
    $this->assertDirectoryDoesNotExist(self::$tmp . '/cache');
  }

  #[DataProvider('dataProviderDownload')]
  public function testDownload(string $checksums): void {
    $path = self::$tmp . '/cache/tools/example-1.2.3';

    $actual = $this->createDownloader(new HttpResponse(200, $checksums), new HttpResponse(200, self::BINARY))->find($this->createTool());

    $this->assertSame($path, $actual);
    $this->assertStringEqualsFile($path, self::BINARY);
    $this->assertTrue(is_executable($path));
    $this->assertSame(['example-1.2.3'], $this->findSaved());
    $this->assertSame(['https://example.com/1.2.3/sums.txt', 'https://example.com/1.2.3/example.phar'], array_column($this->http->requests, 'url'));
    $this->assertSame(['FETCH', 'FETCH'], array_column($this->http->requests, 'method'), 'Redirects are followed.');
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
    $downloader = $this->createDownloader(new HttpResponse(200, $this->createChecksums()), new HttpResponse(200, self::BINARY));

    $first = $downloader->find($this->createTool());
    $second = $downloader->find($this->createTool());

    $this->assertSame($first, $second);
    $this->assertCount(2, $this->http->requests);
  }

  public function testOtherVersionIsDownloaded(): void {
    $responses = [new HttpResponse(200, $this->createChecksums()), new HttpResponse(200, self::BINARY)];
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
    $checksums = new HttpResponse(200, hash('sha256', self::BINARY) . '  example.phar');

    return [
      'wrong checksum' => [[$checksums, new HttpResponse(200, 'changed')], 'The checksum of "https://example.com/1.2.3/example.phar" does not match the one in "https://example.com/1.2.3/sums.txt". The download was discarded.'],
      'empty download' => [[$checksums, new HttpResponse(200)], 'does not match'],
      'no entry in the checksums' => [[new HttpResponse(200, str_repeat('0', 64) . '  other.phar')], '"https://example.com/1.2.3/sums.txt" has no checksum of "example.phar".'],
      'invalid checksum' => [[new HttpResponse(200, 'abc  example.phar')], 'has no checksum of "example.phar"'],
      'no checksums' => [[new HttpResponse(404, '<html>')], 'Failed to download "https://example.com/1.2.3/sums.txt": 404.'],
      'no file' => [[$checksums, new HttpResponse(404, 'Not Found')], 'Failed to download "https://example.com/1.2.3/example.phar": 404.'],
      'no connection' => [[$checksums, new HttpResponse(0, error: 'Connection refused')], 'Failed to download "https://example.com/1.2.3/example.phar": 0 (Connection refused).'],
    ];
  }

  #[DataProvider('dataProviderDownloadFromGithubRelease')]
  public function testDownloadFromGithubRelease(array $release, bool $is_found): void {
    $downloader = $this->createDownloader(new HttpResponse(200, (string) json_encode($release)), new HttpResponse(200, self::BINARY));

    if (!$is_found) {
      $this->expectException(\RuntimeException::class);
      $this->expectExceptionMessage('has no checksum of "example.phar"');
    }

    $this->assertStringEqualsFile($downloader->find($this->createTool()), self::BINARY);
  }

  public static function dataProviderDownloadFromGithubRelease(): array {
    $digest = 'sha256:' . hash('sha256', self::BINARY);

    return [
      'digest' => [['assets' => [['name' => 'other.phar', 'digest' => NULL], ['name' => 'example.phar', 'digest' => $digest]]], TRUE],
      'no digest' => [['assets' => [['name' => 'example.phar', 'digest' => NULL], ['name' => 'other.phar', 'digest' => $digest]]], FALSE],
      'other algorithm' => [['assets' => [['name' => 'example.phar', 'digest' => 'sha512:' . hash('sha512', '')]]], FALSE],
      'no assets' => [['message' => 'Not Found'], FALSE],
    ];
  }

  public function testKnownChecksum(): void {
    $checksum = hash('sha256', self::BINARY);
    $path = $this->createDownloader(new HttpResponse(200, self::BINARY))->find(new Tool('example', '1.2.3', 'https://example.com/example.phar', 'https://example.com/sums.txt', self::$tmp . '/cache', 'VORTEX_EXAMPLE_PATH', $checksum));

    $this->assertStringEqualsFile($path, self::BINARY);
    $this->assertSame(['https://example.com/example.phar'], array_column($this->http->requests, 'url'));
  }

  public function testWrongKnownChecksum(): void {
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('The checksum of "https://example.com/example.phar" does not match the expected one. The download was discarded.');

    $this->createDownloader(new HttpResponse(200, 'changed'))->find(new Tool('example', '1.2.3', 'https://example.com/example.phar', 'https://example.com/sums.txt', self::$tmp . '/cache', 'VORTEX_EXAMPLE_PATH', hash('sha256', self::BINARY)));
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

  protected function createDownloader(HttpResponse ...$responses): ToolDownloader {
    $this->http->responses = array_values($responses);

    return new ToolDownloader($this->output, $this->http);
  }

  protected function createChecksums(): string {
    return hash('sha256', self::BINARY) . '  example.phar' . "\n";
  }

  protected function findSaved(): array {
    return array_map(basename(...), glob(self::$tmp . '/cache/tools/*') ?: []);
  }

}
