<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Notify;

use DrevOps\VortexTooling\Setting;

/**
 * Records a deployment marker in New Relic.
 */
class NewrelicChannel extends Channel {

  const LABEL = 'New Relic';

  #[Setting('VORTEX_NOTIFY_NEWRELIC_BRANCHES', 'Branches to record in New Relic. Empty for every branch', option: 'newrelic-branches')]
  protected array $branches = ['main', 'master', 'develop'];

  #[Setting('VORTEX_NOTIFY_BRANCH', 'Deployed branch')]
  protected string $branch;

  #[Setting('VORTEX_NOTIFY_NEWRELIC_EVENT', 'Event for New Relic', fallbacks: ['VORTEX_NOTIFY_EVENT'])]
  protected string $event = 'post_deployment';

  #[Setting('VORTEX_NOTIFY_NEWRELIC_PROJECT', 'Project name', fallbacks: ['VORTEX_NOTIFY_PROJECT', 'VORTEX_PROJECT'])]
  protected string $project = '';

  #[Setting('VORTEX_NOTIFY_NEWRELIC_LABEL', 'Deployment label in New Relic', fallbacks: ['VORTEX_NOTIFY_LABEL'])]
  protected string $label;

  #[Setting('VORTEX_NOTIFY_NEWRELIC_ENVIRONMENT_URL', 'Environment URL in New Relic', fallbacks: ['VORTEX_NOTIFY_ENVIRONMENT_URL'])]
  protected string $environmentUrl;

  #[Setting('VORTEX_NOTIFY_NEWRELIC_LOGIN_URL', 'Login URL in New Relic. Empty for the login page of the environment', fallbacks: ['VORTEX_NOTIFY_LOGIN_URL'])]
  protected string $loginUrl = '';

  #[Setting('VORTEX_NOTIFY_NEWRELIC_SHA', 'Deployed commit in New Relic', fallbacks: ['VORTEX_NOTIFY_SHA'])]
  protected string $sha;

  #[Setting('VORTEX_NOTIFY_NEWRELIC_ENABLED', 'Turn the channel on. Any value except an empty one and 0 does', option: 'newrelic-enabled', fallbacks: ['NEWRELIC_ENABLED'])]
  protected string $enabled = '';

  #[Setting('VORTEX_NOTIFY_NEWRELIC_USER_KEY', 'New Relic user API key', option: 'newrelic-user-key', fallbacks: ['NEWRELIC_USER_KEY'])]
  protected string $userKey;

  #[Setting('VORTEX_NOTIFY_NEWRELIC_APP_NAME', 'Application name in New Relic. Empty for the project and the label', option: 'newrelic-app-name')]
  protected string $appName = '';

  #[Setting('VORTEX_NOTIFY_NEWRELIC_APPID', 'Application ID in New Relic. Empty to find it by name', option: 'newrelic-appid')]
  protected string $appId = '';

  #[Setting('VORTEX_NOTIFY_NEWRELIC_REVISION', 'Revision to record. Empty for the commit', option: 'newrelic-revision')]
  protected string $revision = '';

  #[Setting('VORTEX_NOTIFY_NEWRELIC_DESCRIPTION', 'Description template', option: 'newrelic-description')]
  protected string $description = 'Site %project% %label% has been deployed at %timestamp% and is available at %environment_url%';

  #[Setting('VORTEX_NOTIFY_NEWRELIC_CHANGELOG', 'Changelog to record. Empty for the description', option: 'newrelic-changelog')]
  protected string $changelog = '';

  #[Setting('VORTEX_NOTIFY_NEWRELIC_USER', 'Name of the user who deployed', option: 'newrelic-user', secret: FALSE)]
  protected string $user = 'Deployment robot';

  #[Setting('VORTEX_NOTIFY_NEWRELIC_ENDPOINT', 'URL of the New Relic API', option: 'newrelic-endpoint')]
  protected string $endpoint = 'https://api.newrelic.com/v2';

  /**
   * {@inheritdoc}
   */
  protected function findSkipReason(): string {
    if (in_array($this->enabled, ['', '0'], TRUE)) {
      return 'New Relic is not enabled. Set NEWRELIC_ENABLED or VORTEX_NOTIFY_NEWRELIC_ENABLED in your environment.';
    }

    return parent::findSkipReason();
  }

  /**
   * {@inheritdoc}
   */
  protected function send(string $deployment_log): void {
    $app_name = $this->appName === '' ? $this->project . '-' . $this->label : $this->appName;
    $app_id = $this->appId === '' ? $this->findAppId($app_name) : $this->appId;

    if (!ctype_digit($app_id)) {
      $this->print('Notification skipped: No New Relic application ID found for %s. This is expected for non-configured environments.', $app_name);

      return;
    }

    $revision = $this->revision === '' ? $this->sha : $this->revision;
    $description = $this->replaceTokens($this->description);

    $this->print('App Name         : %s', $app_name);
    $this->print('App ID (resolved): %s', $app_id);
    $this->print('Revision         : %s', $revision);
    $this->print('User             : %s', $this->user);
    $this->print('Endpoint         : %s', $this->endpoint);
    $this->print('Description      : %s', $description);

    $response = $this->http->sendJson('POST', sprintf('%s/applications/%s/deployments.json', $this->endpoint, $app_id), ['Api-Key: ' . $this->userKey], [
      'deployment' => [
        'revision' => $revision,
        'changelog' => $this->changelog === '' ? $description : $this->changelog,
        'description' => $description,
        'user' => $this->user,
      ],
    ]);

    if ($response->status !== 201) {
      throw new \RuntimeException(sprintf('Failed to create a deployment notification for application %s with ID %s. HTTP status: %s', $app_name, $app_id, $response->describe()));
    }

    $this->print('Created deployment notification for application %s with ID %s.', $app_name, $app_id);
  }

  /**
   * Finds the ID of an application by its name.
   *
   * @param string $name
   *   The application name.
   *
   * @return string
   *   The ID, or an empty string if there is no such application.
   *
   * @throws \RuntimeException
   *   When New Relic did not answer the request.
   */
  protected function findAppId(string $name): string {
    $url = sprintf('%s/applications.json?filter[name]=%s&exclude_links=true', $this->endpoint, urlencode($name));
    $response = $this->http->request('GET', $url, ['Api-Key: ' . $this->userKey]);

    if (!$response->isOk()) {
      throw new \RuntimeException(sprintf('Failed to find the New Relic application %s. HTTP status: %s', $name, $response->describe()));
    }

    $applications = $response->decode()['applications'] ?? [];
    $application = is_array($applications) ? reset($applications) : NULL;
    $id = is_array($application) ? $application['id'] ?? '' : '';

    return is_scalar($id) ? (string) $id : '';
  }

}
