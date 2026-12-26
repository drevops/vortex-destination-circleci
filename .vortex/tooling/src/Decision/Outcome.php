<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Decision;

/**
 * What happens to a command.
 */
enum Outcome: string {

  // It runs as it was typed.
  case Run = 'run';

  // It runs in a form that is just as safe.
  case Correct = 'correct';

  // A person has to answer a question first.
  case Ask = 'ask';

  // It does not run.
  case Refuse = 'refuse';

}
