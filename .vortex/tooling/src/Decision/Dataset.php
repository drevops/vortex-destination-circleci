<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Decision;

/**
 * A body of data that is moved as a unit.
 */
enum Dataset: string {

  case Database = 'db';

  case Files = 'files';

  // The database of a site being migrated.
  case Database2 = 'db2';

  // The files of a site being migrated.
  case Files2 = 'files2';

  /**
   * Checks whether the data is files.
   *
   * @return bool
   *   TRUE for files, FALSE for a database.
   */
  public function isFiles(): bool {
    return $this === self::Files || $this === self::Files2;
  }

  /**
   * Checks whether the data is the site's own.
   *
   * @return bool
   *   FALSE for the data of a site being migrated.
   */
  public function isSiteData(): bool {
    return $this === self::Database || $this === self::Files;
  }

}
