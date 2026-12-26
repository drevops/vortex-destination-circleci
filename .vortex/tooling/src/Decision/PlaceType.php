<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Decision;

/**
 * A kind of place that data comes from or goes to.
 */
enum PlaceType: string {

  // The project's Production environment.
  case Production = 'production';

  // Any other environment of the project.
  case Environment = 'environment';

  // A depot on FTP or S3.
  case DumpDepot = 'dump-depot';

  // A depot in a container registry.
  case ImageDepot = 'image-depot';

  // A place outside the project that holds a dump or files.
  case Origin = 'origin';

  // A place outside the project that holds a database image.
  case ImageOrigin = 'image-origin';

}
