<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Notify;

use DrevOps\VortexTooling\Setting;

/**
 * Posts a message through a Slack incoming webhook.
 */
class SlackChannel extends Channel {

  const LABEL = 'Slack';

  const SENDS_BEFORE_DEPLOYMENT = TRUE;

  #[Setting('VORTEX_NOTIFY_SLACK_BRANCHES', 'Branches to post to Slack for. Empty for every branch', option: 'slack-branches')]
  protected array $branches = [];

  #[Setting('VORTEX_NOTIFY_BRANCH', 'Deployed branch')]
  protected string $branch;

  #[Setting('VORTEX_NOTIFY_SLACK_EVENT', 'Event for Slack', fallbacks: ['VORTEX_NOTIFY_EVENT'])]
  protected string $event = 'post_deployment';

  #[Setting('VORTEX_NOTIFY_SLACK_PROJECT', 'Project name', fallbacks: ['VORTEX_NOTIFY_PROJECT', 'VORTEX_PROJECT'])]
  protected string $project;

  #[Setting('VORTEX_NOTIFY_SLACK_LABEL', 'Deployment label in Slack', fallbacks: ['VORTEX_NOTIFY_LABEL'])]
  protected string $label;

  #[Setting('VORTEX_NOTIFY_SLACK_ENVIRONMENT_URL', 'Environment URL in Slack', fallbacks: ['VORTEX_NOTIFY_ENVIRONMENT_URL'])]
  protected string $environmentUrl;

  #[Setting('VORTEX_NOTIFY_SLACK_LOGIN_URL', 'Login URL in Slack. Empty for the login page of the environment', fallbacks: ['VORTEX_NOTIFY_LOGIN_URL'])]
  protected string $loginUrl = '';

  #[Setting('VORTEX_NOTIFY_SLACK_LOG', 'Include the deployment log in the Slack message', fallbacks: ['VORTEX_NOTIFY_LOG'])]
  protected bool $log = FALSE;

  #[Setting('VORTEX_NOTIFY_SLACK_LOG_FILE', 'Log file for Slack. Empty for the collected logs', fallbacks: ['VORTEX_NOTIFY_LOG_FILE'])]
  protected string $logFile = '';

  #[Setting('VORTEX_NOTIFY_SLACK_WEBHOOK', 'URL of the Slack incoming webhook', option: 'slack-webhook')]
  protected string $webhook;

  #[Setting('VORTEX_NOTIFY_SLACK_CHANNEL', 'Slack channel or user, such as "#deployments" or "@jane". Empty for the default of the webhook', option: 'slack-channel')]
  protected string $channel = '';

  #[Setting('VORTEX_NOTIFY_SLACK_USERNAME', 'Name to post as', option: 'slack-username')]
  protected string $username = 'Deployment Bot';

  #[Setting('VORTEX_NOTIFY_SLACK_ICON_EMOJI', 'Emoji to post with', option: 'slack-icon-emoji')]
  protected string $iconEmoji = ':rocket:';

  #[Setting('VORTEX_NOTIFY_SLACK_MESSAGE', 'Template of the text that Slack shows where it cannot show the full message', option: 'slack-message')]
  protected string $message = self::MESSAGE;

  /**
   * {@inheritdoc}
   */
  protected function send(string $deployment_log): void {
    $is_starting = $this->event === 'pre_deployment';
    $event_label = $is_starting ? 'Deployment Starting' : 'Deployment Complete';

    $fields = [
      ['title' => 'Deployment', 'value' => $this->label, 'short' => TRUE],
      ['title' => 'Time', 'value' => $this->getTimestamp(), 'short' => TRUE],
    ];

    // The site is not available before the deployment.
    if (!$is_starting) {
      $site_link = sprintf('<%s|View Site>', $this->environmentUrl);
      $login_link = sprintf('<%s|Login Here>', $this->getLoginUrl());
      $fields[] = ['title' => 'Environment', 'value' => $site_link, 'short' => TRUE];
      $fields[] = ['title' => 'Login', 'value' => $login_link, 'short' => TRUE];
    }

    $attachment = [
      'color' => $is_starting ? '#808080' : 'good',
      'fallback' => $this->replaceTokens($this->message),
      'title' => sprintf('%s: %s', $event_label, $this->project),
      'fields' => $fields,
      'footer' => 'Vortex Deployment',
      'ts' => time(),
    ];

    if ($deployment_log !== '') {
      $attachment['text'] = $deployment_log;
    }

    $data = ['username' => $this->username, 'icon_emoji' => $this->iconEmoji, 'attachments' => [$attachment]];

    if ($this->channel !== '') {
      $data['channel'] = $this->channel;
    }

    $this->print('Webhook        : %s', self::redactUrl($this->webhook));
    $this->print('Channel        : %s', $this->channel === '' ? '<default>' : $this->channel);
    $this->print('Username       : %s', $this->username);
    $this->print('Event          : %s', $event_label);

    $response = $this->http->sendJson('POST', $this->webhook, [], $data);

    if ($response->status !== 200) {
      throw new \RuntimeException(sprintf('Unable to send notification to Slack. HTTP status: %s', $response->describe()));
    }

    $this->print('Slack notification sent successfully.');
  }

}
