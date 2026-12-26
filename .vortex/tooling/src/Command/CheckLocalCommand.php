<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Redactor;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\Variable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Checks a developer's machine, its containers and whether the site starts.
 *
 * Runs on the host, outside the containers.
 */
#[AsCommand('check local', 'Check this machine, its containers and whether the site starts')]
class CheckLocalCommand extends VortexCommand {

  /**
   * Tools that have to be installed, with where to get each one.
   */
  const TOOLS = [
    'docker' => 'Please install Docker (https://www.docker.com/get-started).',
    'pygmy' => 'Please install Pygmy (https://pygmy.readthedocs.io/).',
    'ahoy' => 'Please install Ahoy (https://ahoy-cli.readthedocs.io/).',
  ];

  /**
   * Checks that '--minimal' turns off.
   */
  const NOT_MINIMAL = ['port', 'pygmy', 'ssh', 'webserver', 'bootstrap'];

  /**
   * Seconds to wait for a tool to report its version.
   */
  const INFO_TIMEOUT = 30;

  #[Setting('VORTEX_CHECK_LOCAL_PREFLIGHT', 'Check only what the containers need to start. 0 also turns --preflight off', flags: ['preflight' => '1'])]
  protected bool $preflight = FALSE;

  #[Setting('VORTEX_CHECK_LOCAL_MINIMAL', 'Check only the tools and the containers', flags: ['minimal' => '1'])]
  protected bool $minimal = FALSE;

  #[Setting('VORTEX_CHECK_LOCAL_TOOLS', '1 or 0: check that the tools are installed', option: 'tools')]
  protected bool $tools = TRUE;

  #[Setting('VORTEX_CHECK_LOCAL_PORT', '1 or 0: check that port 80 is available', option: 'port')]
  protected bool $port = TRUE;

  #[Setting('VORTEX_CHECK_LOCAL_PYGMY', '1 or 0: check that Pygmy is running', option: 'pygmy')]
  protected bool $pygmy = TRUE;

  #[Setting('VORTEX_CHECK_LOCAL_CONTAINERS', '1 or 0: check that the containers are running', option: 'containers')]
  protected bool $containers = TRUE;

  #[Setting('VORTEX_CHECK_LOCAL_SSH', '1 or 0: check the SSH key', option: 'ssh')]
  protected bool $ssh = TRUE;

  #[Setting('VORTEX_CHECK_LOCAL_WEBSERVER', '1 or 0: check that the web server answers', option: 'webserver')]
  protected bool $webserver = TRUE;

  #[Setting('VORTEX_CHECK_LOCAL_BOOTSTRAP', '1 or 0: check that the site starts. Needs the web server check', option: 'bootstrap')]
  protected bool $bootstrap = TRUE;

  #[Setting('VORTEX_SSH_FILE', 'SSH key to check. If empty, the first of id_ed25519, id_ecdsa and id_rsa in ~/.ssh that exists')]
  protected string $sshFile = '';

  /**
   * Whether the run checks anything, so that it reports the result.
   */
  protected bool $isCheck = FALSE;

  /**
   * The home page, or NULL if it was not requested.
   */
  protected ?string $homePage = NULL;

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addOption('info', NULL, InputOption::VALUE_NONE, 'Print the versions for a bug report, with personal details removed');
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $this->isCheck = FALSE;
    $this->homePage = NULL;

    if ($this->input->getOption('info') === TRUE) {
      $this->step('print-info', 'Print the versions', $this->printInfo(...));

      return;
    }

    if ($this->preflight && ($this->isPreflightOff() || !$this->hasTool('pygmy'))) {
      return;
    }

    $this->isCheck = TRUE;
    $checks = $this->findEnabledChecks();

    if (in_array('tools', $checks, TRUE)) {
      $this->step('check-tools', 'Check that the required tools are installed', $this->checkTools(...));
    }

    // On Linux, the port is held by Docker's own proxy process.
    if (in_array('port', $checks, TRUE) && php_uname('s') !== 'Linux') {
      $this->step('check-port', 'Check that port 80 is available', $this->checkPort(...));
    }

