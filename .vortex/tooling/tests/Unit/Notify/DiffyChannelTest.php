<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Notify;

use DrevOps\VortexTooling\Notify\Channel;
use DrevOps\VortexTooling\Notify\DiffyChannel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the Diffy channel of 'vortex notify'.
 */
#[CoversClass(DiffyChannel::class)]
#[CoversClass(Channel::class)]
#[Group('cli')]
class DiffyChannelTest extends ChannelTestCase {

  const CHANNELS = 'diffy';

  protected function setUp(): void {
    parent::setUp();

    self::envSetMultiple([
      'VORTEX_NOTIFY_DIFFY_TOKEN' => 'gho_test123',
      'VORTEX_NOTIFY_DIFFY_REPOSITORY' => 'owner/repo',
      'VORTEX_NOTIFY_DIFFY_LABEL' => 'PR-123',
    ]);
  }

  #[DataProvider('dataProviderDispatch')]
  public function testDispatch(string $repository): void {
    self::envSet('VORTEX_NOTIFY_DIFFY_REPOSITORY', $repository);
    $this->respond(204);

    $output = $this->assertNotifies('Repository      : owner/repo', 'Source env      : production', 'Dispatched the "vr_run" workflow event.');

    $this->assertStringNotContainsString('gho_test123', $output);
    $this->assertStringNotContainsString('github.com', $output);
    $this->assertRequest(0, 'POST', 'https://api.github.com/repos/owner/repo/dispatches', [
      'Accept: application/vnd.github.v3+json',
      'Authorization: token gho_test123',
      'Content-Type: application/json',
      'User-Agent: vortex',
    ]);
    $this->assertSame([
      'event_type' => 'vr_run',
      'client_payload' => ['branch' => 'main', 'target_url' => 'https://example.com', 'label' => 'PR-123', 'source_env' => 'production'],
    ], $this->getRequestData());
  }

  public static function dataProviderDispatch(): array {
    return [
      'name' => ['owner/repo'],
      'URL' => ['https://github.com/owner/repo.git'],
    ];
  }

  public function testCustomSettings(): void {
    self::envSetMultiple(['VORTEX_NOTIFY_DIFFY_SOURCE_ENV' => 'staging', 'VORTEX_NOTIFY_DIFFY_EVENT_TYPE' => 'compare']);
    $this->respond(204);

    $this->assertNotifies('Source env      : staging', 'Dispatched the "compare" workflow event.');
    $this->assertSame('compare', $this->getRequestData()['event_type']);
  }

  #[DataProvider('dataProviderSkipped')]
  public function testSkipped(array $variables, string $expected): void {
    self::envSetMultiple($variables);

    $this->assertNotifies($expected);
    $this->assertSame([], $this->http->requests);
  }

  public static function dataProviderSkipped(): array {
    return [
      'before the deployment' => [['VORTEX_NOTIFY_DIFFY_EVENT' => 'pre_deployment'], 'Skipped Diffy notification for pre_deployment event.'],
      'other branch' => [['VORTEX_NOTIFY_DIFFY_BRANCHES' => 'develop,master'], "Skipped Diffy notification for branch 'main'."],
    ];
  }

  public function testBranchInFilter(): void {
    self::envSet('VORTEX_NOTIFY_DIFFY_BRANCHES', 'main,develop');
    $this->respond(204);

    $this->assertNotifies('Dispatched');
  }

  public function testFailure(): void {
    $this->respond(401);

    $this->assertNotifyFails('GitHub repository_dispatch failed with HTTP 401.');
  }

  public function testMissingToken(): void {
    self::envUnset('VORTEX_NOTIFY_DIFFY_TOKEN');

    $this->assertNotifyFails('VORTEX_NOTIFY_DIFFY_TOKEN or VORTEX_NOTIFY_GITHUB_TOKEN or GITHUB_TOKEN is required, but it is not set.');
  }

  public function testFallbacks(): void {
    self::envUnsetMultiple(['VORTEX_NOTIFY_DIFFY_TOKEN', 'VORTEX_NOTIFY_DIFFY_REPOSITORY', 'VORTEX_NOTIFY_DIFFY_LABEL']);
    self::envSetMultiple(['VORTEX_NOTIFY_GITHUB_TOKEN' => 'gho_fallback', 'VORTEX_NOTIFY_GITHUB_REPOSITORY' => 'owner/fallback']);
    $this->respond(204);

    $this->assertNotifies('owner/fallback');

    $this->assertRequest(0, 'POST', 'https://api.github.com/repos/owner/fallback/dispatches');
    $this->assertContains('Authorization: token gho_fallback', $this->http->requests[0]['headers']);
    $this->assertStringContainsString('"label":"main-label"', (string) $this->http->requests[0]['body']);
  }

}
