<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Notify;

use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\Redactor;
use DrevOps\VortexTooling\Settings;
use DrevOps\VortexTooling\Variables;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Base class of every notification channel.
 *
 * A channel declares its settings as properties with '#[Setting]' attributes.
 * It declares a property of this class again to give it a variable.
 */
abstract class Channel {

  /**
   * Name of the channel in messages.
   */
  const LABEL = '';

  /**
   * Whether the channel also sends before a deployment.
   */
  const SENDS_BEFORE_DEPLOYMENT = FALSE;

  /**
   * Message about a finished deployment, without the log.
   */
  const MESSAGE = "## This is an automated message ##\nSite %project% %label% has been deployed at %timestamp% and is available at %environment_url%.\nLogin at: %login_url%";

  /**
   * Branches to send for. Empty for every branch.
   *
   * @var list<string>
   */
  protected array $branches = [];

  /**
   * The deployed branch.
   */
  protected string $branch = '';

  /**
   * The event, 'pre_deployment' or 'post_deployment'.
   */
  protected string $event = 'post_deployment';

  /**
   * The project name.
   */
  protected string $project = '';

  /**
   * The name of the deployment for people.
   */
  protected string $label = '';

  /**
   * URL of the deployed environment.
   */
  protected string $environmentUrl = '';

  /**
   * URL to log in at. Empty for the environment's login page.
   */
  protected string $loginUrl = '';

  /**
   * Whether to include the deployment log.
   */
  protected bool $log = FALSE;

  /**
   * File with the deployment log. Empty for the collected logs.
   */
  protected string $logFile = '';

  /**
   * The channel's settings.
   */
  protected Settings $settings;

  /**
   * The command output.
   */
  protected OutputInterface $output;

  /**
   * Constructs a channel.
   *
   * @param \DrevOps\VortexTooling\HttpClient $http
   *   The HTTP client.
   */
  public function __construct(protected HttpClient $http) {
    $this->settings = new Settings($this);
  }

  /**
   * Sends the notification.
   *
   * @param string $deployment_log
   *   The deployment log to include. Empty if there is none.
   *
   * @throws \RuntimeException
   *   When the notification was not sent.
   */
  abstract protected function send(string $deployment_log): void;

  /**
   * Gets the channel's settings.
   *
   * @return \DrevOps\VortexTooling\Settings
   *   The settings.
   */
  public function getSettings(): Settings {
    return $this->settings;
  }

  /**
   * Fills the settings, then sends the notification or says why it does not.
   *
   * @param \Symfony\Component\Console\Input\InputInterface $input
   *   The command input.
   * @param \DrevOps\VortexTooling\Variables $variables
   *   The variables.
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The command output.
   * @param string $collected_log
   *   The logs collected for every channel.
   *
   * @throws \RuntimeException
   *   When the settings have problems or the notification was not sent.
   */
  public function notify(InputInterface $input, Variables $variables, OutputInterface $output, string $collected_log): void {
    $this->output = $output;

    $problems = $this->settings->fill($input, $variables);
    $skip_reason = $this->findSkipReason();

    // A channel that does not apply needs no complete settings.
    if ($skip_reason !== '') {
      $this->print($skip_reason);

      return;
    }

    if ($problems !== []) {
      throw new \RuntimeException(implode(PHP_EOL, $problems));
    }

    $this->send($this->readLog($collected_log));
  }

  /**
   * Finds out why the channel does not apply to the deployment.
   *
   * @return string
   *   The reason, or an empty string if the channel applies.
   */
  protected function findSkipReason(): string {
    if ($this->branches !== [] && !in_array($this->branch, $this->branches, TRUE)) {
      return sprintf("Skipped %s notification for branch '%s'.", static::LABEL, $this->branch);
    }

    if ($this->event === 'pre_deployment' && !static::SENDS_BEFORE_DEPLOYMENT) {
      return sprintf('Skipped %s notification for pre_deployment event.', static::LABEL);
    }

    return '';
  }

  /**
   * Reads the deployment log to include.
   *
   * @param string $collected_log
   *   The logs collected for every channel.
   *
   * @return string
   *   The log, or an empty string if there is none or it is turned off.
   */
  protected function readLog(string $collected_log): string {
    if (!$this->log) {
      return '';
    }

    if ($this->logFile === '') {
      return $collected_log;
    }

    return is_file($this->logFile) ? rtrim((string) file_get_contents($this->logFile), "\r\n") : '';
  }

  /**
   * Gets the URL to log in at.
   *
   * @return string
   *   The URL.
   */
  protected function getLoginUrl(): string {
    return $this->loginUrl === '' ? $this->environmentUrl . '/user/login' : $this->loginUrl;
  }

  /**
   * Gets the current time as it is written in messages.
   *
   * @return string
   *   The time.
   */
  protected function getTimestamp(): string {
    return date('d/m/Y H:i:s T');
  }

  /**
   * Replaces the tokens of a template.
   *
   * A token in an inserted value stays as it is.
   *
   * @param string $template
   *   The template, with tokens such as '%project%'.
   * @param array<string, string> $extra
   *   Values of the tokens that only this template has, keyed by token name.
   *
   * @return string
   *   The text.
   */
  protected function replaceTokens(string $template, array $extra = []): string {
    return self::insertTokens($template, $this->getTokens() + $extra);
  }

  /**
   * Gets the values of the tokens that every template has.
   *
   * @return array<string, string>
   *   Values keyed by token name.
   */
  protected function getTokens(): array {
    return [
      'project' => $this->project,
      'label' => $this->label,
      'timestamp' => $this->getTimestamp(),
      'environment_url' => $this->environmentUrl,
      'login_url' => $this->getLoginUrl(),
    ];
  }

  /**
   * Inserts values in place of their tokens, in 1 pass.
   *
   * @param string $template
   *   The template.
   * @param array<string, string> $values
   *   Values keyed by token name.
   *
   * @return string
   *   The text.
   */
  protected static function insertTokens(string $template, array $values): string {
    return strtr($template, array_combine(array_map(static fn(string $token): string => '%' . $token . '%', array_keys($values)), $values));
  }

  /**
   * Hides everything in a URL that can hold a secret.
   *
   * @param string $url
   *   The URL.
   *
   * @return string
   *   The scheme, the host and the port, followed by '***'.
   */
  protected static function redactUrl(string $url): string {
    $parts = parse_url($url) ?: [];

    if (!in_array($parts['scheme'] ?? '', ['http', 'https'], TRUE) || !isset($parts['host'])) {
      return '***';
    }

    return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . '/***';
  }

  /**
   * Prints a line, without the credentials of the URLs in it.
   *
   * @param string $format
   *   Format string for sprintf().
   * @param string|int ...$arguments
   *   Arguments for sprintf().
   */
  protected function print(string $format, string|int ...$arguments): void {
    $text = $arguments === [] ? $format : sprintf($format, ...$arguments);

    $this->output->writeln('       ' . OutputFormatter::escape(Redactor::redactUrls($text)));
  }

}
