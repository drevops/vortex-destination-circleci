<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

/**
 * The project's own scripts for the steps of 1 command, found by name.
 *
 * In the directory of the 'provision' command, 'before.sh' and 'after.sh' run
 * around the whole command, 'import-config.before.sh' and
 * 'import-config.after.sh' run around the step 'import-config', and
 * 'import-config.sh' replaces it. Each one can be a '.php' file instead.
 */
class StepScripts {

  /**
   * Suffix of a script that runs before a step, or before the command.
   */
  const BEFORE = 'before';

  /**
   * Suffix of a script that runs after a step, or after the command.
   */
  const AFTER = 'after';

  /**
   * Programs that run the scripts, keyed by file extension.
   */
  const PROGRAMS = ['sh' => 'bash', 'php' => PHP_BINARY];

  /**
   * Paths of the scripts, keyed by file name without the extension.
   *
   * @var array<string, string>
   */
  protected array $paths = [];

  /**
   * Finds the scripts of a command.
   *
   * @param string $dir
   *   The directory with the scripts of every command. Empty for no scripts.
   * @param string $command
   *   The command name. The scripts of 'show steps' are in 'show-steps'.
   */
  public function __construct(string $dir, string $command) {
    if ($dir === '') {
      return;
    }

    $command_dir = preg_replace('#^\./#', '', rtrim($dir, '/')) . '/' . str_replace(' ', '-', $command);

    if (!is_dir($command_dir)) {
      return;
    }

    $files = scandir($command_dir);

    if ($files === FALSE) {
      throw new \RuntimeException(sprintf('The directory %s cannot be read.', $command_dir));
    }

    foreach ($files as $file) {
      $path = $command_dir . '/' . $file;
      $name = pathinfo($file, PATHINFO_FILENAME);

      if (!isset(self::PROGRAMS[pathinfo($file, PATHINFO_EXTENSION)]) || !is_file($path)) {
        continue;
      }

      if (isset($this->paths[$name])) {
        throw new \RuntimeException(sprintf('%s and %s do the same. Remove one of them.', $this->paths[$name], $path));
      }

      $this->paths[$name] = $path;
    }
  }

  /**
   * Gets the script that runs before a step, or before the whole command.
   *
   * @param \DrevOps\VortexTooling\Step|null $step
   *   The step, or NULL for the whole command.
   *
   * @return string|null
   *   The path, or NULL if there is no such script.
   */
  public function getBefore(?Step $step = NULL): ?string {
    return $this->paths[$step instanceof Step ? $step->name . '.' . self::BEFORE : self::BEFORE] ?? NULL;
  }

  /**
   * Gets the script that runs instead of a step.
   *
   * @param \DrevOps\VortexTooling\Step $step
   *   The step.
   *
   * @return string|null
   *   The path, or NULL if there is no such script.
   */
  public function getReplacement(Step $step): ?string {
    return $this->paths[$step->name] ?? NULL;
  }

  /**
   * Gets the script that runs after a step, or after the whole command.
   *
   * @param \DrevOps\VortexTooling\Step|null $step
   *   The step, or NULL for the whole command.
   *
   * @return string|null
   *   The path, or NULL if there is no such script.
   */
  public function getAfter(?Step $step = NULL): ?string {
    return $this->paths[$step instanceof Step ? $step->name . '.' . self::AFTER : self::AFTER] ?? NULL;
  }

  /**
   * Describes the scripts of a step, or of the whole command.
   *
   * @param \DrevOps\VortexTooling\Step|null $step
   *   The step, or NULL for the whole command.
   *
   * @return list<string>
   *   What each script does and its path, such as 'replaced by step.sh'.
   */
  public function describe(?Step $step = NULL): array {
    $scripts = [
      'before it' => $this->getBefore($step),
      'replaced by' => $step instanceof Step ? $this->getReplacement($step) : NULL,
      'after it' => $this->getAfter($step),
    ];

    $lines = [];

    foreach (array_filter($scripts, is_string(...)) as $role => $path) {
      $lines[] = $role . ' ' . $path;
    }

    return $lines;
  }

  /**
   * Finds the scripts that belong to none of the steps.
   *
   * @param array<string, \DrevOps\VortexTooling\Step> $steps
   *   The command's steps.
   *
   * @return list<string>
   *   The paths.
   */
  public function findUnused(array $steps): array {
    $used = [$this->getBefore(), $this->getAfter()];

    foreach ($steps as $step) {
      array_push($used, $this->getBefore($step), $this->getReplacement($step), $this->getAfter($step));
    }

    return array_values(array_diff($this->paths, array_filter($used, is_string(...))));
  }

  /**
   * Gets the command line that runs a script.
   *
   * @param string $path
   *   The path of the script.
   *
   * @return list<string>
   *   The program and its arguments.
   */
  public static function getCommandLine(string $path): array {
    // A path that starts with a hyphen would be read as an option.
    $argument = str_starts_with($path, '-') ? './' . $path : $path;

    return [self::PROGRAMS[pathinfo($path, PATHINFO_EXTENSION)], $argument];
  }

}
