<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\Redactor;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\StepScripts;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Process\Process;

/**
 * Base class of the commands that download the customizer and run it.
 *
 * The customizer asks the questions and changes the files.
 */
abstract class CustomizerCommand extends VortexCommand {

  /**
   * Name of the customizer in the checksums file.
   */
  const ASSET = 'customizer.phar';

  /**
   * Largest customizer to download, in bytes.
   */
  const MAX_CUSTOMIZER_BYTES = 100 * 1024 * 1024;

  /**
   * Largest list of checksums to download, in bytes.
   */
  const MAX_CHECKSUMS_BYTES = 1024 * 1024;

  /**
   * Exit code of the customizer when a person cancels it.
   */
  const EXIT_CANCELLED = 10;

  /**
   * Options that print information about the questions and change nothing.
   */
  const QUERIES = ['schema', 'validate', 'agent-help'];

  #[Setting('VORTEX_CUSTOMIZER_URL', 'URL to download the customizer from', fallbacks: ['VORTEX_INSTALLER_URL'])]
  protected string $url = 'https://www.vortextemplate.com/v2/install';

  #[Setting('VORTEX_CUSTOMIZER_CHECKSUMS_URL', 'URL of the SHA-256 checksums that the download is compared with')]
  protected string $checksumsUrl = 'https://github.com/drevops/vortex/releases/latest/download/SHA256SUMS';

  #[Setting('VORTEX_CUSTOMIZER_PATH', 'Path of a customizer to run instead of a downloaded one', fallbacks: ['VORTEX_INSTALLER_PATH'])]
  protected string $path = '';

  #[Setting('VORTEX_CUSTOMIZER_ALLOW_UNVERIFIED', 'Run a downloaded customizer that has no matching checksum', flags: ['allow-unverified-customizer' => '1'])]
  protected bool $allowUnverified = FALSE;

  /**
   * Path of the downloaded customizer, or NULL before the download.
   */
  protected ?string $downloaded = NULL;

  /**
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   */
  public function __construct(protected HttpClient $http = new HttpClient()) {
    parent::__construct();
  }

  /**
   * Gets the customizer's command that does the work.
   *
   * @return string
   *   The name of the command.
   */
  abstract protected function getVerb(): string;

  /**
   * Gets the names of the options that the customizer gets as they are.
   *
   * @return list<string>
   *   The names of options that take a value.
   */
  protected function getPassedOptions(): array {
    return ['prompts', 'config'];
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addOption('prompts', 'p', InputOption::VALUE_REQUIRED, 'Answers as JSON, or the path of a JSON file. The keys are listed by --schema');
    $this->addOption('config', 'c', InputOption::VALUE_REQUIRED, "The customizer's own settings as JSON, or the path of a JSON file");
    $this->addOption('schema', NULL, InputOption::VALUE_NONE, 'Print the questions as JSON');
    $this->addOption('validate', NULL, InputOption::VALUE_NONE, 'Check the answers of --prompts');
    $this->addOption('agent-help', NULL, InputOption::VALUE_NONE, 'Print instructions for AI agents');
  }

  /**
   * {@inheritdoc}
   */
  protected function startup(): array {
    $problems = parent::startup();

    // The committed '.env' never turns the check off for everybody.
    if ($this->input->getOption('allow-unverified-customizer') !== TRUE && array_key_exists('VORTEX_CUSTOMIZER_ALLOW_UNVERIFIED', $this->variables->committed())) {
      $this->allowUnverified = FALSE;
    }

    return $problems;
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    return new Facts($this->isQuery() ? Operation::Read : Operation::Write, Location::detect($this->variables->all()));
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    if ($this->isQuery()) {
      // The output is data, so the project's scripts print nothing into it.
      $this->scripts = new StepScripts('', (string) $this->getName());

      return;
    }

    if ($this->isAskedByCustomizer() && !$this->hasTerminalOutput()) {
      throw new \RuntimeException('The questions cannot be shown, because the output is not a terminal. Do not redirect it, or give the answers with --prompts.');
    }

    $this->step('get-customizer', 'Get the customizer and check it', function (): void {
      $this->getCustomizer();
    });

    $this->step('customize', $this->getDescription(), function (): void {
      $this->runCustomizer();
    }, changes: "the project's files");
  }

