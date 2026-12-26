<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Notify;

use DrevOps\VortexTooling\Notify\Channel;
use DrevOps\VortexTooling\Notify\GithubChannel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the GitHub channel of 'vortex notify'.
 */
#[CoversClass(GithubChannel::class)]
#[CoversClass(Channel::class)]
#[Group('cli')]
class GithubChannelTest extends ChannelTestCase {

  const CHANNELS = 'github';

  const API = 'https://api.github.com/repos/owner/repo/deployments';

  protected function setUp(): void {
    parent::setUp();

    self::envSetMultiple([
      'VORTEX_NOTIFY_GITHUB_TOKEN' => 'ghp_test123456',
      'VORTEX_NOTIFY_GITHUB_REPOSITORY' => 'owner/repo',
      'VORTEX_NOTIFY_GITHUB_ENVIRONMENT_TYPE' => 'production',
    ]);
  }

  public function testBeforeDeployment(): void {
    self::envSet('VORTEX_NOTIFY_GITHUB_EVENT', 'pre_deployment');
    $this->respond(201, '{"id": 123456789}');

    $output = $this->assertNotifies('Repository      : owner/repo', 'Branch (ref)    : main', 'Environment Type: production', 'Created deployment with ID 123456789.');

    $this->assertStringNotContainsString('ghp_test123456', $output);
    $this->assertRequest(0, 'POST', self::API, [
      'Accept: application/vnd.github.v3+json',
      'Authorization: token ghp_test123456',
      'Content-Type: application/json',
      'User-Agent: vortex',
    ]);
    $this->assertSame(['ref' => 'main', 'environment' => 'production', 'auto_merge' => FALSE, 'required_contexts' => []], $this->getRequestData());
  }

  public function testAfterDeployment(): void {
    self::envSet('VORTEX_NOTIFY_BRANCH', 'feature/a&b');
    $this->respond(200, '[{"id": 987654321}, {"id": 123456789}]');
    $this->respond(201, '{"state": "success"}');

    $this->assertNotifies('Deployment ID   : 987654321', 'Marked deployment as finished.');

    $this->assertRequest(0, 'GET', self::API . '?ref=feature%2Fa%26b');
    $this->assertRequest(1, 'POST', self::API . '/987654321/statuses');
    $this->assertSame(['state' => 'success', 'environment_url' => 'https://example.com'], $this->getRequestData(1));
  }

  #[DataProvider('dataProviderEnvironmentType')]
  public function testEnvironmentType(?string $type, string $expected): void {
    self::envUnset('VORTEX_NOTIFY_GITHUB_ENVIRONMENT_TYPE');
    self::envSet('VORTEX_NOTIFY_EVENT', 'pre_deployment');

    if ($type !== NULL) {
      self::envSet('VORTEX_NOTIFY_GITHUB_ENVIRONMENT_TYPE', $type);
    }

    $this->respond(201, '{"id": 123456789}');

    $this->assertNotifies('Environment Type: ' . $expected);
    $this->assertSame($expected, $this->getRequestData()['environment']);
  }

  public static function dataProviderEnvironmentType(): array {
    return [
      'own' => ['PR', 'PR'],
      'the label' => [NULL, 'main-label'],
    ];
  }

  #[DataProvider('dataProviderFailures')]
  public function testFailures(string $event, array $responses, string $expected): void {
    self::envSet('VORTEX_NOTIFY_EVENT', $event);

    foreach ($responses as [$status, $body]) {
      $this->respond($status, $body);
    }

    $this->assertNotifyFails($expected);
  }

  public static function dataProviderFailures(): array {
    return [
      'short ID' => ['pre_deployment', [[200, '{"id": 12345678}']], 'Failed to get a deployment ID for a pre_deployment event. HTTP status: 200. Payload: {"id": 12345678}.'],
      'long ID' => ['pre_deployment', [[200, '{"id": 123456789012}']], 'Failed to get a deployment ID'],
      'refused' => ['pre_deployment', [[409, '']], 'HTTP status: 409. Payload: empty.'],
      'no deployment' => ['post_deployment', [[200, '[]']], 'Failed to find a previous deployment for ref main.'],
      'no update' => ['post_deployment', [[200, '[{"id": 987654321}]'], [200, '{"state": "error"}']], 'Previous deployment was found, but was unable to update the deployment status.'],
    ];
  }

  public function testBranchFilter(): void {
    self::envSetMultiple(['VORTEX_NOTIFY_GITHUB_BRANCHES' => 'main,master', 'VORTEX_NOTIFY_GITHUB_BRANCH' => 'feature/x']);

    $this->assertNotifies("Skipped GitHub notification for branch 'feature/x'.");
    $this->assertSame([], $this->http->requests);
  }

  public function testBranchInFilter(): void {
    self::envSetMultiple(['VORTEX_NOTIFY_GITHUB_BRANCHES' => 'main,develop', 'VORTEX_NOTIFY_EVENT' => 'pre_deployment']);
    $this->respond(201, '{"id": 123456789}');

    $this->assertNotifies('Created deployment');
  }

  #[DataProvider('dataProviderMissing')]
  public function testMissing(string $variable, string $expected): void {
    self::envUnset($variable);

    $this->assertNotifyFails($expected);
    $this->assertSame([], $this->http->requests);
  }

  public static function dataProviderMissing(): array {
    return [
      'token' => ['VORTEX_NOTIFY_GITHUB_TOKEN', 'VORTEX_NOTIFY_GITHUB_TOKEN or GITHUB_TOKEN is required, but it is not set.'],
      'repository' => ['VORTEX_NOTIFY_GITHUB_REPOSITORY', 'VORTEX_NOTIFY_GITHUB_REPOSITORY is required, but it is not set.'],
    ];
  }

  public function testTokenFallback(): void {
    self::envUnset('VORTEX_NOTIFY_GITHUB_TOKEN');
    self::envSetMultiple(['GITHUB_TOKEN' => 'ghp_fallback123', 'VORTEX_NOTIFY_EVENT' => 'pre_deployment']);
    $this->respond(201, '{"id": 123456789}');

    $this->assertNotifies();
    $this->assertArrayHasKey(0, $this->http->requests);
    $this->assertContains('Authorization: token ghp_fallback123', $this->http->requests[0]['headers']);
  }

}
