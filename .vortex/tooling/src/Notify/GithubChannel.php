<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Notify;

use DrevOps\VortexTooling\Setting;

/**
 * Reports the deployment through the GitHub Deployments API.
 *
 * It creates a deployment before the site is deployed and marks it as finished
 * afterwards.
 *
 * @see https://docs.github.com/en/rest/deployments/deployments
 */
class GithubChannel extends Channel {

  const LABEL = 'GitHub';

  const SENDS_BEFORE_DEPLOYMENT = TRUE;

  #[Setting('VORTEX_NOTIFY_GITHUB_BRANCHES', 'Branches to report to GitHub. Empty for every branch', option: 'github-branches')]
  protected array $branches = [];

  #[Setting('VORTEX_NOTIFY_GITHUB_BRANCH', 'Branch to report to GitHub', fallbacks: ['VORTEX_NOTIFY_BRANCH'])]
  protected string $branch;

  #[Setting('VORTEX_NOTIFY_GITHUB_EVENT', 'Event for GitHub', fallbacks: ['VORTEX_NOTIFY_EVENT'])]
  protected string $event = 'post_deployment';

  #[Setting('VORTEX_NOTIFY_GITHUB_ENVIRONMENT_URL', 'Environment URL in GitHub', fallbacks: ['VORTEX_NOTIFY_ENVIRONMENT_URL'])]
  protected string $environmentUrl;

  #[Setting('VORTEX_NOTIFY_GITHUB_TOKEN', 'GitHub token that can write deployments', option: 'github-token', fallbacks: ['GITHUB_TOKEN'])]
  protected string $token;

  #[Setting('VORTEX_NOTIFY_GITHUB_REPOSITORY', 'GitHub repository, as "owner/name"', option: 'github-repository')]
  protected string $repository;

  /**
   * The name of the environment.
   *
   * An environment for each label keeps the deployment of 1 pull request from
   * marking the deployment of another one as inactive.
   */
  #[Setting('VORTEX_NOTIFY_GITHUB_ENVIRONMENT_TYPE', 'Name of the environment in GitHub', option: 'github-environment-type', fallbacks: ['VORTEX_NOTIFY_LABEL'])]
  protected string $environmentType = 'PR';

  /**
   * {@inheritdoc}
   */
  protected function send(string $deployment_log): void {
    $this->print('Repository      : %s', $this->repository);
    $this->print('Branch (ref)    : %s', $this->branch);
    $this->print('Environment Type: %s', $this->environmentType);
    $this->print('Event           : %s', $this->event);

    if ($this->event === 'pre_deployment') {
      $this->createDeployment();

      return;
    }

    $this->finishDeployment($this->findDeployment());
  }

  /**
   * Creates a deployment.
   */
  protected function createDeployment(): void {
    $response = $this->http->sendJson('POST', $this->createUrl(), $this->createHeaders(), [
      'ref' => $this->branch,
      'environment' => $this->environmentType,
      'auto_merge' => FALSE,
      'required_contexts' => [],
    ]);

    $id = $this->parseId($response->decode());

    if ($id === '') {
      throw new \RuntimeException(sprintf('Failed to get a deployment ID for a %s event. HTTP status: %s. Payload: %s. Wait for GitHub checks to finish and try again.', $this->event, $response->describe(), $response->body ?: 'empty'));
    }

    $this->print('Created deployment with ID %s.', $id);
  }

  /**
   * Finds the latest deployment of the branch.
   *
   * @return string
   *   The deployment ID.
   */
  protected function findDeployment(): string {
    $response = $this->http->request('GET', $this->createUrl('?ref=' . urlencode($this->branch)), $this->createHeaders());
    $deployments = $response->decode();
    $latest = reset($deployments);
    $id = $this->parseId(is_array($latest) ? $latest : []);

    if ($id === '') {
      throw new \RuntimeException(sprintf('Failed to find a previous deployment for ref %s. HTTP status: %s. Payload: %s', $this->branch, $response->describe(), $response->body ?: 'empty'));
    }

    $this->print('Deployment ID   : %s', $id);

    return $id;
  }

  /**
   * Marks a deployment as finished.
   *
   * @param string $id
   *   The deployment ID.
   */
  protected function finishDeployment(string $id): void {
    $response = $this->http->sendJson('POST', $this->createUrl(sprintf('/%s/statuses', $id)), $this->createHeaders(), [
      'state' => 'success',
      'environment_url' => $this->environmentUrl,
    ]);

    if (($response->decode()['state'] ?? '') !== 'success') {
      throw new \RuntimeException(sprintf('Previous deployment was found, but was unable to update the deployment status. HTTP status: %s. Payload: %s', $response->describe(), $response->body ?: 'empty'));
    }

    $this->print('Marked deployment as finished.');
  }

  /**
   * Reads the ID of a deployment.
   *
   * @param array<mixed> $deployment
   *   The deployment.
   *
   * @return string
   *   The ID, or an empty string if there is no valid one.
   */
  protected function parseId(array $deployment): string {
    $id = $deployment['id'] ?? '';

    return is_scalar($id) && preg_match('/^\d{9,11}$/D', (string) $id) === 1 ? (string) $id : '';
  }

  /**
   * Creates a URL of the Deployments API.
   *
   * @param string $suffix
   *   What to add to the URL of the repository's deployments.
   *
   * @return string
   *   The URL.
   */
  protected function createUrl(string $suffix = ''): string {
    return sprintf('https://api.github.com/repos/%s/deployments%s', $this->repository, $suffix);
  }

  /**
   * Creates the headers of a request.
   *
   * @return list<string>
   *   The headers.
   */
  protected function createHeaders(): array {
    // GitHub refuses a request without a user agent.
    return ['Accept: application/vnd.github.v3+json', 'Authorization: token ' . $this->token, 'User-Agent: vortex'];
  }

}
