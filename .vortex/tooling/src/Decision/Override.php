<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Decision;

/**
 * What 'provision' does with an existing database.
 */
enum Override: string {

  // Keeps it, by the setting.
  case Off = 'off';

  // Replaces it, by the setting.
  case On = 'on';

  // Keeps it, by the '--keep-db' option.
  case Keep = 'keep';

}
