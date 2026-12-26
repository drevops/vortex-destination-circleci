<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\Tool;
use DrevOps\VortexTooling\ToolDownloader;

/**
 * Finds the 'sanitizer' executable for a command.
 */
trait SanitizerTrait {

  #[Setting('VORTEX_SANITIZER_VERSION', 'Version of sanitizer to download when it is not installed')]
  protected string $sanitizerVersion = '0.1.0';

  #[Setting('VORTEX_SANITIZER_PATH', 'Writable directory to download sanitizer to')]
  protected string $sanitizerPath = '.artifacts/tmp';

  /**
   * Finds the 'sanitizer' executable, and downloads it when there is none.
   *
   * @return string
   *   Path to the executable.
   */
  protected function findSanitizer(): string {
    $release = 'https://github.com/drevops/sanitizer/releases/download/' . $this->sanitizerVersion;

    return $this->createToolDownloader()->find(new Tool(
      'sanitizer',
      $this->sanitizerVersion,
      $release . '/sanitizer.phar',
      sprintf('%s/sanitizer-php-%s.sha256', $release, $this->sanitizerVersion),
      $this->sanitizerPath,
      'VORTEX_SANITIZER_PATH',
    ));
  }

  /**
   * Creates the downloader.
   *
   * @return \DrevOps\VortexTooling\ToolDownloader
   *   The downloader.
   */
  protected function createToolDownloader(): ToolDownloader {
    return new ToolDownloader($this->output);
  }

}
