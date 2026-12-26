<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\CopyWriter;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\LoadedCopy;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;

/**
 * Loads a copy into the site, and nothing else.
 */
#[AsCommand('import db', "Load a copy into the site's database, and nothing else")]
class ImportDbCommand extends VortexCommand {

  /**
   * Name that a person types to replace Production's database.
   */
  const PRODUCTION = 'prod';

  /**
   * Option that turns off the client commands in a dump.
   *
   * It covers '\!', which runs a shell command, and '\e', which starts an
   * editor. Only '\C' and 'DELIMITER' keep working.
   */
  const CLIENT_OPTION = '--binary-mode';

  /**
   * Option that stops 'LOAD DATA LOCAL' from reading files of the client.
   */
  const CLIENT_FILE_OPTION = '--local-infile=0';

  /**
   * Options that turn off shell commands, by the name in the client's help.
   *
   * The first is of the MariaDB client, and the second of the MySQL client.
   * Older clients have neither, and stop on an option that they do not know.
   */
  const CLIENT_EXTRA_OPTIONS = ['--sandbox' => '--sandbox', '--system-command' => '--system-command=OFF'];

  /**
   * Shell script that prints the help of the database client.
   *
   * Drush prints the client's command line with the password, so the command
   * line is used where it is made and never reaches the output.
   */
  const CLIENT_HELP = 'set -e; connect=$(./vendor/bin/drush -y sql:connect </dev/null); "${connect%% *}" --help';

  /**
   * Shell script that loads the standard input with the database client.
   *
   * It takes 1 argument: the options for the client, separated by spaces.
   */
  const CLIENT_LOAD = 'set -e; connect=$(./vendor/bin/drush -y sql:connect </dev/null); eval "exec $connect $1"';

  /**
   * Path of the dump, or an empty string if there is none to load.
   */
  protected string $path = '';

