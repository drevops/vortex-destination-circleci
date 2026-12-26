<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Finds the executable of a tool, and downloads it when there is none.
 */
class ToolDownloader {

  /**
   * Constructs the downloader.
   *
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output to report a download to.
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   */
  public function __construct(
    protected OutputInterface $output,
    protected HttpClient $http = new HttpClient(),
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

    $expected = $tool->checksum ?? $this->fetchChecksum($tool);
    $contents = $this->fetch($tool->url);

    if (!hash_equals($expected, hash('sha256', $contents))) {
      throw new \RuntimeException(sprintf('The checksum of "%s" does not match the %s. The download was discarded.', $tool->url, $tool->checksum === NULL ? sprintf('one in "%s"', $tool->checksumsUrl) : 'expected one'));
    }

    // Another process can download the same tool at the same time.
    $temporary = sprintf('%s.%s.tmp', $path, bin2hex(random_bytes(8)));

    try {
      if (file_put_contents($temporary, $contents) !== strlen($contents) || !chmod($temporary, 0755) || !rename($temporary, $path)) {
        // @codeCoverageIgnoreStart
        throw new \RuntimeException(sprintf('Cannot save %s to "%s".', $tool->command, $path));
        // @codeCoverageIgnoreEnd
      }
    }
    finally {
      if (file_exists($temporary)) {
        // @codeCoverageIgnoreStart
        unlink($temporary);
        // @codeCoverageIgnoreEnd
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
    $checksums = $this->fetch($tool->checksumsUrl);
    $name = basename($tool->url);
    $release = json_decode($checksums, TRUE);

    if (is_array($release)) {
      $checksums = $this->formatDigests($release);
    }

    if (preg_match('/^([0-9a-f]{64}) [ *]' . preg_quote($name, '/') . '\r?$/mi', $checksums, $matches) !== 1) {
      throw new \RuntimeException(sprintf('"%s" has no checksum of "%s".', $tool->checksumsUrl, $name));
    }

    return strtolower($matches[1]);
  }

  /**
   * Formats the digests of a GitHub release as a list of checksums.
   *
   * @param array<mixed> $release
   *   The release, as GitHub's API describes it.
   *
   * @return string
   *   The list, in the format of 'sha256sum'.
   */
  protected function formatDigests(array $release): string {
    $assets = is_array($release['assets'] ?? NULL) ? $release['assets'] : [];
    $lines = [];

    foreach (array_column($assets, 'digest', 'name') as $name => $digest) {
      if (is_string($digest) && str_starts_with($digest, 'sha256:')) {
        $lines[] = substr($digest, strlen('sha256:')) . '  ' . $name;
      }
    }

    return implode("\n", $lines);
  }

  /**
   * Fetches a file.
   *
   * @param string $url
   *   The URL.
   *
   * @return string
   *   The contents.
   */
  protected function fetch(string $url): string {
    $response = $this->http->fetch($url);

    if (!$response->isOk()) {
      throw new \RuntimeException(sprintf('Failed to download "%s": %s.', $url, $response->describe()));
    }

    return $response->body;
  }

}
