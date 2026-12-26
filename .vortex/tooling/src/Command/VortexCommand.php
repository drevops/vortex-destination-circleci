<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Decision\Approval;
use DrevOps\VortexTooling\Decision\Decider;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Level;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\Outcome;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\Settings;
use DrevOps\VortexTooling\StartupCheck;
use DrevOps\VortexTooling\Step;
use DrevOps\VortexTooling\Variables;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;

/**
 * Base class of every command.
 *
 * A command declares its settings as properties with '#[Setting]' attributes,
 * returns what is known from collectFacts() and lists its steps in handle().
 */
abstract class VortexCommand extends Command {

  /**
   * Commands that run when the settings have problems, to help fix them.
   */
  const WITHOUT_STARTUP = ['setup', 'check setup', 'check local'];

  /**
   * Commands that may change something without any approval.
   *
   * The decision still gives them a higher level where one is needed.
   */
  const CHANGES_WITHOUT_APPROVAL = [
    'pull db',
    'pull db2',
    'pull files',
    'pull files2',
    'export db',
    'export db2',
    'export files',
    'export files2',
    'drush',
    'exec',
  ];

  #[Setting('VORTEX_YES', 'Approve the command without asking', flags: ['yes' => '1'], shortcuts: ['yes' => 'y'])]
  protected bool $isApproved = FALSE;

  #[Setting('VORTEX_CORRECTION_DELAY', 'Seconds to wait before a corrected command runs', option: 'correction-delay')]
  protected int $correctionDelay = 3;

  /**
   * The command's settings.
   */
  protected Settings $settings;

  /**
   * The variables that the settings are filled from.
   */
  protected Variables $variables;

  /**
   * The command input.
   */
  protected InputInterface $input;

  /**
   * The command output.
   */
  protected OutputInterface $output;

  /**
   * The steps, keyed by name.
   *
   * @var array<string, \DrevOps\VortexTooling\Step>
   */
  protected array $steps = [];

  /**
   * Lists the steps by calling step().
   *
   * The settings are filled when this runs. It must not change anything.
   */
  abstract protected function handle(): void;

  /**
   * Gets the command's settings.
   *
   * @return \DrevOps\VortexTooling\Settings
   *   The settings.
   */
  public function getSettings(): Settings {
    return $this->settings;
  }

  /**
   * Gets every group of settings that the command reads.
   *
   * @return list<\DrevOps\VortexTooling\Settings>
   *   The command's own settings first, then those of its parts.
   */
  public function getAllSettings(): array {
    return [$this->settings];
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this->settings = new Settings($this);
    $this->addOption('dry-run', NULL, InputOption::VALUE_NONE, 'Show what would run, and change nothing');

    $lines = [];

    foreach ($this->getAllSettings() as $settings) {
      $this->getDefinition()->addOptions($settings->createOptions());

      foreach ($settings->all() as $name => $setting) {
        $lines[$setting->variable] ??= $this->describeSetting($setting, $settings->getDefault($name));
      }
    }

    if ($lines !== []) {
      $this->setHelp($this->getDescription() . PHP_EOL . PHP_EOL . '<comment>Settings:</comment>' . PHP_EOL . implode(PHP_EOL, $lines));
    }
  }

  /**
   * Describes a setting for the command's help.
   *
   * @param \DrevOps\VortexTooling\Setting $setting
   *   The setting.
   * @param string|null $default
   *   The default, or NULL if the setting is required.
   *
   * @return string
   *   The formatted text.
   */
  protected function describeSetting(Setting $setting, ?string $default): string {
    $note = match (TRUE) {
      $default === NULL => $setting->isSecret() ? 'Required, secret' : 'Required',
      $setting->isSecret() => 'Secret',
      $default === '' => 'Default: empty',
      default => 'Default: ' . $default,
    };

    if ($setting->fallbacks !== []) {
      $note .= '. Also read from: ' . implode(', ', $setting->fallbacks);
    }

    return sprintf('  <info>%s</info>' . PHP_EOL . '    %s. %s', $setting->variable, OutputFormatter::escape($setting->description), OutputFormatter::escape($note));
  }