  /**
   * {@inheritdoc}
   */
  protected function runSteps(): void {
    try {
      if ($this->isQuery()) {
        $this->runCustomizer();

        return;
      }

      parent::runSteps();
    }
    finally {
      $this->removeDownloaded();
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function preview(): void {
    try {
      $this->runCustomizer(TRUE);
    }
    finally {
      $this->removeDownloaded();
    }
  }

  /**
   * {@inheritdoc}
   *
   * The customizer asks a person after it has shown the answers. It asks
   * nothing when the answers are given up front, so they are shown here.
   */
  protected function requestApproval(Decision $decision, Facts $facts): ?string {
    // The project's scripts can run before the customizer asks.
    if ($this->isAskedByCustomizer() && !$this->hasScripts()) {
      return NULL;
    }

    $is_approved = FALSE;

    try {
      if (!$this->isQuery() && !$this->isApproved && $this->hasTerminal() && !$this->isAskedByCustomizer()) {
        $this->runCustomizer(TRUE);
      }

      $refusal = parent::requestApproval($decision, $facts);
      $is_approved = $refusal === NULL;

      return $refusal;
    }
    finally {
      if (!$is_approved) {
        $this->removeDownloaded();
      }
    }
  }

  /**
   * Checks whether the run only prints information about the questions.
   *
   * @return bool
   *   TRUE if nothing is changed.
   */
  protected function isQuery(): bool {
    return array_filter(self::QUERIES, fn(string $option): bool => $this->input->getOption($option) === TRUE) !== [];
  }

  /**
   * Checks whether a person answers the customizer's questions.
   *
   * @return bool
   *   TRUE if there is a terminal and no answers were given up front.
   */
  protected function isAskedByCustomizer(): bool {
    return !$this->isQuery() && $this->hasTerminal() && !is_string($this->input->getOption('prompts'));
  }

  /**
   * Checks whether the questions can be shown to a person.
   *
   * @return bool
   *   TRUE if the output is a terminal.
   */
  protected function hasTerminalOutput(): bool {
    return Process::isTtySupported();
  }

  /**
   * Runs the customizer in the project.
   *
   * @param bool $is_dry_run
   *   Whether it only shows the answers.
   */
  protected function runCustomizer(bool $is_dry_run = FALSE): void {
    $command_line = [PHP_BINARY, $this->getCustomizer(), $this->getVerb(), ...$this->getArguments($is_dry_run)];

    // The customizer reads '.env' itself.
    $process = $this->isAskedByCustomizer() ? $this->runInTerminal($command_line) : $this->runProcess($command_line, []);

    if ($process->getExitCode() === self::EXIT_CANCELLED) {
      throw new \RuntimeException('Cancelled. Nothing was changed.');
    }

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('The customizer failed with exit code %d.', $process->getExitCode()));
    }
  }

  /**
   * Gets the arguments of the customizer's command.
   *
   * @param bool $is_dry_run
   *   Whether it only shows the answers.
   *
   * @return list<string>
   *   The arguments.
   */
  protected function getArguments(bool $is_dry_run): array {
    $arguments = [];

    foreach ($this->getPassedOptions() as $name) {
      $value = $this->input->getOption($name);

      if (is_string($value)) {
        $arguments[] = sprintf('--%s=%s', $name, $value);
      }
    }

    if ($this->isQuery()) {
      foreach (self::QUERIES as $name) {
        if ($this->input->getOption($name) === TRUE) {
          $arguments[] = '--' . $name;
        }
      }

      return $arguments;
    }

    $arguments[] = '--destination=' . getcwd();

    if (!$this->isAskedByCustomizer()) {
      $arguments[] = '--no-interaction';
    }

    if ($is_dry_run) {
      $arguments[] = '--dry-run';
    }
    elseif ($this->isApproved || !$this->isAskedByCustomizer()) {
      $arguments[] = '--yes';
    }

    return $arguments;
  }

