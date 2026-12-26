<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\Step;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputArgument;

/**
 * Prints a command's steps and the project's own scripts for them.
 */
#[AsCommand('show steps', "Print a command's steps, and which ones the project changed")]
class ShowStepsCommand extends VortexCommand {

  /**
   * Marks a step, or the whole command, that has a script.
   */
  const CHANGED = ' [changed]';

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addArgument('name', InputArgument::REQUIRED | InputArgument::IS_ARRAY, 'The command, such as "show variables"');
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->step('print-steps', 'Print the steps', $this->printCommand(...));
  }

  /**
   * Prints the steps of the command that was asked for.
   */
  protected function printCommand(): void {
    $words = $this->input->getArgument('name');
    $name = implode(' ', array_filter(is_array($words) ? $words : [], is_string(...)));
    $command = $this->getApplication()?->find($name);

    if (!$command instanceof VortexCommand) {
      throw new \InvalidArgumentException(sprintf('The command "%s" has no steps.', $name));
    }

    // Bound without validating, because the command's arguments are not known.
    $input = new ArrayInput([]);
    $input->bind($command->getDefinition());
    $problems = $command->prepare($input, $this->output);

    if ($problems !== []) {
      throw new \RuntimeException(sprintf('The steps of "%s" cannot be listed:%s', $name, PHP_EOL . implode(PHP_EOL, $problems)));
    }

    $scripts = $command->getScripts();
    $this->printLines($name . ($scripts->describe() === [] ? '' : self::CHANGED), $scripts->describe());

    foreach ($command->getSteps() as $step) {
      $this->printLines(sprintf('%s: %s%s', $step->name, $step->description, $scripts->describe($step) === [] ? '' : self::CHANGED), [
        ...$this->describeContract($step),
        ...$scripts->describe($step),
      ]);
    }

    $unused = $scripts->findUnused($command->getSteps());

    if ($unused !== []) {
      $this->printLines('Scripts that match no step', $unused);
    }
  }

  /**
   * Describes what a step changes and its contract.
   *
   * @param \DrevOps\VortexTooling\Step $step
   *   The step.
   *
   * @return list<string>
   *   The lines to print.
   */
  protected function describeContract(Step $step): array {
    $lines = $step->changes === '' ? [] : ['changes ' . $step->changes];

    if (!$step->contract instanceof Contract) {
      return $lines;
    }

    if ($step->contract->getGivenNames() !== []) {
      $lines[] = 'given ' . implode(', ', $step->contract->getGivenNames());
    }

    $lines[] = 'must be true after it: ' . $step->contract->ensures;

    return $lines;
  }

  /**
   * Prints a title with indented lines under it.
   *
   * @param string $title
   *   The title.
   * @param list<string> $lines
   *   The lines.
   */
  protected function printLines(string $title, array $lines): void {
    $this->output->writeln(sprintf('<info>%s</info>', OutputFormatter::escape($title)));

    foreach ($lines as $line) {
      $this->output->writeln('  ' . OutputFormatter::escape($line));
    }
  }

}
