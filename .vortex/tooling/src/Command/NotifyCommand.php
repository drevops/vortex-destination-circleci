<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\Notify\Channel;
use DrevOps\VortexTooling\Notify\DeploymentLog;
use DrevOps\VortexTooling\Notify\DiffyChannel;
use DrevOps\VortexTooling\Notify\EmailChannel;
use DrevOps\VortexTooling\Notify\GithubChannel;
use DrevOps\VortexTooling\Notify\JiraChannel;
use DrevOps\VortexTooling\Notify\NewrelicChannel;
use DrevOps\VortexTooling\Notify\SlackChannel;
use DrevOps\VortexTooling\Notify\WebhookChannel;
use DrevOps\VortexTooling\Redactor;
use DrevOps\VortexTooling\Setting;
use DrevOps\VortexTooling\Settings;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;

/**
 * Tells people about a deployment on the channels that are turned on.
 *
 * The settings of each channel are in its class.
 */
#[AsCommand('notify', 'Tell people about a deployment')]
class NotifyCommand extends VortexCommand {

  /**
   * The events that a deployment has.
   */
  const EVENTS = ['pre_deployment', 'post_deployment'];

  /**
   * Names of the channels to use.
   *
   * @var list<string>
   */
  #[Setting('VORTEX_NOTIFY_CHANNELS', 'Channels to use: email, slack, jira, github, newrelic, diffy, webhook', option: 'channels')]
  protected array $enabled = ['email'];

  #[Setting('VORTEX_NOTIFY_EVENT', 'Event to tell about: pre_deployment or post_deployment', option: 'event')]
  protected string $event = 'post_deployment';

  #[Setting('VORTEX_NOTIFY_PROJECT', 'Project name', option: 'project', fallbacks: ['VORTEX_PROJECT'])]
  protected string $project = '';

  #[Setting('VORTEX_NOTIFY_BRANCH', 'Deployed branch', option: 'branch')]
  protected string $branch;

  #[Setting('VORTEX_NOTIFY_SHA', 'Deployed commit', option: 'sha')]
  protected string $sha;

  #[Setting('VORTEX_NOTIFY_PR_NUMBER', 'Pull request number', option: 'pr-number')]
  protected string $prNumber = '';

  #[Setting('VORTEX_NOTIFY_LABEL', 'Name of the deployment for people, such as a branch or "PR-123"', option: 'label')]
  protected string $label;

  #[Setting('VORTEX_NOTIFY_ENVIRONMENT_URL', 'URL of the deployed environment', option: 'environment-url')]
  protected string $environmentUrl;

  #[Setting('VORTEX_NOTIFY_LOGIN_URL', 'URL to log in at. Empty for the login page of the environment', option: 'login-url')]
  protected string $loginUrl = '';

  #[Setting('VORTEX_NOTIFY_LOG', 'Include the deployment log', flags: ['log' => '1'])]
  protected bool $log = FALSE;

  #[Setting('VORTEX_NOTIFY_LOG_DIR', 'Directory to collect the logs from', option: 'log-dir')]
  protected string $logDir = './.logs';

  #[Setting('VORTEX_NOTIFY_LOG_FILE', 'Log file to include. Empty to collect the logs from the directory', option: 'log-file')]
  protected string $logFile = '';

  #[Setting('VORTEX_NOTIFY_SKIP', 'Send nothing. Any value except an empty one and 0 does', flags: ['skip' => '1'])]
  protected string $skip = '';

  /**
   * Every channel, keyed by name.
   *
   * @var array<string, \DrevOps\VortexTooling\Notify\Channel>
   */
  protected array $channels;

  /**
   * The logs to include, or NULL if they are turned off or a file is given.
   */
  protected ?DeploymentLog $deploymentLog = NULL;

  /**
   * Constructs the command.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   */
  public function __construct(HttpClient $http = new HttpClient()) {
    // The parent reads the settings of the channels.
    $this->channels = [
      'email' => new EmailChannel($http),
      'slack' => new SlackChannel($http),
      'jira' => new JiraChannel($http),
      'github' => new GithubChannel($http),
      'newrelic' => new NewrelicChannel($http),
      'diffy' => new DiffyChannel($http),
      'webhook' => new WebhookChannel($http),
    ];

    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  public function getAllSettings(): array {
    $settings = array_map(static fn(Channel $channel): Settings => $channel->getSettings(), $this->channels);

    return [$this->settings, ...array_values($settings)];
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    parent::configure();

    $this->addArgument('channel', InputArgument::OPTIONAL, 'Channels to use instead of the configured ones, separated with commas');
  }

  /**
   * {@inheritdoc}
   */
  protected function startup(): array {
    $problems = parent::startup();
    $argument = $this->input->getArgument('channel');

    if (is_string($argument)) {
      if ($this->input->getOption('channels') !== []) {
        $problems[] = 'Give the channels either as an argument or with --channels, not both.';
      }

      $this->enabled = array_values(array_filter(array_map(trim(...), explode(',', $argument)), static fn(string $name): bool => $name !== ''));
    }

    if (!in_array($this->event, self::EVENTS, TRUE)) {
      $problems[] = sprintf('VORTEX_NOTIFY_EVENT must be 1 of %s, but it is "%s".', implode(', ', self::EVENTS), $this->event);
    }

    foreach (array_diff($this->enabled, array_keys($this->channels)) as $name) {
      $problems[] = sprintf('VORTEX_NOTIFY_CHANNELS has an unknown channel "%s". Use %s.', $name, implode(', ', array_keys($this->channels)));
    }

    return $problems;
  }

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    $this->deploymentLog = $this->log && $this->logFile === '' ? new DeploymentLog($this->logDir) : NULL;

    return parent::collectFacts();
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    if (!in_array($this->skip, ['', '0'], TRUE)) {
      $this->output->writeln('Skipped dispatching notifications.');

      return;
    }

    if ($this->enabled === []) {
      $this->output->writeln('No notification channels specified, skipping notifications.');

      return;
    }

    $this->step('show-deployment', 'Show the deployment', $this->showDeployment(...));

    // A value from the command line reaches the channels as a variable.
    $variables = $this->variables->with($this->settings->findGiven($this->input));
    $collected_log = $this->deploymentLog?->getText() ?? '';

    foreach (array_unique($this->enabled) as $name) {
      $channel = $this->channels[$name];

      $this->step('notify-' . $name, sprintf('Send the %s notification', $channel::LABEL), fn() => $channel->notify($this->input, $variables, $this->output, $collected_log), independent: TRUE);
    }
  }

  /**
   * Prints what the notifications are about.
   */
  protected function showDeployment(): void {
    $log = $this->log ? $this->deploymentLog?->describe() ?? $this->logFile : '<disabled>';

    $lines = [
      'Project        : ' . $this->project,
      'Branch         : ' . $this->branch,
      'SHA            : ' . $this->sha,
      'PR Number      : ' . ($this->prNumber === '' ? '<none>' : $this->prNumber),
      'Label          : ' . $this->label,
      'Environment URL: ' . $this->environmentUrl,
      'Login URL      : ' . ($this->loginUrl === '' ? $this->environmentUrl . '/user/login' : '<custom>'),
      'Deployment log : ' . $log,
      'Event          : ' . $this->event,
      'Channels       : ' . implode(', ', $this->enabled),
    ];

    foreach ($lines as $line) {
      $this->output->writeln('       ' . OutputFormatter::escape(Redactor::redactUrls($line)));
    }
  }

}
