<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * An executable that is downloaded when it is not installed.
 */
class Tool {

  /**
   * Constructs a tool.
   *
   * @param string $command
   *   Name of the executable.
   * @param string $version
   *   The version to download.
   * @param string $url
   *   URL of the executable.
   * @param string $checksumsUrl
   *   URL of a list of SHA-256 checksums, in the format of 'sha256sum', or of a
   *   release in GitHub's API. Both name the executable by the last part of its
   *   URL.
   * @param string $directory
   *   Directory to download to.
   * @param string $directoryVariable
   *   The variable that sets the directory, for error messages.
   * @param string|null $checksum
   *   The SHA-256 checksum, or NULL to fetch the published one.
   */
  public function __construct(
    public readonly string $command,
    public readonly string $version,
    public readonly string $url,
    public readonly string $checksumsUrl,
    public readonly string $directory,
    public readonly string $directoryVariable,
    public readonly ?string $checksum = NULL,
  ) {
    // The version becomes a part of a URL and of a file name.
    if (preg_match('/^\w[\w.+-]*$/D', $version) !== 1) {
      throw new \InvalidArgumentException(sprintf('"%s" is not a valid version of %s.', $version, $command));
    }
  }

  /**
   * Gets the path of the downloaded executable.
   *
   * The version is in the name, so another version is downloaded again.
   *
   * @return string
   *   The path.
   */
  public function getPath(): string {
    return sprintf('%s/%s-%s', rtrim($this->directory, '/'), $this->command, $this->version);
  }

}