    if (in_array('pygmy', $checks, TRUE)) {
      $this->step('check-pygmy', $this->preflight ? 'Check that the Pygmy network and SSH agent are available' : 'Check that Pygmy is running', $this->checkPygmy(...));
    }

    if (in_array('containers', $checks, TRUE)) {
      $this->step('check-containers', 'Check that the containers are running', $this->checkContainers(...));
    }

    if (in_array('ssh', $checks, TRUE)) {
      $this->step('check-ssh', 'Check the SSH key', $this->checkSsh(...));
    }

    if (in_array('webserver', $checks, TRUE)) {
      $this->step('check-webserver', 'Check that the web server answers', $this->checkWebserver(...));

      if (in_array('bootstrap', $checks, TRUE)) {
        $this->step('check-bootstrap', 'Check that the site starts', $this->checkBootstrap(...));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function runSteps(): void {
    parent::runSteps();

    if ($this->isCheck) {
      $this->output->writeln('<fg=green>[ OK ] All required checks have passed.</>');
    }
  }

  /**
   * Checks whether the project turned the pre-flight checks off.
   *
   * @return bool
   *   TRUE if the variable is 0, even when '--preflight' was given.
   */
  protected function isPreflightOff(): bool {
    return $this->variables->get('VORTEX_CHECK_LOCAL_PREFLIGHT')?->value === '0';
  }

  /**
   * Finds the checks to run.
   *
   * @return list<string>
   *   Names of the checks.
   */
  protected function findEnabledChecks(): array {
    $checks = array_keys(array_filter([
      'tools' => $this->tools,
      'port' => $this->port,
      'pygmy' => $this->pygmy,
      'containers' => $this->containers,
      'ssh' => $this->ssh,
      'webserver' => $this->webserver,
      'bootstrap' => $this->bootstrap,
    ]));

    if ($this->preflight) {
      $checks = array_filter($checks, fn(string $check): bool => $check === 'pygmy' || $this->isGiven($check));
    }

    return array_values($this->minimal ? array_diff($checks, self::NOT_MINIMAL) : $checks);
  }

  /**
   * Checks whether a check was turned on or off by name.
   *
   * @param string $check
   *   Name of the check.
   *
   * @return bool
   *   TRUE if its option or variable is set, FALSE if its default applies.
   */
  protected function isGiven(string $check): bool {
    return $this->input->getOption($check) !== NULL || $this->variables->get('VORTEX_CHECK_LOCAL_' . strtoupper($check)) instanceof Variable;
  }

  /**
   * Checks that the tools are installed.
   */
  protected function checkTools(): void {
    $missing = array_filter(self::TOOLS, fn(string $tool): bool => !$this->hasTool($tool), ARRAY_FILTER_USE_KEY);

    if (!isset($missing['docker']) && !$this->runQuietly('docker', 'compose', 'version')->isSuccessful()) {
      $missing[] = 'Please install docker compose (https://docs.docker.com/compose/install/).';
    }

    if ($missing !== []) {
      throw new \RuntimeException(implode(PHP_EOL, $missing));
    }
  }

  /**
   * Checks that nothing but Docker uses port 80.
   */
  protected function checkPort(): void {
    foreach (explode("\n", $this->runQuietly('lsof', '-i', ':80')->getOutput()) as $line) {
      // 'lsof' shortens the process name 'com.docker.backend'.
      if (str_contains($line, 'LISTEN') && !str_contains($line, 'om.docke')) {
        throw new \RuntimeException("Port 80 is occupied by a service other than Docker. Stop this service and run 'pygmy up'.");
      }
    }
  }

  /**
   * Checks that the Pygmy network exists and its services are running.
   */
  protected function checkPygmy(): void {
    if (!$this->docker('network', 'inspect', 'amazeeio-network')->isSuccessful()) {
      throw new \RuntimeException("Pygmy network amazeeio-network does not exist. Run 'pygmy up' to fix.");
    }

    // Docker Compose needs only the network and the SSH agent.
    $services = ['amazeeio-ssh-agent'];

    if (!$this->preflight) {
      array_push($services, 'amazeeio-mailhog', 'amazeeio-haproxy', 'amazeeio-dnsmasq');
    }

    // 'pygmy status' also requests the URL of every known site, which takes
    // seconds per site.
    $status = $this->docker('inspect', '--format', '{{.Name}} {{.State.Running}}', ...$services)->getOutput();
    $running = array_map(trim(...), explode("\n", $status));

    foreach ($services as $service) {
      if (!in_array('/' . $service . ' true', $running, TRUE)) {
        throw new \RuntimeException(sprintf("Pygmy service %s is not running. Run 'pygmy up' or 'pygmy restart' to fix.", $service));
      }
    }
  }

  /**
   * Checks that the containers are running.
   */
  protected function checkContainers(): void {
    $running = array_map(trim(...), explode("\n", $this->docker('compose', 'ps', '--status=running', '--services')->getOutput()));

    foreach (['cli', 'appserver', 'webserver', 'database'] as $service) {
      if (!in_array($service, $running, TRUE)) {
        throw new \RuntimeException(sprintf("%s container is not running. Run 'ahoy up'. Run 'ahoy logs %s' to see error logs.", $service, $service));
      }
    }
  }

  /**
   * Checks the SSH client, the SSH key and its way into the CLI container.
   *
   * The site works without the key, so a problem is only a warning.
   */
  protected function checkSsh(): void {
    $this->checkSshClient();

    $file = $this->sshFile === '' ? $this->findSshFile() : $this->sshFile;
    $this->checkSshKey($file);

    // The status can contain NUL bytes.
    $status = $this->runQuietly('pygmy', 'status');
    $is_added = str_contains(str_replace("\0", '', $status->getOutput() . $status->getErrorOutput()), $file);

    if (!$is_added) {
      $this->warn("SSH key is not added to pygmy. The SSH key will not be available in the CLI container. Run 'pygmy restart' and then 'ahoy up --no-deps --force-recreate cli'.");
    }

    $is_mounted = $this->docker('compose', 'exec', '-T', 'cli', 'bash', '-c', 'grep "^/dev" /etc/mtab | grep -q /tmp/amazeeio_ssh-agent')->isSuccessful();

    if (!$is_mounted) {
      $this->warn('SSH key volume is not mounted into CLI container. Make sure that your "docker-compose.yml" has the following lines for CLI service:');
      $this->note('  volumes_from:');
      $this->note('    - container:amazeeio-ssh-agent');
      $this->note("After adding these lines, run 'ahoy up'.");
    }

    if (!$is_added || !$is_mounted) {
      return;
    }

    if ($this->docker('compose', 'exec', '-T', 'cli', 'bash', '-c', 'ssh-add -l')->isSuccessful()) {
      $this->note('SSH key is available within the CLI container.');
    }
    else {
      $this->warn("SSH key was not added to the container. Run 'ahoy up --no-deps --force-recreate cli'.");
    }
  }

  /**
   * Checks that the SSH client has a post-quantum key exchange.
   */
  protected function checkSshClient(): void {
    $supported = array_map(trim(...), explode("\n", $this->runQuietly('ssh', '-Q', 'kex')->getOutput()));

    if (array_intersect(['mlkem768x25519-sha256', 'sntrup761x25519-sha512', 'sntrup761x25519-sha512@openssh.com'], $supported) !== []) {
      $this->note('Local SSH client supports a post-quantum key exchange.');
    }
    else {
      $this->warn('Local SSH client does not support a post-quantum key exchange. Upgrade OpenSSH to 8.5 or later.');
    }
  }

  /**
   * Checks that the SSH key exists and has a modern type.
   *
   * @param string $file
   *   Path to the key.
   */
  protected function checkSshKey(string $file): void {
    if (!is_file($file)) {
      $this->warn(sprintf('SSH key %s does not exist.', $file));

      return;
    }

    $info = trim($this->runQuietly('ssh-keygen', '-l', '-f', $file)->getOutput());
    $type = preg_match('/\(([^()]+)\)$/', $info, $matches) === 1 ? $matches[1] : '';

    if (in_array($type, ['ED25519', 'ED25519-SK', 'MLDSA44-ED25519'], TRUE)) {
      $this->note(sprintf('SSH key %s is a %s key.', $file, $type));
    }
    elseif (in_array($type, ['RSA', 'DSA', 'ECDSA', 'ECDSA-SK'], TRUE)) {
      $this->warn(sprintf("SSH key %s is a %s key. Rotate it to an Ed25519 key with: ssh-keygen -t ed25519 -C 'you@example.com' -f ~/.ssh/id_ed25519", $file, $type));
    }
    else {
      $this->warn(sprintf('Unable to determine the type of SSH key %s.', $file));
    }
  }

  /**
   * Finds the default SSH key.
   *
   * @return string
   *   The first key that exists, or the path of an Ed25519 key.
   */
  protected function findSshFile(): string {
    $dir = ($this->variables->get('HOME')->value ?? '') . '/.ssh';

    foreach (['id_ed25519', 'id_ecdsa', 'id_rsa'] as $name) {
      if (is_file($dir . '/' . $name)) {
        return $dir . '/' . $name;
      }
    }

    return $dir . '/id_ed25519';
  }

  /**
   * Checks that the web server answers.
   */
  protected function checkWebserver(): void {
    $process = $this->docker('compose', 'exec', '-T', 'cli', 'bash', '-c', 'echo "${LOCALDEV_URL}"');

    if (!$process->isSuccessful()) {
      throw new \RuntimeException("The URL of the site cannot be read from the CLI container. Run 'ahoy up'.");
    }

    $host = trim($process->getOutput());

    if ($host === '') {
      $this->note('Skipped: LOCALDEV_URL is empty in the CLI container.');

      return;
    }

    $url = 'http://' . $host;
    [$status, $body] = $this->request($url);

    // A site without a home page for visitors returns 403.
    if (!in_array($status, [200, 403], TRUE)) {
      throw new \RuntimeException(sprintf('Web server is not accessible at %s.', $url));
    }

    $this->homePage = $body;
    $this->note(sprintf('Web server is running and accessible at %s.', $url));
  }

  /**
   * Checks that the home page comes from a site that started.
   */
  protected function checkBootstrap(): void {
    if ($this->homePage === NULL) {
      $this->note('Skipped: the web server was not checked.');

      return;
    }

    if (!str_contains(strtolower($this->homePage), 'charset=')) {
      throw new \RuntimeException('Website is running, but cannot be bootstrapped. Check web-server configuration.');
    }
  }

  /**
   * Prints the versions of the system and the tools.
   */
  protected function printInfo(): void {
    $system = $this->readOutput('sw_vers') ?: $this->readOutput('lsb_release', '-a') ?: php_uname('s') . ' ' . php_uname('r');

    $sections = [
      'OPERATING SYSTEM' => [$system],
      'DOCKER' => [
        $this->describePath('docker'),
        $this->readOutput('docker', '-v'),
        $this->readOutput('docker', 'info') ?: 'Docker is not running, not installed or did not respond.',
      ],
      'DOCKER COMPOSE V2' => ['Version: ' . ($this->readOutput('docker', 'compose', 'version') ?: 'Docker Compose V2 is not installed.')],
      'DOCKER-COMPOSE V1' => [
        $this->describePath('docker-compose'),
        'Version: ' . ($this->readOutput('docker-compose', 'version') ?: 'Docker Compose V1 is not installed.'),
      ],
      'PYGMY' => [
        $this->describePath('pygmy'),
        'Version: ' . ($this->readOutput('pygmy', 'version') ?: 'Pygmy is not installed or did not respond.'),
      ],
      'AHOY' => [
        $this->describePath('ahoy'),
        'Version: ' . ($this->readOutput('ahoy', '--version') ?: 'Ahoy is not installed or did not respond.'),
      ],
    ];

    $report = 'System information report' . PHP_EOL . PHP_EOL;

    foreach ($sections as $title => $lines) {
      $report .= $title . PHP_EOL . implode(PHP_EOL, array_filter($lines)) . PHP_EOL . PHP_EOL;
    }

    $this->output->write($this->removePersonalDetails($report), FALSE, OutputInterface::OUTPUT_RAW);
  }

  /**
   * Describes where a tool is installed.
   *
   * @param string $tool
   *   Name of the tool.
   *
   * @return string
   *   The line to print.
   */
  protected function describePath(string $tool): string {
    return 'Path to binary: ' . (new ExecutableFinder())->find($tool);
  }

  /**
   * Removes personal details from a report.
   *
   * @param string $report
   *   The report.
   *
   * @return string
   *   The report without names, addresses, identifiers and credentials.
   */
  protected function removePersonalDetails(string $report): string {
    $username = $this->variables->get('USER')->value ?? '';

    if ($username === '' && function_exists('posix_getpwuid')) {
      $username = posix_getpwuid(posix_geteuid())['name'] ?? '';
    }

    $report = Redactor::redactUrls($report);
    // 'docker info' prints the name of the machine and of the registry user.
    $report = (string) preg_replace('/^(\s*(?:Name|Username):).*$/m', '$1 [REDACTED]', $report);
    $report = str_replace($username, '[USERNAME_REDACTED]', $report);
    $report = (string) preg_replace('/ID: [a-f0-9-]{36}/', 'ID: [REDACTED]', $report);
    $report = (string) preg_replace('/[a-f0-9]{40,}/', '[HASH_REDACTED]', $report);

    return (string) preg_replace('/\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}/', '[IP_REDACTED]', $report);
  }

  /**
   * Checks whether a tool is installed.
   *
   * @param string $tool
   *   Name of the tool.
   *
   * @return bool
   *   TRUE if the tool is in the path.
   */
  protected function hasTool(string $tool): bool {
    return (new ExecutableFinder())->find($tool) !== NULL;
  }

  /**
   * Runs Docker, or fails if it is not installed.
   *
   * @param string ...$arguments
   *   The arguments.
   *
   * @return \Symfony\Component\Process\Process
   *   The finished process.
   */
  protected function docker(string ...$arguments): Process {
    if (!$this->hasTool('docker')) {
      throw new \RuntimeException(self::TOOLS['docker']);
    }

    return $this->runQuietly('docker', ...$arguments);
  }

  /**
   * Runs a program and reads what it prints.
   *
   * @param string ...$command
   *   The program and its arguments.
   *
   * @return string
   *   The standard output, or an empty string if the program failed or did not
   *   finish in time.
   */
  protected function readOutput(string ...$command): string {
    $process = $this->createProcess(...$command)->setTimeout(static::INFO_TIMEOUT);

    try {
      $process->run();
    }
    catch (ProcessTimedOutException) {
      return '';
    }

    return $process->isSuccessful() ? rtrim($process->getOutput()) : '';
  }

  /**
   * Runs a program to the end, without printing its output.
   *
   * @param string ...$command
   *   The program and its arguments.
   *
   * @return \Symfony\Component\Process\Process
   *   The finished process.
   */
  protected function runQuietly(string ...$command): Process {
    $process = $this->createProcess(...$command);
    $process->run();

    return $process;
  }

  /**
   * Creates a process that has the project's variables and no time limit.
   *
   * @param string ...$command
   *   The program and its arguments.
   *
   * @return \Symfony\Component\Process\Process
   *   The process, not started.
   */
  protected function createProcess(string ...$command): Process {
    return new Process(array_values($command), env: $this->variables->all(), timeout: NULL);
  }

  /**
   * Requests a page.
   *
   * @param string $url
   *   The URL.
   *
   * @return array{int, string}
   *   The HTTP status, or 0 if there was no answer, and the page.
   */
  protected function request(string $url): array {
    $handle = curl_init($url);
    curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER => TRUE, CURLOPT_FOLLOWLOCATION => TRUE, CURLOPT_TIMEOUT => 5]);
    $body = curl_exec($handle);
    $status = curl_getinfo($handle)['http_code'] ?? 0;

    return [is_int($status) ? $status : 0, is_string($body) ? $body : ''];
  }

  /**
   * Prints what a check found.
   *
   * @param string $message
   *   The message.
   */
  protected function note(string $message): void {
    $this->output->writeln('       ' . OutputFormatter::escape($message));
  }

  /**
   * Prints a problem that does not fail the command.
   *
   * @param string $message
   *   The message.
   */
  protected function warn(string $message): void {
    $this->output->writeln(sprintf('<fg=yellow>[WARN] %s</>', OutputFormatter::escape($message)));
  }

}
