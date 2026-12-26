<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Notify;

use DrevOps\VortexTooling\Notify\Channel;
use DrevOps\VortexTooling\Notify\NewrelicChannel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the New Relic channel of 'vortex notify'.
 */
#[CoversClass(NewrelicChannel::class)]
#[CoversClass(Channel::class)]
#[Group('cli')]
class NewrelicChannelTest extends ChannelTestCase {

  const CHANNELS = 'newrelic';

  const API = 'https://api.newrelic.com/v2/';

  protected function setUp(): void {
    parent::setUp();

    self::envSetMultiple([
      'VORTEX_NOTIFY_NEWRELIC_ENABLED' => 'true',
      'VORTEX_NOTIFY_NEWRELIC_PROJECT' => 'newrelic-project',
      'VORTEX_NOTIFY_NEWRELIC_USER_KEY' => 'NRAK-TEST123456',
      'VORTEX_NOTIFY_NEWRELIC_LABEL' => 'main',
      'VORTEX_NOTIFY_NEWRELIC_APPID' => '12345678',
    ]);
  }

  public function testDefaults(): void {
    $this->respond(201, '{"deployment": {"id": 999}}');

    $output = $this->assertNotifies('App Name         : newrelic-project-main', 'App ID (resolved): 12345678', 'Revision         : abc123def456', 'Created deployment notification for application newrelic-project-main with ID 12345678.');

    $this->assertStringNotContainsString('NRAK-TEST123456', $output);
    $this->assertRequest(0, 'POST', self::API . 'applications/12345678/deployments.json', ['Api-Key: NRAK-TEST123456', 'Content-Type: application/json']);

    $deployment = $this->getDeployment();
    $this->assertSame('abc123def456', $deployment['revision']);
    $this->assertSame('Deployment robot', $deployment['user']);
    $this->assertSame($deployment['description'], $deployment['changelog']);
    $this->assertIsString($deployment['description']);
    $this->assertStringMatchesFormat('Site newrelic-project main has been deployed at %s and is available at https://example.com', $deployment['description']);
  }

  public function testCustomSettings(): void {
    self::envSetMultiple([
      'VORTEX_NOTIFY_NEWRELIC_REVISION' => 'v1.2.3',
      'VORTEX_NOTIFY_NEWRELIC_USER' => 'Deploy Bot',
      'VORTEX_NOTIFY_NEWRELIC_DESCRIPTION' => '%project% deployed to %label%',
      'VORTEX_NOTIFY_NEWRELIC_CHANGELOG' => 'Fixed a bug',
      'VORTEX_NOTIFY_NEWRELIC_ENDPOINT' => 'https://api.eu.newrelic.com/v2',
    ]);
    $this->respond(201);

    $this->assertNotifies('Endpoint         : https://api.eu.newrelic.com/v2', 'Revision         : v1.2.3');

    $this->assertRequest(0, 'POST', 'https://api.eu.newrelic.com/v2/applications/12345678/deployments.json');
    $this->assertSame(['revision' => 'v1.2.3', 'changelog' => 'Fixed a bug', 'description' => 'newrelic-project deployed to main', 'user' => 'Deploy Bot'], $this->getDeployment());
  }

  public function testFoundAppId(): void {
    self::envUnset('VORTEX_NOTIFY_NEWRELIC_APPID');
    self::envSet('VORTEX_NOTIFY_NEWRELIC_APP_NAME', 'test app');
    $this->respond(200, '{"applications": [{"id": 87654321, "name": "test app"}]}');
    $this->respond(201);

    $this->assertNotifies('App ID (resolved): 87654321');

    $this->assertRequest(0, 'GET', self::API . 'applications.json?filter[name]=test+app&exclude_links=true', ['Api-Key: NRAK-TEST123456']);
    $this->assertRequest(1, 'POST', self::API . 'applications/87654321/deployments.json');
  }

  #[DataProvider('dataProviderNoAppId')]
  public function testNoAppId(string $body): void {
    self::envUnset('VORTEX_NOTIFY_NEWRELIC_APPID');
    $this->respond(200, $body);

    $this->assertNotifies('Notification skipped: No New Relic application ID found for newrelic-project-main.');
    $this->assertCount(1, $this->http->requests);
  }

