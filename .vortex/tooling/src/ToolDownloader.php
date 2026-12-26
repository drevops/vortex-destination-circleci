<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\GuzzleException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Finds the executable of a tool, and downloads it when there is none.
 */
class ToolDownloader {

  /**
   * Options of every request.
   */
  const REQUEST_OPTIONS = [
    'allow_redirects' => ['protocols' => ['https']],
    'connect_timeout' => 30,
    'http_errors' => TRUE,
    'timeout' => 300,
  ];

  /**
   * Constructs the downloader.
   *
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output to report a download to.
   * @param \GuzzleHttp\ClientInterface $client
   *   The HTTP client.
   */
  public function __construct(
    protected OutputInterface $output,
    protected ClientInterface $client = new Client(),
  ) {}

  /**
   * Finds the executable of a tool.
   *
   * @param \DrevOps\VortexTooling\Tool $tool
   *   The tool.
   *
   * @return string
   *   Path to the installed executable, or else to the downloaded one.
   */
  public function find(Tool $tool): string {
    $installed = (new ExecutableFinder())->find($tool->command);

    if ($installed !== NULL) {
      return $installed;
    }

    $path = $tool->getPath();

    if (!is_file($path) || !is_executable($path)) {
      $this->download($tool, $path);
    }

    return $path;
  }

  /**
   * Downloads a tool and verifies its checksum.
   *
   * @param \DrevOps\VortexTooling\Tool $tool
   *   The tool.
   * @param string $path
   *   Path to save the executable to. Nothing is there if this fails.
   */
  protected function download(Tool $tool, string $path): void {
    if ((!is_dir($tool->directory) && !@mkdir($tool->directory, 0755, TRUE) && !is_dir($tool->directory)) || !is_writable($tool->directory)) {
      throw new \RuntimeException(sprintf('Cannot download %s: the directory "%s" is not writable. Set %s to a writable directory.', $tool->command, $tool->directory, $tool->directoryVariable));
    }

    $this->output->writeln(sprintf('Downloading %s %s to "%s".', $tool->command, $tool->version, OutputFormatter::escape($path)));

    $expected = $this->fetchChecksum($tool);
    // Another process can download the same tool at the same time.
    $temporary = sprintf('%s.%s.tmp', $path, bin2hex(random_bytes(8)));

    try {
      $this->request($tool->url, ['sink' => $temporary]);

      if (!hash_equals($expected, (string) hash_file('sha256', $temporary))) {
        throw new \RuntimeException(sprintf('The checksum of "%s" does not match the one in "%s". The download was removed.', $tool->url, $tool->checksumsUrl));
      }

      if (!chmod($temporary, 0755) || !rename($temporary, $path)) {
        // @codeCoverageIgnoreStart
        throw new \RuntimeException(sprintf('Cannot save %s to "%s".', $tool->command, $path));
        // @codeCoverageIgnoreEnd
      }
    }
    finally {
      if (file_exists($temporary)) {
        unlink($temporary);
      }
    }
  }

  /**
   * Fetches the published checksum of a tool.
   *
   * @param \DrevOps\VortexTooling\Tool $tool
   *   The tool.
   *
   * @return string
   *   The SHA-256 checksum.
   */
  protected function fetchChecksum(Tool $tool): string {
    $checksums = $this->request($tool->checksumsUrl);
    $name = basename($tool->url);

    if (preg_match('/^([0-9a-f]{64}) [ *]' . preg_quote($name, '/') . '\r?$/mi', $checksums, $matches) !== 1) {
      throw new \RuntimeException(sprintf('"%s" has no checksum of "%s".', $tool->checksumsUrl, $name));
    }

    return strtolower($matches[1]);
  }

  /**
   * Sends a GET request.
   *
   * @param string $url
   *   The URL.
   * @param array<string, mixed> $options
   *   More request options.
   *
   * @return string
   *   The response body. Empty if the 'sink' option names a file.
   */
  protected function request(string $url, array $options = []): string {
    try {
      $response = $this->client->request('GET', $url, $options + self::REQUEST_OPTIONS);
    }
    catch (BadResponseException $exception) {
      // The message of the exception has a part of the response body.
      $response = $exception->getResponse();

      throw new \RuntimeException(sprintf('Failed to download "%s": the server answered %d %s.', $url, $response->getStatusCode(), $response->getReasonPhrase()), 0, $exception);
    }
    catch (GuzzleException $exception) {
      throw new \RuntimeException(sprintf('Failed to download "%s": %s', $url, $exception->getMessage()), 0, $exception);
    }

    return isset($options['sink']) ? '' : (string) $response->getBody();
  }

}
