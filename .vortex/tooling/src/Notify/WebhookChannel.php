<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Notify;

use DrevOps\VortexTooling\HttpClient;
use DrevOps\VortexTooling\Setting;

/**
 * Sends a JSON payload to any URL.
 */
class WebhookChannel extends Channel {

  const LABEL = 'webhook';

  #[Setting('VORTEX_NOTIFY_WEBHOOK_BRANCHES', 'Branches to call the webhook for. Empty for every branch', option: 'webhook-branches', secret: FALSE)]
  protected array $branches = [];

  #[Setting('VORTEX_NOTIFY_BRANCH', 'Deployed branch')]
  protected string $branch;

  #[Setting('VORTEX_NOTIFY_WEBHOOK_EVENT', 'Event for the webhook', secret: FALSE, fallbacks: ['VORTEX_NOTIFY_EVENT'])]
  protected string $event = 'post_deployment';

  #[Setting('VORTEX_NOTIFY_WEBHOOK_PROJECT', 'Project name', secret: FALSE, fallbacks: [
    'VORTEX_NOTIFY_PROJECT',
    'VORTEX_PROJECT',
  ])]
  protected string $project;

  #[Setting('VORTEX_NOTIFY_WEBHOOK_LABEL', 'Deployment label for the webhook', secret: FALSE, fallbacks: ['VORTEX_NOTIFY_LABEL'])]
  protected string $label;

  #[Setting('VORTEX_NOTIFY_WEBHOOK_ENVIRONMENT_URL', 'Environment URL for the webhook', secret: FALSE, fallbacks: ['VORTEX_NOTIFY_ENVIRONMENT_URL'])]
  protected string $environmentUrl;

  #[Setting('VORTEX_NOTIFY_WEBHOOK_LOGIN_URL', 'Login URL for the webhook. Empty for the login page of the environment', secret: FALSE, fallbacks: ['VORTEX_NOTIFY_LOGIN_URL'])]
  protected string $loginUrl = '';

  #[Setting('VORTEX_NOTIFY_WEBHOOK_LOG', 'Include the deployment log in the payload', secret: FALSE, fallbacks: ['VORTEX_NOTIFY_LOG'])]
  protected bool $log = FALSE;

  #[Setting('VORTEX_NOTIFY_WEBHOOK_LOG_FILE', 'Log file for the webhook. Empty for the collected logs', secret: FALSE, fallbacks: ['VORTEX_NOTIFY_LOG_FILE'])]
  protected string $logFile = '';

  #[Setting('VORTEX_NOTIFY_WEBHOOK_URL', 'URL to call', option: 'webhook-url')]
  protected string $url;

  #[Setting('VORTEX_NOTIFY_WEBHOOK_METHOD', 'HTTP method', option: 'webhook-method', secret: FALSE)]
  protected string $method = 'POST';

  #[Setting('VORTEX_NOTIFY_WEBHOOK_RESPONSE_STATUS', 'HTTP status that means success', option: 'webhook-response-status', secret: FALSE)]
  protected int $responseStatus = 200;

  #[Setting('VORTEX_NOTIFY_WEBHOOK_HEADERS', 'HTTP headers, separated with "|"', option: 'webhook-headers')]
  protected string $headers = 'Content-type: application/json';

  #[Setting('VORTEX_NOTIFY_WEBHOOK_MESSAGE', 'Template of the %message% token in the payload', option: 'webhook-message')]
  protected string $message = self::MESSAGE . "\n\n%deployment_log%";

  #[Setting('VORTEX_NOTIFY_WEBHOOK_PAYLOAD', 'JSON payload template', option: 'webhook-payload')]
  protected string $payload = '{"channel": "Channel 1", "message": "%message%", "project": "%project%", "label": "%label%", "timestamp": "%timestamp%", "environment_url": "%environment_url%", "login_url": "%login_url%"}';

  /**
   * {@inheritdoc}
   */
  protected function send(string $deployment_log): void {
    $values = $this->getTokens() + ['deployment_log' => $deployment_log];
    $values['message'] = self::insertTokens($this->message, $values);

    // The template has the quotes around each value.
    $payload = self::insertTokens($this->payload, array_map(static fn(string $value): string => substr(HttpClient::encode($value), 1, -1), $values));

    $headers = array_values(array_filter(array_map(trim(...), explode('|', $this->headers)), static fn(string $header): bool => $header !== ''));

    // A header's value can hold a secret.
    $names = array_map(static fn(string $header): string => trim(explode(':', $header, 2)[0]), $headers);

    $this->print('Webhook URL    : %s', self::redactUrl($this->url));
    $this->print('Method         : %s', $this->method);
    $this->print('Headers        : %s', implode(', ', $names));
    $this->print('Expected status: %d', $this->responseStatus);

    $response = $this->http->request($this->method, $this->url, $headers, $payload);

    if ($response->status !== $this->responseStatus) {
      throw new \RuntimeException(sprintf('Webhook notification failed. Expected status %d but got %s.', $this->responseStatus, $response->describe()));
    }

    $this->print('Webhook notification sent successfully with status %d.', $response->status);
  }

}
