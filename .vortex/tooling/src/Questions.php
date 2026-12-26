<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling;

use AlexSkrypnyk\Prompty\Prompty;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Prepares the questions to a person.
 */
class Questions {

  /**
   * Draws the questions on the output of a command.
   *
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The command output.
   */
  public static function drawOn(OutputInterface $output): void {
    Prompty::configure(
      ansi: $output->isDecorated(),
      output: fn(string $chunk) => $output->write($chunk, FALSE, OutputInterface::OUTPUT_RAW),
      interactive: TRUE,
    );
  }

}
