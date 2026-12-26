<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Notify;

use DrevOps\VortexTooling\Command\NotifyCommand;
use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\Tests\Fixtures\RecordingHttpClient;
use DrevOps\VortexTooling\Tests\Unit\Command\CommandTestCase;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Base class for tests that send notifications with 'vortex notify'.
 */
abstract class ChannelTestCase extends CommandTestCase {

  /**
   * Channels that the test uses.
   */
  const CHANNELS = '';

  /**
   * The HTTP client of the command.
   */
  protected RecordingHttpClient $http;

  protected function setUp(): void {
    parent::setUp();

    $this->http = new RecordingHttpClient();

    self::envSetMultiple([
      'VORTEX_NOTIFY_CHANNELS' => static::CHANNELS,
      'VORTEX_NOTIFY_PROJECT' => 'test-project',
      'VORTEX_NOTIFY_BRANCH' => 'main',
      'VORTEX_NOTIFY_SHA' => 'abc123def456',
      'VORTEX_NOTIFY_LABEL' => 'main-label',
      'VORTEX_NOTIFY_ENVIRONMENT_URL' => 'https://example.com',
    ]);
  }

  /**
   * Prepares the next response.
   */
  protected function respond(int $status, string $body = '', string $error = ''): void {
    $this->http->responses[] = new HttpResponse($status, $body, $error);
  }

  /**
   * Runs 'vortex notify'.
   *
   * @param array<string, mixed> $input
   *   Arguments and options.
   */
  protected function notify(array $input = []): ApplicationTester {
    return $this->runCommand(['command' => 'notify'] + $input, new NotifyCommand($this->http));
  }

  /**
   * Runs 'vortex notify' and checks that it succeeds.
   *
   * @param string ...$expected
   *   Texts that the output has to contain.
   */
  protected function assertNotifies(string ...$expected): string {
    $tester = $this->notify();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay() . $tester->getErrorOutput());
    $this->assertSame([], $this->http->responses, 'Every response was used.');

    foreach ($expected as $text) {
      $this->assertStringContainsString($text, $tester->getDisplay());
    }

    return $tester->getDisplay();
  }

  /**
   * Runs 'vortex notify' and checks that it fails.
   *
   * @param string $expected
   *   Text that the error output has to contain.
   */
  protected function assertNotifyFails(string $expected): void {
    $tester = $this->notify();

    $this->assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
    $this->assertSame([], $this->http->responses, 'Every response was used.');
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
  }

  /**
   * Checks the method, the URL and the headers of a request.
   *
   * @param int $index
   *   The position of the request.
   * @param string $method
   *   The method.
   * @param string $url
   *   The URL.
   * @param list<string>|null $headers
   *   The headers, or NULL to not check them.
   */
  protected function assertRequest(int $index, string $method, string $url, ?array $headers = NULL): void {
    $this->assertArrayHasKey($index, $this->http->requests);
    $this->assertSame([$method, $url], [$this->http->requests[$index]['method'], $this->http->requests[$index]['url']]);

    if ($headers !== NULL) {
      $this->assertEqualsCanonicalizing($headers, $this->http->requests[$index]['headers']);
    }
  }

  /**
   * Decodes the JSON body of a request.
   *
   * @return array<mixed>
   *   The data.
   */
  protected function getRequestData(int $index = 0): array {
    $data = json_decode((string) ($this->http->requests[$index]['body'] ?? ''), TRUE, 512, JSON_THROW_ON_ERROR);
    $this->assertIsArray($data);

    return $data;
  }

  /**
   * Writes a log file.
   *
   * @return string
   *   The path.
   */
  protected function createLog(string $content): string {
    $path = self::$tmp . '/provision-test.txt';
    file_put_contents($path, $content);

    return $path;
  }

}
