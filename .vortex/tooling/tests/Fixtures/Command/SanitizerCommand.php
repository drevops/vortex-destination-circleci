<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Fixtures\Command;

use DrevOps\VortexTooling\Command\SanitizerTrait;
use DrevOps\VortexTooling\Command\VortexCommand;
use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\ToolDownloader;

/**
 * A command that prints the path of the 'sanitizer' executable.
 */
class SanitizerCommand extends VortexCommand {

  use SanitizerTrait {
    createToolDownloader as createDefaultToolDownloader;
  }

  /**
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\HttpClient|null $http
   *   The HTTP client, or NULL for the default one.
   */
  public function __construct(protected ?HttpClient $http = NULL) {
    parent::__construct('sanitizer');
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->step('find-sanitizer', 'Find sanitizer', fn() => $this->output->writeln('found: ' . $this->findSanitizer()));
  }

  /**
   * Creates the downloader.
   */
  protected function createToolDownloader(): ToolDownloader {
    return $this->http instanceof HttpClient ? new ToolDownloader($this->output, $this->http) : $this->createDefaultToolDownloader();
  }

}
