<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\HostingCli\AcquiaCli;
use DrevOps\VortexTooling\Setting;

/**
 * Creates the Acquia CLI for a command, with the login of the hosting.
 */
trait AcquiaCliTrait {

  use ToolDownloaderTrait;

  #[Setting('VORTEX_ACLI_VERSION', 'Version of the Acquia CLI to download when it is not installed')]
  protected string $acquiaCliVersion = '2.61.3';

  #[Setting('VORTEX_ACLI_PATH', 'Writable directory to download the Acquia CLI to, and for its temporary configuration')]
  protected string $acquiaCliPath = '.artifacts/tmp';

  #[Setting('VORTEX_HOSTING_ACQUIA_KEY', 'Key of the Acquia Cloud API. Needed only to reach Acquia')]
  protected string $acquiaKey = '';

  #[Setting('VORTEX_HOSTING_ACQUIA_SECRET', 'Secret of the Acquia Cloud API. Needed only to reach Acquia')]
  protected string $acquiaSecret = '';

  #[Setting('VORTEX_HOSTING_ACQUIA_APP_NAME', 'Name of the Acquia application. Needed only to find an environment')]
  protected string $acquiaAppName = '';

  /**
   * Creates the Acquia CLI.
   *
   * @return \DrevOps\VortexTooling\HostingCli\AcquiaCli
   *   The CLI. It finds its executable on its first run.
   */
  protected function createAcquiaCli(): AcquiaCli {
    $login = [
      'VORTEX_HOSTING_ACQUIA_KEY' => $this->acquiaKey,
      'VORTEX_HOSTING_ACQUIA_SECRET' => $this->acquiaSecret,
    ];
    $missing = array_keys($login, '', TRUE);

    if ($missing !== []) {
      throw new \RuntimeException(sprintf('Required to reach Acquia, but without a value: %s.', implode(', ', $missing)));
    }

    return new AcquiaCli($this->output, $this->createToolDownloader(), AcquiaCli::createTool($this->acquiaCliVersion, $this->acquiaCliPath), $this->acquiaKey, $this->acquiaSecret);
  }

}
