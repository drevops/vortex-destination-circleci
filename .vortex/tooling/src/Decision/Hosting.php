<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Decision;

/**
 * The project's hosting provider.
 */
enum Hosting: string {

  case None = 'none';

  case Lagoon = 'lagoon';

  case Acquia = 'acquia';

}
