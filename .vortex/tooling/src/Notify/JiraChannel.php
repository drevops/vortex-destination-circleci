<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Notify;

use DrevOps\VortexTooling\HttpResponse;
use DrevOps\VortexTooling\Setting;

/**
 * Comments on the Jira issue that the branch names.
 *
 * It can also move the issue to another state and assign it to a user.
 */
class JiraChannel extends Channel {

  const LABEL = 'JIRA';

  /**
   * Shortest account ID that Jira gives to a user.
   */
  const ACCOUNT_ID_LENGTH = 24;

  #[Setting('VORTEX_NOTIFY_JIRA_BRANCHES', 'Branches to comment in Jira for. Empty for every branch', option: 'jira-branches')]
  protected array $branches = [];

  #[Setting('VORTEX_NOTIFY_JIRA_BRANCH', 'Branch that names the Jira issue', fallbacks: ['VORTEX_NOTIFY_BRANCH'])]
  protected string $branch;

  #[Setting('VORTEX_NOTIFY_JIRA_EVENT', 'Event for Jira', fallbacks: ['VORTEX_NOTIFY_EVENT'])]
  protected string $event = 'post_deployment';

  #[Setting('VORTEX_NOTIFY_JIRA_PROJECT', 'Project name in Jira', fallbacks: ['VORTEX_NOTIFY_PROJECT', 'VORTEX_PROJECT'])]
  protected string $project;

  #[Setting('VORTEX_NOTIFY_JIRA_LABEL', 'Deployment label in Jira', fallbacks: ['VORTEX_NOTIFY_LABEL'])]
  protected string $label;

  #[Setting('VORTEX_NOTIFY_JIRA_ENVIRONMENT_URL', 'Environment URL in Jira', fallbacks: ['VORTEX_NOTIFY_ENVIRONMENT_URL'])]
  protected string $environmentUrl;

  #[Setting('VORTEX_NOTIFY_JIRA_LOGIN_URL', 'Login URL in Jira. Empty for the login page of the environment', fallbacks: ['VORTEX_NOTIFY_LOGIN_URL'])]
  protected string $loginUrl = '';

  #[Setting('VORTEX_NOTIFY_JIRA_LOG', 'Include the deployment log in the Jira comment', fallbacks: ['VORTEX_NOTIFY_LOG'])]
  protected bool $log = FALSE;

  #[Setting('VORTEX_NOTIFY_JIRA_LOG_FILE', 'Log file for Jira. Empty for the collected logs', fallbacks: ['VORTEX_NOTIFY_LOG_FILE'])]
  protected string $logFile = '';

  #[Setting('VORTEX_NOTIFY_JIRA_USER_EMAIL', 'Email address of the Jira user to comment as', option: 'jira-user-email')]
  protected string $userEmail;

  #[Setting('VORTEX_NOTIFY_JIRA_TOKEN', 'API token of the Jira user', option: 'jira-token')]
  protected string $token;

  #[Setting('VORTEX_NOTIFY_JIRA_ENDPOINT', 'URL of the Jira site, such as "https://your-org.atlassian.net"', option: 'jira-endpoint')]
  protected string $endpoint;

  #[Setting('VORTEX_NOTIFY_JIRA_TRANSITION', 'State to move the issue to. Empty to leave it', option: 'jira-transition')]
  protected string $transition = '';

  #[Setting('VORTEX_NOTIFY_JIRA_ASSIGNEE_EMAIL', 'Email address of the user to assign the issue to. Empty to leave it', option: 'jira-assignee-email')]
  protected string $assigneeEmail = '';

  #[Setting('VORTEX_NOTIFY_JIRA_MESSAGE', 'Comment template. Empty for the built-in comment', option: 'jira-message')]
  protected string $message = '';

