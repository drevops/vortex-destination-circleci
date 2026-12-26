<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Decision;

/**
 * Whether an environment, a depot or an origin can be used.
 */
enum Reach: string {

  // It exists, and the login here reaches it.
  case Available = 'available';

  // The login or the keys here do not reach it.
  case Denied = 'denied';

  // The hosting has no such environment.
  case Missing = 'missing';

  // Several environments match the name.
  case Ambiguous = 'ambiguous';

  // The settings do not define it.
  case NotConfigured = 'not-configured';

}
