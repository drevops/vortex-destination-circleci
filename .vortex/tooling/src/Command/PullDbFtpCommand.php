<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\FtpClient;
use DrevOps\VortexTooling\Place;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Pulls a database from a depot on an FTP server.
 */
#[AsCommand('pull db ftp', 'Pull a database from a depot on an FTP server')]
class PullDbFtpCommand extends PullDbPlaceCommand {

  /**
   * {@inheritdoc}
   */
  public function usePlace(Place $place, bool $is_named): array {
    $problems = parent::usePlace($place, $is_named);
    $tls = $place->get('TLS');

    // Any other value, an empty one included, would turn encryption off.
    if (!in_array($tls, ['0', '1'], TRUE)) {
      $problems[] = sprintf('%s must be 0 or 1, but it is "%s".', $place->settingVariable('TLS'), $tls);
    }

    return $problems;
  }

  /**
   * {@inheritdoc}
   */
  protected function listNames(): array {
    return $this->createClient()->listNames($this->place->get('DIR'));
  }

  /**
   * {@inheritdoc}
   */
  protected function download(string $name, string $path): void {
    $this->createClient()->download($this->place->get('DIR'), $name, $path);
  }

  /**
   * Creates a client for the depot's server.
   *
   * @return \DrevOps\VortexTooling\FtpClient
   *   The client.
   */
  protected function createClient(): FtpClient {
    return new FtpClient($this->place->get('HOST'), $this->place->get('PORT'), $this->place->get('USER'), $this->place->get('PASS'), $this->place->get('TLS') === '1');
  }

}