  public static function dataProviderNoAppId(): array {
    return [
      'no applications' => ['{"applications": []}'],
      'no ID' => ['{"applications": [{"name": "test"}]}'],
      'not a number' => ['{"applications": [{"id": "invalid"}]}'],
      'not a list' => ['{"applications": "invalid"}'],
      'empty body' => [''],
    ];
  }

  #[DataProvider('dataProviderSkipped')]
  public function testSkipped(array $variables, string $expected): void {
    self::envSetMultiple($variables);
    self::envUnset('VORTEX_NOTIFY_NEWRELIC_USER_KEY');

    $this->assertNotifies($expected);
    $this->assertSame([], $this->http->requests);
  }

  public static function dataProviderSkipped(): array {
    return [
      'turned off with an empty value' => [['VORTEX_NOTIFY_NEWRELIC_ENABLED' => ''], 'New Relic is not enabled.'],
      'turned off with 0' => [['VORTEX_NOTIFY_NEWRELIC_ENABLED' => '0'], 'New Relic is not enabled.'],
      'turned off, on another branch' => [['VORTEX_NOTIFY_NEWRELIC_ENABLED' => '', 'VORTEX_NOTIFY_BRANCH' => 'feature'], 'New Relic is not enabled.'],
      'default branches' => [['VORTEX_NOTIFY_BRANCH' => 'feature'], "Skipped New Relic notification for branch 'feature'."],
      'other branch' => [['VORTEX_NOTIFY_NEWRELIC_BRANCHES' => 'main,master', 'VORTEX_NOTIFY_BRANCH' => 'develop'], "Skipped New Relic notification for branch 'develop'."],
      'before the deployment' => [['VORTEX_NOTIFY_NEWRELIC_EVENT' => 'pre_deployment'], 'Skipped New Relic notification for pre_deployment event.'],
    ];
  }

  public function testBranchInFilter(): void {
    self::envSetMultiple(['VORTEX_NOTIFY_NEWRELIC_BRANCHES' => 'main,feature', 'VORTEX_NOTIFY_BRANCH' => 'feature']);
    $this->respond(201);

    $this->assertNotifies('Created deployment notification');
  }

  public function testFailure(): void {
    $this->respond(500, 'Internal Server Error');

    $this->assertNotifyFails('Failed to create a deployment notification for application newrelic-project-main with ID 12345678. HTTP status: 500');
  }

  public function testFailedSearch(): void {
    self::envUnset('VORTEX_NOTIFY_NEWRELIC_APPID');
    $this->respond(401);

    $this->assertNotifyFails('Failed to find the New Relic application newrelic-project-main. HTTP status: 401');
    $this->assertCount(1, $this->http->requests);
  }

  public function testMissingUserKey(): void {
    self::envUnset('VORTEX_NOTIFY_NEWRELIC_USER_KEY');

    $this->assertNotifyFails('VORTEX_NOTIFY_NEWRELIC_USER_KEY or NEWRELIC_USER_KEY is required, but it is not set.');
  }

  public function testFallbacks(): void {
    self::envUnsetMultiple(['VORTEX_NOTIFY_NEWRELIC_ENABLED', 'VORTEX_NOTIFY_NEWRELIC_PROJECT', 'VORTEX_NOTIFY_NEWRELIC_USER_KEY', 'VORTEX_NOTIFY_NEWRELIC_LABEL']);
    self::envSetMultiple(['NEWRELIC_ENABLED' => 'true', 'NEWRELIC_USER_KEY' => 'NRAK-FALLBACK456']);
    $this->respond(201);

    $this->assertNotifies('App Name         : test-project-main-label');
    $this->assertArrayHasKey(0, $this->http->requests);
    $this->assertContains('Api-Key: NRAK-FALLBACK456', $this->http->requests[0]['headers']);
  }

  /**
   * Gets the deployment that was sent.
   *
   * @return array<mixed>
   *   The deployment.
   */
  protected function getDeployment(): array {
    $deployment = $this->getRequestData()['deployment'];
    $this->assertIsArray($deployment);

    return $deployment;
  }

}
