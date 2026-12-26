<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use AlexSkrypnyk\Prompty\Prompty;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\Variables;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Asks how the project works, and changes its files to match the answers.
 *
 * It never downloads the template.
 */
#[AsCommand('setup', 'Create a project from the template, or change its answers')]
class SetupCommand extends CustomizerCommand {

  #[Setting('VORTEX_SETUP_FRESH', 'Start the site after the setup without asking', flags: ['fresh' => '1'])]
  protected bool $isFresh = FALSE;

  /**
   * {@inheritdoc}
   */
  protected function getVerb(): string {
    return 'configure';
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    parent::handle();

    if ($this->isQuery()) {
      return;
    }

    if ($this->getApplication()?->has('check setup')) {
      $this->step('check-setup', 'Check what is left to set up', $this->checkSetup(...));
    }

    if ($this->canStart()) {
      $this->step('start-site', 'Pull the database and start the site', $this->startSite(...), changes: 'the local site');
    }
    elseif ($this->isFresh) {
      throw new \RuntimeException('--fresh needs the command "vortex pull db" and the "fresh" command in .ahoy.yml.');
    }
  }

  /**
   * Checks whether the project has the commands that start the site.
   *
   * @return bool
   *   TRUE if it does.
   */
  protected function canStart(): bool {
    $commands = is_file('.ahoy.yml') ? (string) file_get_contents('.ahoy.yml') : '';

    return $this->getApplication()?->has('pull db') && preg_match('/^  fresh:/m', $commands) === 1;
  }

  /**
   * Shows what is left to set up.
   *
   * A new project always has something left, so problems do not fail the setup.
   */
  protected function checkSetup(): void {
    if (!$this->runProcess(['./vendor/bin/vortex', 'check', 'setup'], [])->isSuccessful()) {
      $this->printWarning('Some of the setup is left to do. Run "vortex check setup" after it.');
    }
  }

  /**
   * Pulls the database and starts the site, if a person wants it.
   */
  protected function startSite(): void {
    if (!$this->isFresh && !$this->askToStart()) {
      $this->output->writeln('To start the site later, run "vortex pull db" and "ahoy fresh".');

      return;
    }

    // The answers can change how the site gets its database.
    $variables = Variables::load((string) getcwd());

    if ($variables->get('VORTEX_PROVISION_TYPE')?->value !== 'profile') {
      $this->runCommandLine('./vendor/bin/vortex', 'pull', 'db');
    }

    $this->runCommandLine('ahoy', 'fresh');
  }

  /**
   * Asks whether to start the site.
   *
   * @return bool
   *   TRUE if a person said yes. FALSE without a terminal.
   */
  protected function askToStart(): bool {
    if ($this->isApproved || !$this->hasTerminal()) {
      return FALSE;
    }

    Prompty::configure(
      ansi: $this->output->isDecorated(),
      output: fn(string $chunk) => $this->output->write($chunk, FALSE, OutputInterface::OUTPUT_RAW),
      interactive: TRUE,
    );

    return Prompty::confirm('Pull the database and start the site?') === TRUE;
  }

  /**
   * Runs a program that must succeed.
   *
   * @param string ...$command_line
   *   The program and its arguments.
   */
  protected function runCommandLine(string ...$command_line): void {
    $process = $this->runProcess(array_values($command_line), []);

    if (!$process->isSuccessful()) {
      throw new \RuntimeException(sprintf('"%s" failed with exit code %d.', implode(' ', $command_line), $process->getExitCode()));
    }
  }

}
