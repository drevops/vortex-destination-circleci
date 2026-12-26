<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\S3Client;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Pulls a database from a depot in an S3 bucket.
 */
#[AsCommand('pull db s3', 'Pull a database from a depot in an S3 bucket')]
class PullDbS3Command extends PullDbPlaceCommand {

  /**
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   */
  public function __construct(protected HttpClient $http) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function listNames(): array {
    $prefix = $this->getPrefix();
    $keys = $this->createClient()->listKeys($prefix . strtolower($this->place->dataset->value) . '.');

    return array_map(static fn(string $key): string => substr($key, strlen($prefix)), $keys);
  }

  /**
   * {@inheritdoc}
   */
  protected function download(string $name, string $path): void {
    $this->createClient()->download($this->getPrefix() . $name, $path);
  }

  /**
   * Gets the beginning of every key in the depot.
   *
   * @return string
   *   The prefix with a slash at the end, or an empty string without one.
   */
  protected function getPrefix(): string {
    $prefix = $this->place->get('PREFIX');

    return $prefix === '' ? '' : rtrim($prefix, '/') . '/';
  }

  /**
   * Creates a client for the depot's bucket.
   *
   * @return \DrevOps\VortexTooling\S3Client
   *   The client.
   */
  protected function createClient(): S3Client {
    return new S3Client($this->http, $this->place->get('BUCKET'), $this->place->get('REGION'), $this->place->get('KEY'), $this->place->get('SECRET'));
  }

}
