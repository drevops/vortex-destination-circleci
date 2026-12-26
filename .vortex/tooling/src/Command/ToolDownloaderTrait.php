<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\ToolDownloader;

/**
 * Creates the downloader of a command's tools.
 */
trait ToolDownloaderTrait {

  /**
   * Creates the downloader.
   *
   * @return \DrevOps\VortexTooling\ToolDownloader
   *   The downloader.
   */
  protected function createToolDownloader(): ToolDownloader {
    return new ToolDownloader($this->output);
  }

}
