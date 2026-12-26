<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Fixtures\Command;

use DrevOps\VortexTooling\Command\AcquiaCliTrait;
use DrevOps\VortexTooling\Command\LagoonCliTrait;
use DrevOps\VortexTooling\Command\SanitizerTrait;
use DrevOps\VortexTooling\Command\VortexCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;

/**
 * A command that uses every downloaded tool, and runs 1 of the hosting CLIs.
 */
#[AsCommand('hosting-cli', 'Run a command of a hosting CLI')]
class HostingCliCommand extends VortexCommand {

  use AcquiaCliTrait;
  use LagoonCliTrait;
  use SanitizerTrait;

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();
    $this->addArgument('hosting', InputArgument::REQUIRED);
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->step('run-cli', 'Run the CLI', function (): void {
      $cli = $this->input->getArgument('hosting') === 'lagoon' ? $this->createLagoonCli() : $this->createAcquiaCli();
      $this->output->writeln((string) json_encode($cli->run('example')));
    });
  }

}