  /**
   * Runs the stages, in the same order for every command.
   */
  final protected function execute(InputInterface $input, OutputInterface $output): int {
    $this->input = $input;
    $this->output = $output;
    $this->steps = [];

    $problems = $this->startup();

    if ($problems !== [] && !in_array($this->getName(), self::WITHOUT_STARTUP, TRUE)) {
      return $this->fail(...$problems);
    }

    $is_dry_run = $input->getOption('dry-run') === TRUE;
    $facts = $this->collectFacts();
    $decision = Decider::decide($facts);

    while ($decision->outcome === Outcome::Ask && !$is_dry_run && $this->hasTerminal()) {
      $facts = $this->ask($decision, $facts);

      if (!$facts instanceof Facts) {
        return $this->fail($this->explain($decision));
      }

      $decision = Decider::decide($facts);
    }

    if ($decision->outcome === Outcome::Ask || $decision->outcome === Outcome::Refuse) {
      return $this->fail($this->explain($decision));
    }

    if ($decision->outcome === Outcome::Correct) {
      $command = $this->correct($decision);

      if ($command === NULL) {
        throw new \LogicException(sprintf('The command "%s" cannot be corrected.', $this->getName()));
      }

      $output->writeln(OutputFormatter::escape($this->explain($decision)));
      $output->writeln(['', '  ' . OutputFormatter::escape($command), '']);
    }

    $this->handle();
    $this->checkLevel($decision);

    if ($is_dry_run) {
      $this->printDetails($decision, $facts);
      $this->printSteps();
      $output->writeln(sprintf('Dry run: nothing was changed. The approval level is "%s".', $decision->level->value));

      return self::SUCCESS;
    }

    if ($decision->level === Level::Confirm || $decision->level === Level::Strict) {
      $this->printDetails($decision, $facts);
    }

    if ($this->hasChanges()) {
      $this->printSteps();
    }

    $approval = new Approval($output, $this->hasTerminal(), $this->isApproved, $this->correctionDelay);
    $refusal = $approval->request($decision->level, $facts->environment);

    if ($refusal !== NULL) {
      return $this->fail($refusal);
    }

    $this->runSteps();

    return self::SUCCESS;
  }

  /**
   * Prints problems and stops the command.
   *
   * @param string ...$problems
   *   The problems.
   *
   * @return int
   *   The exit code.
   */
  protected function fail(string ...$problems): int {
    foreach ($problems as $problem) {
      $this->printError('[FAIL] ' . $problem);
    }

    return self::FAILURE;
  }

  /**
   * Fills the settings.
   *
   * @return list<string>
   *   Every problem found, each naming its variable.
   */
  protected function startup(): array {
    $this->variables = Variables::load((string) getcwd());

    $problems = array_merge(StartupCheck::findRefused($this->variables->committed()), $this->settings->fill($this->input, $this->variables));

    // Some commands run although '.env' has a problem. It never approves them,
    // also when a container gets its values as ordinary variables.
    if ($this->input->getOption('yes') !== TRUE && array_key_exists('VORTEX_YES', $this->variables->committed())) {
      $this->isApproved = FALSE;
    }

    if ($this->correctionDelay < 0) {
      $problems[] = sprintf('VORTEX_CORRECTION_DELAY must be 0 or more, but it is "%d".', $this->correctionDelay);
    }

    return $problems;
  }

  /**
   * Prints a line to the error output.
   *
   * @param string $text
   *   The text.
   */
  protected function printError(string $text): void {
    $error_output = $this->output instanceof ConsoleOutputInterface ? $this->output->getErrorOutput() : $this->output;
    $error_output->writeln(sprintf('<fg=red>%s</>', OutputFormatter::escape($text)));
  }

  /**
   * Finds out what the decision and handle() need to know.
   *
   * It must not change anything.
   *
   * @return \DrevOps\VortexTooling\Decision\Facts
   *   The facts. A command that only prints information keeps the default.
   */
  protected function collectFacts(): Facts {
    return new Facts(Operation::Read, Location::detect($this->variables->all()));
  }

  /**
   * Asks a person the question of a decision.
   *
   * @param \DrevOps\VortexTooling\Decision\Decision $decision
   *   The decision, whose reason says what to ask.
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts that led to it.
   *
   * @return \DrevOps\VortexTooling\Decision\Facts|null
   *   The facts with the answer, or NULL without one. The command then stops.
   */
  protected function ask(Decision $decision, Facts $facts): ?Facts {
    return NULL;
  }

  /**
   * Changes the command to its corrected form.
   *
   * @param \DrevOps\VortexTooling\Decision\Decision $decision
   *   The decision, whose reason says what to correct.
   *
   * @return string|null
   *   The corrected command line, or NULL if the command has no other form.
   */
  protected function correct(Decision $decision): ?string {
    return NULL;
  }

  /**
   * Explains why the command does not run as it was typed.
   *
   * @param \DrevOps\VortexTooling\Decision\Decision $decision
   *   The decision.
   *
   * @return string
   *   The explanation.
   */
  protected function explain(Decision $decision): string {
    return (string) $decision->reason?->message();
  }

  /**
   * Checks whether a person can answer questions.
   *
   * @return bool
   *   TRUE if the standard input is a terminal.
   */
  protected function hasTerminal(): bool {
    return $this->input->isInteractive() && stream_isatty(STDIN);
  }

