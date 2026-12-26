<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\Tool;

/**
 * Finds the 'sanitizer' executable for a command.
 */
trait SanitizerTrait {

  use ToolDownloaderTrait;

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
   * Puts 'sanitizer' where the tools of the site run.
   *
   * It is copied into the container, because the container does not mount the
   * project's files in CI, and never has the programs of the host.
   *
   * @return string
   *   Path to the executable, for a command that the container wraps.
   */
  protected function installSanitizer(): string {
    $path = $this->findSanitizer();

    if (!$this->container->hasDocker()) {
      return $path;
    }

    $target = '/usr/local/bin/vortex-sanitizer';
    $process = $this->runProcess($this->container->getCopyCommand($path, $target), $this->variables->all());

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('Cannot copy sanitizer into the container: Docker failed with exit code %d.', $process->getExitCode()));
    }

    return $target;
  }

}
