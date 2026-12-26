<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Traits;

use Symfony\Component\Process\Process;

/**
 * Runs local servers for the tests of network clients.
 */
trait LocalServerTrait {

  /**
   * Starts the FTP server of the fixtures.
   *
   * @param string $address
   *   The host and the port.
   * @param string $dir
   *   The directory to serve.
   *
   * @return \Symfony\Component\Process\Process
   *   The server. Its output has every command that it received.
   */
  protected static function startFtpServer(string $address, string $dir): Process {
    $server = new Process([PHP_BINARY, __DIR__ . '/../Fixtures/ftp-server.php', $address, $dir]);
    $server->start();
    $server->waitUntil(static fn(string $type, string $output): bool => str_contains($output, 'started'));

    return $server;
  }

  /**
   * Finds a port that nothing listens on.
   */
  protected static function findFreePort(): int {
    $socket = stream_socket_server('tcp://127.0.0.1:0');

    if ($socket === FALSE) {
      // @codeCoverageIgnoreStart
      throw new \RuntimeException('No free port.');
      // @codeCoverageIgnoreEnd
    }

    $name = (string) stream_socket_get_name($socket, FALSE);
    fclose($socket);

    return (int) substr($name, (int) strrpos($name, ':') + 1);
  }

}
