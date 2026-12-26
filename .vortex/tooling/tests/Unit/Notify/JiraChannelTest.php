<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Notify;

use DrevOps\VortexTooling\Notify\Channel;
use DrevOps\VortexTooling\Notify\JiraChannel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the Jira channel of 'vortex notify'.
 */
#[CoversClass(JiraChannel::class)]
#[CoversClass(Channel::class)]
#[Group('cli')]
class JiraChannelTest extends ChannelTestCase {

  const CHANNELS = 'jira';

  const API = 'https://jira.example.com/rest/api/3/';

  const ACCOUNT = '{"accountId": "123456789012345678901234"}';

  const COMMENT = '{"id": "10001"}';

  protected function setUp(): void {
    parent::setUp();

    self::envSetMultiple([
      'VORTEX_NOTIFY_JIRA_PROJECT' => 'jira-project',
      'VORTEX_NOTIFY_JIRA_USER_EMAIL' => 'user@example.com',
      'VORTEX_NOTIFY_JIRA_TOKEN' => 'test-token-123',
      'VORTEX_NOTIFY_JIRA_BRANCH' => 'feature/TEST-123-test-feature',
      'VORTEX_NOTIFY_JIRA_LABEL' => 'TEST-123',
      'VORTEX_NOTIFY_JIRA_LOGIN_URL' => 'https://example.com/login',
      'VORTEX_NOTIFY_JIRA_ENDPOINT' => 'https://jira.example.com',
    ]);
  }

  public function testComment(): void {
    $this->respond(200, self::ACCOUNT);
    $this->respond(201, self::COMMENT);

    $output = $this->assertNotifies('Issue          : TEST-123', 'Posted comment with ID 10001.');

    $this->assertStringNotContainsString('test-token-123', $output);

    $headers = ['Authorization: Basic ' . base64_encode('user@example.com:test-token-123'), 'Content-Type: application/json'];
    $this->assertCount(2, $this->http->requests);
    $this->assertRequest(0, 'GET', self::API . 'myself');
    $this->assertContains($headers[0], $this->http->requests[0]['headers']);
    $this->assertRequest(1, 'POST', self::API . 'issue/TEST-123/comment', $headers);

    $body = $this->getRequestData(1)['body'];
    $this->assertIsArray($body);
    $this->assertSame(['doc', 1], [$body['type'], $body['version']]);
    $this->assertStringMatchesFormat("## This is an automated message ##\n\nSite jira-project TEST-123 has been deployed at %s and is available at https://example.com.\n\nLogin at: https://example.com/login", $this->getCommentText());
    $this->assertStringContainsString('{"type":"link","attrs":{"href":"https://example.com/login"}}', (string) $this->http->requests[1]['body']);
  }

  public function testCustomMessage(): void {
    self::envSet('VORTEX_NOTIFY_JIRA_MESSAGE', "Custom deployment of %project%\n\nto %label%");
    $this->respond(200, self::ACCOUNT);
    $this->respond(201, self::COMMENT);

    $this->assertNotifies();

    $this->assertSame("Custom deployment of jira-project\n\nto TEST-123", $this->getCommentText());
    $this->assertStringNotContainsString('"text":""', (string) $this->http->requests[1]['body']);
  }

  public function testTransitionAndAssignee(): void {
    self::envSetMultiple([
      'VORTEX_NOTIFY_JIRA_TRANSITION' => 'In Review',
      'VORTEX_NOTIFY_JIRA_ASSIGNEE_EMAIL' => 'assignee@example.com',
      'VORTEX_NOTIFY_JIRA_ENDPOINT' => 'https://jira.example.com/',
    ]);
    $this->respond(200, self::ACCOUNT);
    $this->respond(201, self::COMMENT);
    $this->respond(200, '{"transitions": [{"id": "31", "name": "Done"}, {"id": "41", "name": "In Review"}]}');
    $this->respond(204);
    $this->respond(200, '[{"accountId": "987654321098765432109876"}]');
    $this->respond(204);

    $this->assertNotifies('Posted comment with ID 10001.', 'Transitioned issue to In Review.', 'Assigned issue to assignee@example.com.');

    $this->assertRequest(2, 'GET', self::API . 'issue/TEST-123/transitions');
    $this->assertRequest(3, 'POST', self::API . 'issue/TEST-123/transitions');
    $this->assertSame(['transition' => ['id' => '41']], $this->getRequestData(3));
    $this->assertRequest(4, 'GET', self::API . 'user/assignable/search?query=assignee%40example.com&issueKey=TEST-123');
    $this->assertRequest(5, 'PUT', self::API . 'issue/TEST-123/assignee');
    $this->assertSame(['accountId' => '987654321098765432109876'], $this->getRequestData(5));
  }