  /**
   * Whether the dump was given on the command line.
   */
  protected bool $isNamed = FALSE;

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addArgument('form', InputArgument::OPTIONAL, 'The form of the copy: dump. It can be left out');
    $this->addArgument('copy', InputArgument::OPTIONAL, 'A name in VORTEX_DB_DIR, or a path with a slash in it. The copy that was pulled last by default');
  }

  /**
   * {@inheritdoc}
   */
  protected function startup(): array {
    $problems = parent::startup();

    try {
      $name = $this->findName();
      $this->isNamed = $name !== NULL;
      $this->path = $this->findPath($name);

      if ($this->path !== '') {
        $this->checkDump();
      }
    }
    catch (\RuntimeException $exception) {
      $problems[] = $exception->getMessage();
    }

    return $problems;
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    $location = Location::detect($this->variables->all());
    $is_production = $location === Location::Production;

    return new Facts(
      Operation::Import,
      $location,
      mark: Mark::Raw,
      copy: match (TRUE) {
        $this->path === '' => NULL,
        (bool) Copy::parse(basename($this->path))?->sanitized => Mark::Sanitized,
        default => Mark::Raw,
      },
      isCopyNamed: $this->isNamed,
      // Only Production's database is protected, so no other one is read.
      hasData: $is_production && $this->hasTables(),
      environment: $is_production ? self::PRODUCTION : '',
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    if ($decision->reason === Reason::NoCopy) {
      return sprintf('There is no pulled copy in %s. Name the file to load.', Copy::getDir($this->variables));
    }

    return parent::explain($decision);
  }

  /**
   * {@inheritdoc}
   */
  protected function describe(Decision $decision, Facts $facts): array {
    $details = parent::describe($decision, $facts);
    $copy = Copy::parse(basename($this->path));

    if ($copy instanceof Copy) {
      $details['Data'] = sprintf('from %s, %s, taken %s UTC', $copy->from, $copy->sanitized ? 'sanitized' : 'raw', $copy->time->format('j M Y H:i'));
    }

    return ['Command' => $details['Command'], 'Copy' => $this->path] + $details;
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $name = basename($this->path);
    $loaded = new LoadedCopy($this->drushQuietly(...));

    $this->step(
      'load-db',
      'Drop the tables and load ' . $name,
      $this->load(...),
      changes: 'the database',
      contract: new Contract('the database has tables', $this->hasTables(...), ['VORTEX_STEP_FILE' => $this->path]),
    );

    $this->step(
      'remember-copy',
      "Write the copy's name into the database",
      fn() => $loaded->remember($name),
      changes: 'the database',
      contract: new Contract(sprintf('the table %s has the name %s', LoadedCopy::TABLE, $name), fn(): bool => $loaded->recall() === $name, ['VORTEX_STEP_COPY' => $name]),
    );
  }

  /**
   * Finds the copy that was given on the command line.
   *
   * @return string|null
   *   The name or the path, or NULL if none was given.
   */
  protected function findName(): ?string {
    $arguments = array_values(array_filter([$this->input->getArgument('form'), $this->input->getArgument('copy')], is_string(...)));

    if (($arguments[0] ?? '') === 'image') {
      throw new \RuntimeException('Only a dump can be loaded, not a database image.');
    }

    if (($arguments[0] ?? '') === 'dump') {
      array_shift($arguments);
    }

    if (count($arguments) > 1) {
      throw new \RuntimeException(sprintf('Only 1 copy can be loaded, but 2 were given: %s.', implode(' and ', $arguments)));
    }

    if (($arguments[0] ?? NULL) === '') {
      throw new \RuntimeException('The name of the copy is empty.');
    }

    return $arguments[0] ?? NULL;
  }

  /**
   * Finds the dump to load.
   *
   * @param string|null $name
   *   The name or the path that was given, or NULL for the copy that was
   *   pulled last.
   *
   * @return string
   *   The path. Empty if nothing was given and nothing was pulled.
   */
  protected function findPath(?string $name): string {
    if ($name !== NULL && str_contains($name, '/')) {
      return $name;
    }

    $dir = Copy::getDir($this->variables);
    $name ??= Copy::findPulledLast($dir, Dataset::Db);

    return $name === NULL ? '' : rtrim($dir, '/') . '/' . $name;
  }

  /**
   * Checks that the dump can be loaded.
   */
  protected function checkDump(): void {
    if (!file_exists($this->path)) {
      throw new \RuntimeException(sprintf('%s does not exist.', $this->path));
    }

    if (!is_file($this->path)) {
      throw new \RuntimeException(sprintf('%s is not a file.', $this->path));
    }

    $copy = Copy::parse(basename($this->path));

    if ($copy instanceof Copy && $copy->dataset !== Dataset::Db) {
      throw new \RuntimeException(sprintf('%s is a copy of "%s", not of "db".', $this->path, strtolower($copy->dataset->value)));
    }

    CopyWriter::check($this->path);

    // Compressed files and UTF-16 text have null bytes, and SQL text has none.
    $start = (string) file_get_contents($this->path, length: 512);

    if (str_contains($start, "\0")) {
      throw new \RuntimeException(sprintf('%s is not plain SQL. If it is compressed, unpack it first.', $this->path));
    }

    // A failed download can leave an error page in HTML, XML or JSON.
    if (preg_match('/^(?:\xEF\xBB\xBF)?\s*[<{\[]/', $start)) {
      throw new \RuntimeException(sprintf('%s is not plain SQL. It looks like HTML, XML or JSON.', $this->path));
    }
  }

  /**
   * Drops the tables and loads the dump.
   */
  protected function load(): void {
    $options = $this->findClientOptions();

    // A project's script can change the file after the first check.
    $this->checkDump();
    $file = fopen($this->path, 'rb');

    if ($file === FALSE) {
      throw new \RuntimeException(sprintf('%s cannot be read.', $this->path));
    }

    try {
      $this->drush('sql:drop');

      // The container does not have every file of the host, so the host reads
      // the dump.
      $process = $this->runSiteProcess(['/bin/sh', '-c', self::CLIENT_LOAD, 'sh', $options], $file);
    }
    finally {
      fclose($file);
    }

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('Loading %s failed with exit code %d. The database is not complete: load a copy again.', $this->path, $process->getExitCode()));
    }
  }

  /**
   * Finds the options that keep a dump from shell commands and files.
   *
   * @return string
   *   The options, separated by spaces.
   */
  protected function findClientOptions(): string {
    $process = $this->runSiteProcess(['/bin/sh', '-c', self::CLIENT_HELP], is_quiet: TRUE);

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('The database client cannot be used: it failed with exit code %d. Nothing was changed.', $process->getExitCode()));
    }

    $help = $process->getOutput();

    if (!str_contains($help, self::CLIENT_OPTION)) {
      throw new \RuntimeException(sprintf('The database client has no option %s, so a dump could run shell commands. Update the client. Nothing was changed.', self::CLIENT_OPTION));
    }

    $extra = array_filter(self::CLIENT_EXTRA_OPTIONS, fn(string $name): bool => str_contains($help, $name), ARRAY_FILTER_USE_KEY);
    $options = implode(' ', [self::CLIENT_OPTION, self::CLIENT_FILE_OPTION, ...array_values($extra)]);
    $this->output->writeln(sprintf('The database client runs with %s, so the dump cannot run shell commands or read files.', $options));

    return $options;
  }

  /**
   * Checks whether the site's database has tables.
   *
   * @return bool
   *   TRUE if it has at least 1.
   */
  protected function hasTables(): bool {
    return trim($this->drushQuietly('sql:query', 'SHOW TABLES')) !== '';
  }

}
