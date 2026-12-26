<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Notify;

use DrevOps\VortexTooling\Notify\Channel;
use DrevOps\VortexTooling\Notify\SlackChannel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the Slack channel of 'vortex notify'.
 */
#[CoversClass(SlackChannel::class)]
#[CoversClass(Channel::class)]
#[Group('cli')]
class SlackChannelTest extends ChannelTestCase {

  const CHANNELS = 'slack';

  protected function setUp(): void {
    parent::setUp();

    self::envSetMultiple([
      'VORTEX_NOTIFY_SLACK_PROJECT' => 'slack-project',
      'VORTEX_NOTIFY_SLACK_LABEL' => 'main',
      'VORTEX_NOTIFY_SLACK_LOGIN_URL' => 'https://example.com/login',
      'VORTEX_NOTIFY_SLACK_WEBHOOK' => 'https://hooks.slack.com/services/T00/B00/SECRET',
    ]);
  }

  public function testAfterDeployment(): void {
    $this->respond(200, 'ok');

    $output = $this->assertNotifies('Webhook        : https://hooks.slack.com/***', 'Channel        : <default>', 'Event          : Deployment Complete', 'Slack notification sent successfully.');

    $this->assertStringNotContainsString('SECRET', $output);
    $this->assertRequest(0, 'POST', 'https://hooks.slack.com/services/T00/B00/SECRET', ['Content-Type: application/json']);

    $data = $this->getRequestData();
    $this->assertSame(['username', 'icon_emoji', 'attachments'], array_keys($data));
    $this->assertSame('Deployment Bot', $data['username']);
    $this->assertSame(':rocket:', $data['icon_emoji']);

    $attachment = $this->getAttachment();
    $this->assertSame('good', $attachment['color']);
    $this->assertSame('Deployment Complete: slack-project', $attachment['title']);
    $this->assertSame('Vortex Deployment', $attachment['footer']);
    $this->assertArrayNotHasKey('text', $attachment);
    $this->assertIsArray($attachment['fields']);
    $this->assertSame(['Deployment', 'Time', 'Environment', 'Login'], array_column($attachment['fields'], 'title'));

    $values = array_column($attachment['fields'], 'value', 'title');
    $this->assertSame('main', $values['Deployment']);
    $this->assertSame('<https://example.com|View Site>', $values['Environment']);
    $this->assertSame('<https://example.com/login|Login Here>', $values['Login']);
  }

  public function testBeforeDeployment(): void {
    self::envSet('VORTEX_NOTIFY_SLACK_EVENT', 'pre_deployment');
    $this->respond(200);

    $this->assertNotifies('Event          : Deployment Starting');

    $attachment = $this->getAttachment();
    $this->assertSame('#808080', $attachment['color']);
    $this->assertSame('Deployment Starting: slack-project', $attachment['title']);
    $this->assertIsArray($attachment['fields']);
    $this->assertSame(['Deployment', 'Time'], array_column($attachment['fields'], 'title'));
  }

  public function testCustomSettings(): void {
    self::envSetMultiple([
      'VORTEX_NOTIFY_SLACK_CHANNEL' => '#deployments',
      'VORTEX_NOTIFY_SLACK_USERNAME' => 'Custom Bot',
      'VORTEX_NOTIFY_SLACK_ICON_EMOJI' => ':robot_face:',
      'VORTEX_NOTIFY_SLACK_MESSAGE' => '%project% deployed to %label% at %timestamp%',
    ]);
    $this->respond(200);

    $this->assertNotifies('Channel        : #deployments', 'Username       : Custom Bot');

    $data = $this->getRequestData();
    $this->assertSame('#deployments', $data['channel']);
    $this->assertSame('Custom Bot', $data['username']);
    $this->assertSame(':robot_face:', $data['icon_emoji']);
    $this->assertIsString($this->getAttachment()['fallback']);
    $this->assertMatchesRegularExpression('~^slack-project deployed to main at \d{2}/\d{2}/\d{4} \d{2}:\d{2}:\d{2} \S+$~', $this->getAttachment()['fallback']);
  }

  public function testBranchFilter(): void {
    self::envSetMultiple(['VORTEX_NOTIFY_SLACK_BRANCHES' => 'main,master', 'VORTEX_NOTIFY_BRANCH' => 'develop']);
    self::envUnset('VORTEX_NOTIFY_SLACK_WEBHOOK');

    $this->assertNotifies("Skipped Slack notification for branch 'develop'.");
    $this->assertSame([], $this->http->requests);
  }

  public function testBranchInFilter(): void {
    self::envSetMultiple(['VORTEX_NOTIFY_SLACK_BRANCHES' => 'main,develop', 'VORTEX_NOTIFY_BRANCH' => 'develop']);
    $this->respond(200);

    $this->assertNotifies('Slack notification sent successfully.');
  }

  #[DataProvider('dataProviderMissing')]
  public function testMissing(array $unset, string $expected): void {
    self::envUnsetMultiple($unset);

    $this->assertNotifyFails($expected);
    $this->assertSame([], $this->http->requests);
  }

  public static function dataProviderMissing(): array {
    return [
      'webhook' => [['VORTEX_NOTIFY_SLACK_WEBHOOK'], 'VORTEX_NOTIFY_SLACK_WEBHOOK is required, but it is not set.'],
      'project' => [['VORTEX_NOTIFY_SLACK_PROJECT', 'VORTEX_NOTIFY_PROJECT'], 'VORTEX_NOTIFY_SLACK_PROJECT or VORTEX_NOTIFY_PROJECT or VORTEX_PROJECT is required'],
    ];
  }

  public function testFallbacks(): void {
    self::envUnsetMultiple(['VORTEX_NOTIFY_SLACK_PROJECT', 'VORTEX_NOTIFY_SLACK_LABEL', 'VORTEX_NOTIFY_SLACK_LOGIN_URL']);
    self::envSet('VORTEX_NOTIFY_LOGIN_URL', 'https://example.com/generic-login');
    $this->respond(200);

    $this->assertNotifies();

    $attachment = $this->getAttachment();
    $this->assertSame('Deployment Complete: test-project', $attachment['title']);
    $this->assertIsArray($attachment['fields']);
    $values = array_column($attachment['fields'], 'value', 'title');
    $this->assertSame(['main-label', '<https://example.com/generic-login|Login Here>'], [$values['Deployment'], $values['Login']]);
  }

  #[DataProvider('dataProviderFailure')]
  public function testFailure(int $status, string $error, string $expected): void {
    $this->respond($status, 'Internal Server Error', $error);

    $this->assertNotifyFails($expected);
  }

  public static function dataProviderFailure(): array {
    return [
      'status' => [500, '', 'Unable to send notification to Slack. HTTP status: 500'],
      'no response' => [0, 'Could not resolve host', 'Unable to send notification to Slack. HTTP status: 0 (Could not resolve host)'],
    ];
  }

  public function testLog(): void {
    self::envSetMultiple(['VORTEX_NOTIFY_SLACK_LOG' => '1', 'VORTEX_NOTIFY_SLACK_LOG_FILE' => $this->createLog("line one\nline two\n")]);
    $this->respond(200);

    $this->assertNotifies();

    $this->assertSame("line one\nline two", $this->getAttachment()['text']);
  }

  /**
   * Gets the attachment of the message that was sent.
   *
   * @return array<mixed>
   *   The attachment.
   */
  protected function getAttachment(): array {
    $attachments = $this->getRequestData()['attachments'];
    $this->assertIsArray($attachments);
    $this->assertCount(1, $attachments);
    $this->assertIsArray($attachments[0]);

    return $attachments[0];
  }

}
