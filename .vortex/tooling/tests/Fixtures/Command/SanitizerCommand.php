<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Fixtures\Command;

use DrevOps\VortexTooling\Command\SanitizerTrait;
use DrevOps\VortexTooling\Command\VortexCommand;
use DrevOps\VortexTooling\ToolDownloader;
use GuzzleHttp\ClientInterface;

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
   * @param \GuzzleHttp\ClientInterface|null $client
   *   The HTTP client, or NULL for the default one.
   */
  public function __construct(protected ?ClientInterface $client = NULL) {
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
    return $this->client instanceof ClientInterface ? new ToolDownloader($this->output, $this->client) : $this->createDefaultToolDownloader();
  }

}
