<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Utils;

use AlexSkrypnyk\File\ContentFile\ContentFile;
use AlexSkrypnyk\File\File as UpstreamFile;

class File extends UpstreamFile {

  /**
   * Absolute paths that an in-place run leaves alone.
   *
   * @var array<int, string>
   */
  protected static array $protectedPaths = [];

  /**
   * Get list of paths to ignore.
   *
   * @return array<int, string>
   *   Array of paths to ignore.
   */
  public static function ignoredPaths(array $paths = []): array {
    return array_merge(parent::ignoredPaths($paths), static::internalPaths(), static::$protectedPaths);
  }

  /**
   * Leave alone the files of a project that are not its own code.
   *
   * These are the packages that Composer installed outside of 'vendor', such
   * as Drupal core, and the directories with data, logs and uploaded files.
   *
   * @param string|null $dir
   *   The project directory, or NULL to protect nothing.
   * @param array<string> $webroots
   *   Names that the web root has before and after the run.
   */
  public static function protectGenerated(?string $dir, array $webroots = ['web']): void {
    static::$protectedPaths = [];

    if ($dir === NULL) {
      return;
    }

    $dir = rtrim(static::toForwardSlashes($dir), '/');
    $paths = ['.artifacts', '.data', '.logs'];

    foreach ($webroots as $webroot) {
      $paths[] = $webroot . '/sites/default/files';
      $paths[] = $webroot . '/sites/simpletest';
    }

    foreach (static::installedPaths($dir) as $path) {
      $paths[] = $path;
      [$root, $rest] = explode('/', $path, 2) + [1 => ''];

      if ($rest !== '' && in_array($root, $webroots, TRUE)) {
        foreach ($webroots as $webroot) {
          $paths[] = $webroot . '/' . $rest;
        }
      }
    }

    static::$protectedPaths = array_map(static fn(string $path): string => $dir . '/' . $path . '/', array_values(array_unique($paths)));
  }

  /**
   * List the directories that Composer installed packages into.
   *
   * @param string $dir
   *   The project directory.
   *
   * @return array<int, string>
   *   Paths relative to the project, without those in 'vendor'.
   */
  protected static function installedPaths(string $dir): array {
    $file = $dir . '/vendor/composer/installed.json';
    $installed = is_file($file) ? json_decode((string) file_get_contents($file), TRUE) : NULL;
    $packages = is_array($installed) && is_array($installed['packages'] ?? NULL) ? $installed['packages'] : [];
    $paths = [];

    foreach ($packages as $package) {
      $path = is_array($package) ? ($package['install-path'] ?? NULL) : NULL;

      // The path is relative to 'vendor/composer', so a package outside of
      // 'vendor' is 2 levels up.
      if (is_string($path) && preg_match('#^\.\./\.\./(?!\.\.)(.+?)/?$#', $path, $matches) === 1) {
        $paths[] = $matches[1];
      }
    }

    return $paths;
  }

  /**
   * Check if path is internal.
   */
  public static function isInternal(string $path): bool {
    $path = static::toForwardSlashes($path);

    if (str_starts_with($path, './')) {
      $path = substr($path, 1);
    }

    return in_array($path, static::internalPaths());
  }

  /**
   * Get list of internal paths.
   */
  protected static function internalPaths(): array {
    return [
      '/LICENSE',
      '/CODE_OF_CONDUCT.md',
      '/CONTRIBUTING.md',
      '/SECURITY.md',
      '/.vortex/docs',
      '/.vortex/tests',
    ];
  }

  /**
   * Queue up a content replacement in a file.
   *
   * @param string|array|callable $replacements
   *   Replacements to perform. It can be a string, an associative array
   *   of search and replace pairs, or a callable function that takes
   *   content and file as parameters and returns the modified content.
   * @param string $replace
   *   Replacement string.
   *   If $replacements is a string, this parameter is used as the replacement
   *   value for the search string.
   */
  public static function replaceContentAsync(callable|array|string $replacements, ?string $replace = NULL): void {
    static::addDirectoryTask(function (ContentFile $file) use ($replacements, $replace): ContentFile {
      $content = $file->getContent();

      if (is_callable($replacements)) {
        $content = $replacements($content, $file);
      }
      else {
        if (is_string($replacements)) {
          if ($replace === NULL) {
            throw new \InvalidArgumentException('If $replacements is a string, $replace must be provided.');
          }

          $replacements = [$replacements => $replace];
        }

        foreach ($replacements as $search => $replace_value) {
          $content = static::replaceContent($content, $search, $replace_value);
        }
      }

      $file->setContent($content);
      return $file;
    });
  }

  /**
   * Queue up a token removal from a file.
   *
   * @param string $token
   *   Token to remove.
   * @param bool $with_content
   *   If TRUE, remove content between the start and end tokens.
   */
  public static function removeTokenAsync(string $token, bool $with_content = TRUE): void {
    static::addDirectoryTask(function (ContentFile $file) use ($token, $with_content): ContentFile {
      $content = $file->getContent();
      $content = static::removeToken($content, '#;< ' . $token, '#;> ' . $token, $with_content);
      $file->setContent($content);
      return $file;
    });
  }

  /**
   * Convert a path to a relative path.
   *
   * @param string $path
   *   The path to convert.
   * @param string|null $base
   *   The base path to resolve relative paths against. If NULL, the current
   *   working directory is used.
   *
   * @return string
   *   The relative path.
   */
  public static function toRelative(string $path, ?string $base = NULL): string {
    $base ??= (string) getcwd();
    $absolute = static::toForwardSlashes(static::absolute($path, $base));

    // realpath() rebuilds the path with the platform separator, so the base
    // is resolved the same way before it is stripped.
    $base = static::toForwardSlashes(static::realpath($base));

    return str_replace($base . '/', '', $absolute);
  }

}
