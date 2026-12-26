<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Decision;

/**
 * How much a person has to confirm before a command runs.
 */
enum Level: string {

  // It runs straight away.
  case None = 'none';

  // The corrected command is shown, and runs after a delay.
  case Timeout = 'timeout';

  // A person answers yes or no.
  case Confirm = 'confirm';

  // A person types the environment's name.
  case Strict = 'strict';

}
