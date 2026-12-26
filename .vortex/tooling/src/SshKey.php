<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use Symfony\Component\Process\Process;

/**
 * Finds the SSH key file to log in with.
 */
class SshKey {

  /**
   * Names of the key files to look for, in this order.
   */
  const NAMES = ['id_ed25519', 'id_ecdsa', 'id_rsa'];

  /**
   * Finds the key file.
   *
   * @param string|null $file
   *   The configured file. NULL takes the first of the usual files that
   *   exists, and an empty string takes none.
   * @param string $fingerprint
   *   Fingerprint of a key that the CI provider installed. It comes before
   *   the file.
   * @param string $home
   *   The home directory.
   *
   * @return string
   *   Path to the key file, or an empty string to use the keys in the SSH
   *   agent.
   */
  public static function find(?string $file, string $fingerprint, string $home): string {
    if ($file === '') {
      return '';
    }

    if ($fingerprint !== '') {
      return self::findByFingerprint($fingerprint, $home . '/.ssh');
    }

    if ($file !== NULL) {
      return is_file($file) ? $file : throw new \RuntimeException(sprintf('The SSH key file "%s" does not exist.', $file));
    }

    foreach (self::NAMES as $name) {
      if (is_file($home . '/.ssh/' . $name)) {
        return $home . '/.ssh/' . $name;
      }
    }

    return '';
  }

  /**
   * Finds the key file with a fingerprint.
   *
   * @param string $fingerprint
   *   The fingerprint, as SHA-256 or MD5.
   * @param string $directory
   *   Directory with the keys.
   *
   * @return string
   *   Path to the key file.
   */
  protected static function findByFingerprint(string $fingerprint, string $directory): string {
    // CircleCI names a key file by its MD5 fingerprint, whatever its type.
    $path = $directory . '/id_rsa_' . str_replace([':', '"'], '', $fingerprint);

    if (!str_starts_with($fingerprint, 'SHA256:')) {
      return is_file($path) ? $path : throw new \RuntimeException(sprintf('No SSH key in "%s" has the fingerprint "%s".', $directory, $fingerprint));
    }

    foreach (glob($directory . '/id_*') ?: [] as $file) {
      if (!is_file($file) || str_ends_with($file, '.pub')) {
        continue;
      }

      $process = new Process(['ssh-keygen', '-l', '-E', 'sha256', '-f', $file]);
      $process->run();

      if ((explode(' ', $process->getOutput())[1] ?? '') === $fingerprint) {
        return $file;
      }
    }

    throw new \RuntimeException(sprintf('No SSH key in "%s" has the fingerprint "%s".', $directory, $fingerprint));
  }

}
