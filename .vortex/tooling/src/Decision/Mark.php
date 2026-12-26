<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Decision;

/**
 * Whether data is sanitized.
 */
enum Mark: string {

  case Sanitized = 'sanitized';

  case Raw = 'raw';

}
