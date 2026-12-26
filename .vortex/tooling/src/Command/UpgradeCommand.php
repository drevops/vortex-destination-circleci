<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

/**
 * Brings the project to a newer template version and keeps its answers.
 */
#[AsCommand('upgrade', 'Move to a newer Vortex')]
class UpgradeCommand extends CustomizerCommand {

  /**
   * Option that installs a template that nothing pins.
   */
  const ALLOW_UNVERIFIED_TEMPLATE = 'allow-unverified-template';

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addOption('to', NULL, InputOption::VALUE_REQUIRED, 'Version to move to. The latest one by default');
    $this->addOption('uri', NULL, InputOption::VALUE_REQUIRED, 'Repository to use instead, such as a fork, with an optional #ref');
    $this->addOption(self::ALLOW_UNVERIFIED_TEMPLATE, NULL, InputOption::VALUE_NONE, 'Use a template version that cannot be verified');
  }

  /**
   * {@inheritdoc}
   */
  protected function getVerb(): string {
    return 'update';
  }

  /**
   * {@inheritdoc}
   */
  protected function getPassedOptions(): array {
    return [...parent::getPassedOptions(), 'to', 'uri'];
  }

  /**
   * {@inheritdoc}
   */
  protected function getArguments(bool $is_dry_run): array {
    // This command removes a downloaded customizer, and a local one is kept.
    $arguments = [...parent::getArguments($is_dry_run), '--no-cleanup'];

    if ($this->input->getOption(self::ALLOW_UNVERIFIED_TEMPLATE) === TRUE) {
      $arguments[] = '--' . self::ALLOW_UNVERIFIED_TEMPLATE;
    }

    return $arguments;
  }

}