  /**
   * {@inheritdoc}
   */
  protected function send(string $deployment_log): void {
    if (preg_match('/([^\/]+\/)?([A-Za-z0-9]+\-\d+)/', $this->branch, $matches) !== 1) {
      $this->print('Branch %s does not contain issue number. Skipped JIRA notification.', $this->branch);

      return;
    }

    $issue = $matches[2];

    $this->print('Issue          : %s', $issue);
    $this->print('Endpoint       : %s', self::redactUrl($this->endpoint));
    $this->print('User email     : %s', $this->userEmail);
    $this->print('Transition     : %s', $this->transition === '' ? '<none>' : $this->transition);
    $this->print('Assignee email : %s', $this->assigneeEmail === '' ? '<none>' : $this->assigneeEmail);

    $this->checkAccess();
    $this->comment($issue, $deployment_log);

    if ($this->transition !== '') {
      $this->moveIssue($issue);
    }

    if ($this->assigneeEmail !== '') {
      $this->assignIssue($issue);
    }
  }

  /**
   * Checks that Jira accepts the user and the token.
   */
  protected function checkAccess(): void {
    $account_id = $this->get('myself')->decode()['accountId'] ?? '';

    if (!$this->isAccountId($account_id)) {
      throw new \RuntimeException('Unable to authenticate');
    }

    $this->print('Authenticated as user with account ID %s.', $account_id);
  }

  /**
   * Posts the comment.
   *
   * @param string $issue
   *   The issue key.
   * @param string $deployment_log
   *   The deployment log to include. Empty if there is none.
   */
  protected function comment(string $issue, string $deployment_log): void {
    $message = $this->message === '' ? $this->createMessage() : $this->createText($this->replaceTokens($this->message));
    $content = [['type' => 'paragraph', 'content' => $message]];

    if ($deployment_log !== '') {
      $content[] = ['type' => 'codeBlock', 'content' => [['type' => 'text', 'text' => $deployment_log]]];
    }

    $document = ['type' => 'doc', 'version' => 1, 'content' => $content];
    $id = $this->sendData('POST', sprintf('issue/%s/comment', $issue), ['body' => $document])->decode()['id'] ?? '';

    if (!$this->isNumber($id)) {
      throw new \RuntimeException('Unable to create a comment');
    }

    $this->print('Posted comment with ID %s.', $id);
  }

  /**
   * Moves the issue to the configured state.
   *
   * @param string $issue
   *   The issue key.
   */
  protected function moveIssue(string $issue): void {
    $path = sprintf('issue/%s/transitions', $issue);
    $transitions = $this->get($path)->decode()['transitions'] ?? [];
    $id = is_array($transitions) ? array_column($transitions, 'id', 'name')[$this->transition] ?? '' : '';

    if (!$this->isNumber($id)) {
      throw new \RuntimeException(sprintf('Unable to retrieve transition ID for %s', $this->transition));
    }

    $response = $this->sendData('POST', $path, ['transition' => ['id' => (string) $id]]);

    if ($response->status !== 204) {
      throw new \RuntimeException(sprintf('Unable to transition issue to %s. HTTP status: %s', $this->transition, $response->describe()));
    }

    $this->print('Transitioned issue to %s.', $this->transition);
  }

  /**
   * Assigns the issue to the configured user.
   *
   * @param string $issue
   *   The issue key.
   */
  protected function assignIssue(string $issue): void {
    $users = $this->get(sprintf('user/assignable/search?query=%s&issueKey=%s', urlencode($this->assigneeEmail), urlencode($issue)))->decode();
    $user = reset($users);
    $account_id = is_array($user) ? $user['accountId'] ?? '' : '';

    if (!$this->isAccountId($account_id)) {
      throw new \RuntimeException(sprintf('Unable to retrieve assignee account ID for %s', $this->assigneeEmail));
    }

    $response = $this->sendData('PUT', sprintf('issue/%s/assignee', $issue), ['accountId' => $account_id]);

    if ($response->status !== 204) {
      throw new \RuntimeException(sprintf('Unable to assign issue to %s. HTTP status: %s', $this->assigneeEmail, $response->describe()));
    }

    $this->print('Assigned issue to %s.', $this->assigneeEmail);
  }