  /**
   * Checks that a command that changes something has an approval level.
   *
   * @param \DrevOps\VortexTooling\Decision\Decision $decision
   *   The decision.
   */
  protected function checkLevel(Decision $decision): void {
    if ($decision->level === Level::None && $this->hasChanges() && !in_array($this->getName(), self::CHANGES_WITHOUT_APPROVAL, TRUE)) {
      throw new \LogicException(sprintf('The command "%s" changes something without an approval.', $this->getName()));
    }
  }

  /**
   * Adds a step.
   *
   * @param string $name
   *   The name, unique in the command.
   * @param string $description
   *   What the step does.
   * @param \Closure $run
   *   The work. It throws an exception to fail the step.
   * @param string $changes
   *   What the step changes, such as 'the database'. Empty if nothing.
   * @param bool $independent
   *   Whether the later steps run even if this one fails.
   */
  protected function step(string $name, string $description, \Closure $run, string $changes = '', bool $independent = FALSE): void {
    if (isset($this->steps[$name])) {
      throw new \LogicException(sprintf('The step "%s" is already defined.', $name));
    }

    $this->steps[$name] = new Step($name, $description, $run, $changes, $independent);
  }

  /**
   * Checks whether any step changes something.
   *
   * @return bool
   *   TRUE if at least 1 step does.
   */
  protected function hasChanges(): bool {
    return array_filter($this->steps, static fn(Step $step): bool => $step->changes !== '') !== [];
  }

  /**
   * Prints where the command runs and which data it moves.
   *
   * @param \DrevOps\VortexTooling\Decision\Decision $decision
   *   The decision.
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   */
  protected function printDetails(Decision $decision, Facts $facts): void {
    $table = new Table($this->output);
    $table->setStyle('compact');

    foreach ($this->describe($decision, $facts) as $label => $value) {
      $table->addRow([$label, OutputFormatter::escape($value)]);
    }

    $table->render();
  }

  /**
   * Describes the command for the person who approves it.
   *
   * @param \DrevOps\VortexTooling\Decision\Decision $decision
   *   The decision.
   * @param \DrevOps\VortexTooling\Decision\Facts $facts
   *   The facts.
   *
   * @return array<string, string>
   *   The details, keyed by label.
   */
  protected function describe(Decision $decision, Facts $facts): array {
    $details = [
      'Command' => 'vortex ' . $this->getName(),
      'Runs on' => $facts->environment === '' ? $facts->location->value : $facts->environment,
    ];

    if ($decision->data instanceof Mark) {
      $details['Data'] = $decision->data === Mark::Raw ? 'real data' : 'sanitized';
    }

    if ($facts->isReplacingProtected() || $decision->level === Level::Strict) {
      $details['Changes'] = sprintf("REPLACES PRODUCTION'S %s", !$facts->dataset->isDatabase() ? 'FILES' : 'DATABASE');
    }

    return $details;
  }

  /**
   * Prints the steps and what each one changes.
   */
  protected function printSteps(): void {
    $table = new Table($this->output);
    $table->setStyle('compact');

    foreach ($this->steps as $step) {
      $table->addRow([
        $step->name,
        OutputFormatter::escape($step->description),
        $step->changes === '' ? '' : OutputFormatter::escape('changes ' . $step->changes),
      ]);
    }

    $table->render();
  }

  /**
   * Runs the steps in order.
   *
   * A failed step stops the command, except an independent one. That one fails
   * the command after the last step.
   */
  protected function runSteps(): void {
    $failed = [];

    foreach ($this->steps as $step) {
      $this->output->writeln(sprintf('<fg=blue>[TASK] %s</>', OutputFormatter::escape($step->description)));

      try {
        ($step->run)();
      }
      catch (\Throwable $throwable) {
        $this->output->writeln(sprintf('<fg=red>[FAIL] %s</>', $step->name));

        if (!$step->independent) {
          throw $throwable;
        }

        $this->printError($throwable->getMessage());
        $failed[] = $step->name;

        continue;
      }

      $this->output->writeln(sprintf('<fg=green>[ OK ] %s</>', $step->name));
    }

    if ($failed !== []) {
      throw new \RuntimeException(sprintf('Failed: %s.', implode(', ', $failed)));
    }
  }

  /**
   * Runs Drush and prints its output as it arrives.
   *
   * @param string ...$arguments
   *   The Drush command and its arguments.
   *
   * @return string
   *   The standard output.
   */
  protected function drush(string ...$arguments): string {
    // Drupal's settings read the variables of '.env' from the environment.
    $process = new Process(['./vendor/bin/drush', '-y', ...$arguments], env: $this->variables->all(), timeout: NULL);

    $process->run(function (string $type, string $data): void {
      $this->output->write($data, FALSE, OutputInterface::OUTPUT_RAW);
    });

    if (!$process->isSuccessful()) {
      // The other arguments can hold secrets.
      throw new \RuntimeException(sprintf('Drush command "%s" failed with exit code %d.', $arguments[0] ?? '', $process->getExitCode()));
    }

    return $process->getOutput();
  }

}