  #[DataProvider('dataProviderFailures')]
  public function testFailures(array $variables, array $responses, string $expected): void {
    self::envSetMultiple($variables);

    foreach ($responses as [$status, $body]) {
      $this->respond($status, $body);
    }

    $this->assertNotifyFails($expected);
    $this->assertCount(count($responses), $this->http->requests);
  }

  public static function dataProviderFailures(): array {
    $account = [200, self::ACCOUNT];
    $commented = [$account, [201, self::COMMENT]];
    $transition = ['VORTEX_NOTIFY_JIRA_TRANSITION' => 'In Review'];
    $assignee = ['VORTEX_NOTIFY_JIRA_ASSIGNEE_EMAIL' => 'a@example.com'];

    return [
      'login: no account' => [[], [[200, '{"email": "user@example.com"}']], 'Unable to authenticate'],
      'login: empty body' => [[], [[200, '']], 'Unable to authenticate'],
      'login: short account' => [[], [[200, '{"accountId": "short"}']], 'Unable to authenticate'],
      'login: refused' => [[], [[401, self::ACCOUNT]], 'Unable to authenticate'],
      'comment: status' => [[], [$account, [400, 'Bad Request']], 'Unable to create a comment'],
      'comment: no ID' => [[], [$account, [201, '{"created": "2024-01-01"}']], 'Unable to create a comment'],
      'comment: empty body' => [[], [$account, [201, '']], 'Unable to create a comment'],
      'comment: not a number' => [[], [$account, [201, '{"id": "invalid"}']], 'Unable to create a comment'],
      'transition: none' => [$transition, [...$commented, [200, '{"transitions": []}']], 'Unable to retrieve transition ID for In Review'],
      'transition: empty body' => [$transition, [...$commented, [200, '']], 'Unable to retrieve transition ID'],
      'transition: not a list' => [$transition, [...$commented, [200, '{"transitions": "invalid"}']], 'Unable to retrieve transition ID'],
      'transition: no ID' => [$transition, [...$commented, [200, '{"transitions": [{"name": "In Review"}]}']], 'Unable to retrieve transition ID'],
      'transition: not a number' => [$transition, [...$commented, [200, '{"transitions": [{"id": "invalid", "name": "In Review"}]}']], 'Unable to retrieve transition ID'],
      'transition: refused' => [$transition, [...$commented, [200, '{"transitions": [{"id": "41", "name": "In Review"}]}'], [400, 'Bad Request']], 'Unable to transition issue to In Review. HTTP status: 400'],
      'assignee: not a list' => [$assignee, [...$commented, [200, '{"error": "invalid"}']], 'Unable to retrieve assignee account ID for a@example.com'],
      'assignee: none' => [$assignee, [...$commented, [200, '[]']], 'Unable to retrieve assignee account ID'],
      'assignee: no account' => [$assignee, [...$commented, [200, '[{"emailAddress": "a@example.com"}]']], 'Unable to retrieve assignee account ID'],
      'assignee: short account' => [$assignee, [...$commented, [200, '[{"accountId": "short"}]']], 'Unable to retrieve assignee account ID'],
      'assignee: refused' => [$assignee, [...$commented, [200, '[{"accountId": "987654321098765432109876"}]'], [400, '']], 'Unable to assign issue to a@example.com. HTTP status: 400'],
    ];
  }

  #[DataProvider('dataProviderSkipped')]
  public function testSkipped(array $variables, string $expected): void {
    self::envSetMultiple($variables);

    $this->assertNotifies($expected);
    $this->assertSame([], $this->http->requests);
  }

  public static function dataProviderSkipped(): array {
    return [
      'before the deployment' => [['VORTEX_NOTIFY_JIRA_EVENT' => 'pre_deployment'], 'Skipped JIRA notification for pre_deployment event.'],
      'own branch comes before the generic one' => [['VORTEX_NOTIFY_JIRA_BRANCHES' => 'main,master', 'VORTEX_NOTIFY_BRANCH' => 'main'], "Skipped JIRA notification for branch 'feature/TEST-123-test-feature'."],
      'no issue number' => [['VORTEX_NOTIFY_JIRA_BRANCH' => 'main'], 'Branch main does not contain issue number. Skipped JIRA notification.'],
    ];
  }