  /**
   * Creates the built-in comment, with links.
   *
   * @return list<array<string, mixed>>
   *   Nodes of the Atlassian Document Format.
   */
  protected function createMessage(): array {
    $link = static fn(string $url): array => [
      'type' => 'text',
      'text' => $url,
      'marks' => [['type' => 'link', 'attrs' => ['href' => $url]]],
    ];

    return [
      ['type' => 'text', 'text' => '## This is an automated message ##'],
      ['type' => 'hardBreak'],
      ['type' => 'hardBreak'],
      ['type' => 'text', 'text' => 'Site ' . $this->project . ' '],
      ['type' => 'text', 'text' => $this->label, 'marks' => [['type' => 'code']]],
      ['type' => 'text', 'text' => ' has been deployed at ' . $this->getTimestamp() . ' and is available at '],
      $link($this->environmentUrl),
      ['type' => 'text', 'text' => '.'],
      ['type' => 'hardBreak'],
      ['type' => 'hardBreak'],
      ['type' => 'text', 'text' => 'Login at: '],
      $link($this->getLoginUrl()),
    ];
  }

  /**
   * Creates a comment from plain text.
   *
   * @param string $text
   *   The text.
   *
   * @return list<array<string, mixed>>
   *   Nodes of the Atlassian Document Format.
   */
  protected function createText(string $text): array {
    $nodes = [];

    foreach (explode("\n", $text) as $index => $line) {
      if ($index > 0) {
        $nodes[] = ['type' => 'hardBreak'];
      }

      // Jira refuses an empty text node.
      if ($line !== '') {
        $nodes[] = ['type' => 'text', 'text' => $line];
      }
    }

    return $nodes;
  }

  /**
   * Gets a resource of the Jira API.
   *
   * @param string $path
   *   The path below the API's root.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response.
   */
  protected function get(string $path): HttpResponse {
    return $this->http->request('GET', $this->createUrl($path), $this->createHeaders());
  }

  /**
   * Sends data to the Jira API.
   *
   * @param string $method
   *   The method.
   * @param string $path
   *   The path below the API's root.
   * @param array<string, mixed> $data
   *   The data.
   *
   * @return \DrevOps\VortexTooling\HttpResponse
   *   The response.
   */
  protected function sendData(string $method, string $path, array $data): HttpResponse {
    return $this->http->sendJson($method, $this->createUrl($path), $this->createHeaders(), $data);
  }

  /**
   * Creates the URL of a resource of the Jira API.
   *
   * @param string $path
   *   The path below the API's root.
   *
   * @return string
   *   The URL.
   */
  protected function createUrl(string $path): string {
    return sprintf('%s/rest/api/3/%s', rtrim($this->endpoint, '/'), $path);
  }

  /**
   * Creates the headers that log in to Jira.
   *
   * @return list<string>
   *   The headers.
   */
  protected function createHeaders(): array {
    return ['Authorization: Basic ' . base64_encode($this->userEmail . ':' . $this->token)];
  }

  /**
   * Checks whether a value from Jira is an account ID.
   *
   * @param mixed $value
   *   The value.
   *
   * @return bool
   *   TRUE if it is.
   *
   * @phpstan-assert-if-true string $value
   */
  protected function isAccountId(mixed $value): bool {
    return is_string($value) && strlen($value) >= self::ACCOUNT_ID_LENGTH;
  }

  /**
   * Checks whether a value from Jira is a number, also as a string.
   *
   * @param mixed $value
   *   The value.
   *
   * @return bool
   *   TRUE if it is.
   *
   * @phpstan-assert-if-true string|int $value
   */
  protected function isNumber(mixed $value): bool {
    return (is_string($value) || is_int($value)) && ctype_digit((string) $value);
  }

}