  /**
   * Runs a program that a person answers in the terminal.
   *
   * @param list<string> $command_line
   *   The program and its arguments.
   *
   * @return \Symfony\Component\Process\Process
   *   The finished process.
   */
  protected function runInTerminal(array $command_line): Process {
    $process = new Process($command_line, timeout: NULL);
    $process->setTty(TRUE);
    $process->run();

    return $process;
  }

  /**
   * Gets the customizer, and downloads it the first time.
   *
   * @return string
   *   The path of the customizer.
   */
  protected function getCustomizer(): string {
    if ($this->path !== '') {
      if (!is_file($this->path)) {
        throw new \RuntimeException(sprintf('The customizer %s does not exist. Check VORTEX_CUSTOMIZER_PATH.', $this->path));
      }

      return $this->path;
    }

    if ($this->downloaded === NULL) {
      // The customizer rewrites the project's files, except those in 'vendor'.
      $dir = getcwd() . '/vendor';

      if (!is_dir($dir) && !@mkdir($dir, 0777, TRUE)) {
        throw new \RuntimeException(sprintf('The directory %s cannot be created.', $dir));
      }

      $this->downloaded = sprintf('%s/vortex-%s.phar', $dir, bin2hex(random_bytes(8)));
      $this->download($this->downloaded);
    }

    return $this->downloaded;
  }

  /**
   * Downloads the customizer and checks it.
   *
   * @param string $path
   *   The path to download to. The file is removed if the check fails.
   */
  protected function download(string $path): void {
    try {
      $response = $this->http->downloadPublic($this->url, $path, self::MAX_CUSTOMIZER_BYTES);

      if (!$response->isOk()) {
        throw new \RuntimeException(sprintf('The customizer could not be downloaded from %s: %s.', Redactor::redactUrls($this->url), $response->describe()));
      }

      $problem = $this->findChecksumProblem($path);

      if ($problem === NULL) {
        return;
      }

      if (!$this->allowUnverified) {
        throw new \RuntimeException($problem . ' It was removed and did not run. To run it anyway, use --allow-unverified-customizer.');
      }

      $this->printWarning($problem . ' It runs because the check is turned off.');
    }
    catch (\Throwable $throwable) {
      $this->removeDownloaded();

      throw $throwable;
    }
  }

  /**
   * Compares the downloaded customizer with its published checksum.
   *
   * The checksums come from another host than the customizer, so changing only
   * 1 of the 2 is noticed.
   *
   * @param string $path
   *   The path of the customizer.
   *
   * @return string|null
   *   What is wrong, or NULL if the checksum matches.
   */
  protected function findChecksumProblem(string $path): ?string {
    $checksums_path = $path . '.sha256';

    try {
      $response = $this->http->downloadPublic($this->checksumsUrl, $checksums_path, self::MAX_CHECKSUMS_BYTES);
      $checksums = $response->isOk() ? (string) file_get_contents($checksums_path) : '';
    }
    finally {
      @unlink($checksums_path);
    }

    $source = Redactor::redactUrls($this->checksumsUrl);

    if (!$response->isOk()) {
      return sprintf('The customizer cannot be verified: %s gave no checksums: %s.', $source, $response->describe());
    }

    if (preg_match('/^([0-9a-f]{64}) [ *]' . preg_quote(self::ASSET, '/') . '\r?$/mi', $checksums, $matches) !== 1) {
      return sprintf('The customizer cannot be verified: %s has no checksum of %s.', $source, self::ASSET);
    }

    if (!hash_equals(strtolower($matches[1]), (string) hash_file('sha256', $path))) {
      return sprintf('The customizer is not the published one: its checksum differs from the one in %s.', $source);
    }

    return NULL;
  }

  /**
   * Removes the downloaded customizer.
   */
  protected function removeDownloaded(): void {
    if ($this->downloaded !== NULL && is_file($this->downloaded)) {
      unlink($this->downloaded);
    }

    $this->downloaded = NULL;
  }

  /**
   * Prints a warning to the error output.
   *
   * @param string $text
   *   The text.
   */
  protected function printWarning(string $text): void {
    $error_output = $this->output instanceof ConsoleOutputInterface ? $this->output->getErrorOutput() : $this->output;
    $error_output->writeln(sprintf('<fg=yellow>%s</>', OutputFormatter::escape($text)));
  }

}