  public function testBranchInFilter(): void {
    self::envSet('VORTEX_NOTIFY_JIRA_BRANCHES', 'main,feature/TEST-123-test-feature');
    $this->respond(200, self::ACCOUNT);
    $this->respond(201, self::COMMENT);

    $this->assertNotifies('Posted comment');
  }

  #[DataProvider('dataProviderMissing')]
  public function testMissing(array $unset, string $expected): void {
    self::envUnsetMultiple($unset);

    $this->assertNotifyFails($expected);
    $this->assertSame([], $this->http->requests);
  }

  public static function dataProviderMissing(): array {
    return [
      'project' => [['VORTEX_NOTIFY_JIRA_PROJECT', 'VORTEX_NOTIFY_PROJECT'], 'VORTEX_NOTIFY_JIRA_PROJECT or'],
      'user' => [['VORTEX_NOTIFY_JIRA_USER_EMAIL'], 'VORTEX_NOTIFY_JIRA_USER_EMAIL is required'],
      'token' => [['VORTEX_NOTIFY_JIRA_TOKEN'], 'VORTEX_NOTIFY_JIRA_TOKEN is required'],
      'endpoint' => [['VORTEX_NOTIFY_JIRA_ENDPOINT'], 'VORTEX_NOTIFY_JIRA_ENDPOINT is required'],
    ];
  }

  public function testFallbacks(): void {
    self::envUnsetMultiple(['VORTEX_NOTIFY_JIRA_PROJECT', 'VORTEX_NOTIFY_JIRA_BRANCH', 'VORTEX_NOTIFY_JIRA_LABEL', 'VORTEX_NOTIFY_JIRA_LOGIN_URL']);
    self::envSet('VORTEX_NOTIFY_BRANCH', 'feature/PROJ-456-fallback');
    $this->respond(200, self::ACCOUNT);
    $this->respond(201, self::COMMENT);

    $this->assertNotifies('Issue          : PROJ-456');

    $this->assertStringMatchesFormat("%aSite test-project main-label has been%aLogin at: https://example.com/user/login", $this->getCommentText());
  }

  #[DataProvider('dataProviderIssueFormats')]
  public function testIssueFormats(string $branch, string $expected): void {
    self::envSet('VORTEX_NOTIFY_JIRA_BRANCH', $branch);
    $this->respond(200, self::ACCOUNT);
    $this->respond(201, self::COMMENT);

    $this->assertNotifies('Issue          : ' . $expected);
    $this->assertRequest(1, 'POST', self::API . 'issue/' . $expected . '/comment');
  }

  public static function dataProviderIssueFormats(): array {
    return [
      'uppercase' => ['ABC-123', 'ABC-123'],
      'lowercase' => ['abc-456', 'abc-456'],
      'mixed case' => ['AbC-789', 'AbC-789'],
      '1 digit' => ['PROJ-1', 'PROJ-1'],
      'many digits' => ['KEY-123456', 'KEY-123456'],
      'digits in the project' => ['P1R2-999', 'P1R2-999'],
      'prefix' => ['feature/XYZ-111', 'XYZ-111'],
      'prefix and suffix' => ['feature/DEF-222-description', 'DEF-222'],
    ];
  }

  public function testLog(): void {
    self::envSetMultiple(['VORTEX_NOTIFY_JIRA_LOG' => '1', 'VORTEX_NOTIFY_JIRA_LOG_FILE' => $this->createLog("line one\nline two\n")]);
    $this->respond(200, self::ACCOUNT);
    $this->respond(201, self::COMMENT);

    $this->assertNotifies();

    $this->assertStringContainsString('{"type":"codeBlock","content":[{"type":"text","text":"line one\nline two"}]}', (string) $this->http->requests[1]['body']);
  }

  /**
   * Gets the text of the comment's first paragraph.
   */
  protected function getCommentText(): string {
    /** @var array{body: array{content: list<array{content: list<array{text?: string}>}>}} $data */
    $data = $this->getRequestData(1);

    return implode('', array_map(static fn(array $node): string => $node['text'] ?? "\n", $data['body']['content'][0]['content']));
  }

}
