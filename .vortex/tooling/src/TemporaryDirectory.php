<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * A directory that only the current user can read, removed with its object.
 */
class TemporaryDirectory {

  /**
   * Absolute path of the directory.
   */
  public readonly string $path;

  /**
   * Creates the directory.
   *
   * @param string $parent
   *   Directory to create it in. It is created when it does not exist.
   * @param string $prefix
   *   Beginning of the name.
   */
  public function __construct(string $parent, string $prefix) {
    $path = sprintf('%s/%s-%s', rtrim($parent, '/'), $prefix, bin2hex(random_bytes(8)));

    if ((!is_dir($parent) && !@mkdir($parent, 0755, TRUE) && !is_dir($parent)) || !@mkdir($path, 0700)) {
      throw new \RuntimeException(sprintf('The directory "%s" is not writable.', $parent));
    }

    $this->path = (string) realpath($path);
  }

  /**
   * Removes the directory and everything in it.
   */
  public function __destruct() {
    if (!is_dir($this->path)) {
      return;
    }

    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->path, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

    foreach ($files as $file) {
      if ($file instanceof \SplFileInfo) {
        $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
      }
    }

    rmdir($this->path);
  }

}
