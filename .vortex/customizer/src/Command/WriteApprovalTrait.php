<?php

declare(strict_types=1);

namespace DrevOps\VortexCustomizer\Command;

use DrevOps\VortexCustomizer\Utils\Tui;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

/**
 * Lets a person approve the answers before any file of the project changes.
 */
trait WriteApprovalTrait {

  const OPTION_DRY_RUN = 'dry-run';

  const OPTION_YES = 'yes';

  /**
   * Exit code of a run that a person cancelled.
   */
  const EXIT_CANCELLED = 10;

  /**
   * Add the options that skip the writing or the question before it.
   */
  protected function addWriteApprovalOptions(): void {
    $this->addOption(static::OPTION_DRY_RUN, NULL, InputOption::VALUE_NONE, 'Show the answers and change nothing.');
    $this->addOption(static::OPTION_YES, 'y', InputOption::VALUE_NONE, 'Write the answers to the project without asking.');
  }

  /**
   * Check whether the run only shows the answers.
   *
   * @param \Symfony\Component\Console\Input\InputInterface $input
   *   The input.
   *
   * @return bool
   *   TRUE when no file may change.
   */
  protected function isDryRun(InputInterface $input): bool {
    return (bool) $input->getOption(static::OPTION_DRY_RUN);
  }

  /**
   * Ask whether the answers may be written.
   *
   * @param \Symfony\Component\Console\Input\InputInterface $input
   *   The input.
   * @param string $dir
   *   The project directory.
   * @param bool $interactive
   *   Whether a person is answering this run.
   *
   * @return bool
   *   TRUE to write. A run without a person is not asked.
   */
  protected function isWriteApproved(InputInterface $input, string $dir, bool $interactive): bool {
    if (!$interactive || $input->getOption(static::OPTION_YES)) {
      return TRUE;
    }

    if (Tui::confirm('Write the answers to the project?', TRUE, sprintf('Files in "%s" will be changed.', $dir))) {
      return TRUE;
    }

    Tui::info('Cancelled. No files were changed.');

    return FALSE;
  }

}
