<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * Reads an FTP server.
 */
class FtpClient {

  /**
   * Seconds that a list can take.
   */
  const LIST_TIMEOUT = 60;

  /**
   * Constructs the client.
   *
   * @param string $host
   *   The host.
   * @param string $port
   *   The port.
   * @param string $user
   *   The user.
   * @param string $pass
   *   The password.
   * @param bool $isTls
   *   Whether the connection has to be encrypted. A server that cannot do it
   *   fails the connection before the login.
   */
  public function __construct(
    protected string $host,
    protected string $port,
    protected string $user,
    #[\SensitiveParameter]
    protected string $pass,
    protected bool $isTls,
  ) {}

  /**
   * Lists the names in a directory.
   *
   * @param string $dir
   *   The directory, from the login directory. Empty for the login directory.
   *
   * @return list<string>
   *   The names, without a path.
   */
  public function listNames(string $dir): array {
    $path = trim($dir, '/');
    $options = [CURLOPT_DIRLISTONLY => TRUE, CURLOPT_TIMEOUT => self::LIST_TIMEOUT] + $this->getOptions();
    $response = Curl::run($this->buildUrl($path === '' ? '' : $path . '/'), $options);

    if (!$response->isOk()) {
      throw new \RuntimeException(sprintf('Unable to list the directory "%s" on %s: FTP status %s.', $path, $this->host, $response->describe()));
    }

    // Some servers list names with their path.
    return array_map(basename(...), preg_split('/\R/', $response->body, flags: PREG_SPLIT_NO_EMPTY) ?: []);
  }

  /**
   * Downloads a file.
   *
   * @param string $dir
   *   The directory, from the login directory. Empty for the login directory.
   * @param string $name
   *   The name of the file.
   * @param string $path
   *   Path to save it to.
   */
  public function download(string $dir, string $name, string $path): void {
    $response = Curl::run($this->buildUrl(ltrim(trim($dir, '/') . '/' . $name, '/')), $this->getOptions(), $path);

    if (!$response->isOk()) {
      throw new \RuntimeException(sprintf('Unable to download %s from %s: FTP status %s.', $name, $this->host, $response->describe()));
    }
  }

  /**
   * Builds the URL of a file or a directory.
   *
   * @param string $path
   *   The path, from the login directory. A directory ends with a slash.
   *
   * @return string
   *   The URL, without the login.
   */
  protected function buildUrl(string $path): string {
    return sprintf('ftp://%s:%s/%s', $this->host, $this->port, implode('/', array_map(rawurlencode(...), explode('/', $path))));
  }

  /**
   * Gets the curl options of every transfer.
   *
   * @return array<int, mixed>
   *   The options.
   */
  protected function getOptions(): array {
    return [
      CURLOPT_USERNAME => $this->user,
      CURLOPT_PASSWORD => $this->pass,
      CURLOPT_USE_SSL => $this->isTls ? CURLUSESSL_ALL : CURLUSESSL_NONE,
    ] + Curl::LONG_TRANSFER;
  }

}
