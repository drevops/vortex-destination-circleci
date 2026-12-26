<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Notify;

/**
 * Collects the logs that the deployment wrote.
 *
 * Another account can plant a symlink, a directory or log files at the log path
 * under a shared parent such as '/tmp', so only a real directory and real files
 * owned by the current account are read.
 */
class DeploymentLog {

  /**
   * The logs, keyed by file name.
   *
   * @var array<string, string>
   */
  protected array $logs = [];

  /**
   * Whether the directory exists but must not be read.
   */
  protected bool $refused = FALSE;

  /**
   * Constructs the log.
   *
   * @param string $dir
   *   The directory with the '*.log' files. It does not have to exist.
   */
  public function __construct(protected string $dir) {
    if (!is_dir($dir) && !is_link($dir)) {
      return;
    }

    if (is_link($dir) || !$this->isOwned($dir)) {
      $this->refused = TRUE;

      return;
    }

    foreach (glob($dir . '/*.log') ?: [] as $file) {
      if (is_link($file) || !is_file($file) || !$this->isOwned($file)) {
        continue;
      }

      $content = (string) file_get_contents($file);

      if ($content !== '') {
        $this->logs[basename($file)] = $content;
      }
    }
  }

  /**
   * Gets every log, each under a title.
   *
   * @return string
   *   The text, or an empty string if there are no logs.
   */
  public function getText(): string {
    $sections = array_map(static fn(string $name, string $content): string => sprintf("## %s ##\n\n%s", $name, rtrim($content, "\r\n")), array_keys($this->logs), $this->logs);

    return implode("\n\n", $sections);
  }

  /**
   * Describes what was collected.
   *
   * @return string
   *   The names of the logs, or why there are none.
   */
  public function describe(): string {
    if ($this->refused) {
      return sprintf('<skipped: %s is not a directory owned by the current user>', $this->dir);
    }

    return $this->logs === [] ? '<missing>' : implode(', ', array_keys($this->logs));
  }

  /**
   * Checks whether the current account owns a path.
   *
   * @param string $path
   *   The path. A symlink is checked itself, not its target.
   *
   * @return bool
   *   TRUE if the path exists and the account owns it.
   */
  protected function isOwned(string $path): bool {
    $stat = @lstat($path);

    return $stat !== FALSE && $stat['uid'] === (function_exists('posix_geteuid') ? posix_geteuid() : getmyuid());
  }

}
