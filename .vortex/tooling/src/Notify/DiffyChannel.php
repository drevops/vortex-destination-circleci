<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Notify;

use DrevOps\VortexTooling\Setting;

/**
 * Starts a Diffy visual regression run through GitHub Actions.
 *
 * It sends a 'repository_dispatch' event. The 'test-vr.yml' workflow receives
 * the event and calls Diffy.
 */
class DiffyChannel extends Channel {

  const LABEL = 'Diffy';

  #[Setting('VORTEX_NOTIFY_DIFFY_BRANCHES', 'Branches to run Diffy for. Empty for every branch', option: 'diffy-branches')]
  protected array $branches = [];

  #[Setting('VORTEX_NOTIFY_DIFFY_BRANCH', 'Branch for Diffy', fallbacks: ['VORTEX_NOTIFY_BRANCH'])]
  protected string $branch;

  #[Setting('VORTEX_NOTIFY_DIFFY_EVENT', 'Event for Diffy', fallbacks: ['VORTEX_NOTIFY_EVENT'])]
  protected string $event = 'post_deployment';

  #[Setting('VORTEX_NOTIFY_DIFFY_LABEL', 'Name of the comparison in Diffy', fallbacks: ['VORTEX_NOTIFY_LABEL'])]
  protected string $label;

  #[Setting('VORTEX_NOTIFY_DIFFY_ENVIRONMENT_URL', 'Environment URL to compare', fallbacks: ['VORTEX_NOTIFY_ENVIRONMENT_URL'])]
  protected string $environmentUrl;

  #[Setting(
    'VORTEX_NOTIFY_DIFFY_TOKEN',
    'GitHub token with the "repo" scope',
    option: 'diffy-token',
    fallbacks: ['VORTEX_NOTIFY_GITHUB_TOKEN', 'GITHUB_TOKEN'],
  )]
  protected string $token;

  #[Setting('VORTEX_NOTIFY_DIFFY_REPOSITORY', 'GitHub repository with the workflow, as "owner/name"', option: 'diffy-repository', fallbacks: ['VORTEX_NOTIFY_GITHUB_REPOSITORY'])]
  protected string $repository;

  #[Setting('VORTEX_NOTIFY_DIFFY_SOURCE_ENV', 'Diffy environment to compare with', option: 'diffy-source-env')]
  protected string $sourceEnvironment = 'production';

  #[Setting('VORTEX_NOTIFY_DIFFY_EVENT_TYPE', 'Event type that the workflow listens for', option: 'diffy-event-type')]
  protected string $eventType = 'vr_run';

  /**
   * {@inheritdoc}
   */
  protected function send(string $deployment_log): void {
    $repository = (string) preg_replace(['#^https?://[^/]+/#', '#\.git$#'], '', $this->repository);

    $this->print('Repository      : %s', $repository);
    $this->print('Source env      : %s', $this->sourceEnvironment);
    $this->print('Dispatch event  : %s', $this->eventType);

    // The workflow finds the pull request in the target URL.
    $response = $this->http->sendJson('POST', sprintf('https://api.github.com/repos/%s/dispatches', $repository), [
      'Accept: application/vnd.github.v3+json',
      'Authorization: token ' . $this->token,
      'User-Agent: vortex',
    ], [
      'event_type' => $this->eventType,
      'client_payload' => [
        'branch' => $this->branch,
        'target_url' => $this->environmentUrl,
        'label' => $this->label,
        'source_env' => $this->sourceEnvironment,
      ],
    ]);

    if ($response->status !== 204) {
      throw new \RuntimeException(sprintf('GitHub repository_dispatch failed with HTTP %s.', $response->describe()));
    }

    $this->print('Dispatched the "%s" workflow event.', $this->eventType);
  }

}
