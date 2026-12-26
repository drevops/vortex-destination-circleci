<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Decision;

/**
 * How a copy of a database is kept.
 */
enum Form: string {

  case Dump = 'dump';

  case Image = 'image';

}
