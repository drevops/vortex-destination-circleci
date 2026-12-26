<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Notify;

use DrevOps\VortexTooling\Notify\Channel;
use DrevOps\VortexTooling\Notify\WebhookChannel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the webhook channel of 'vortex notify'.
 */
#[CoversClass(WebhookChannel::class)]
#[CoversClass(Channel::class)]
#[Group('cli')]
class WebhookChannelTest extends ChannelTestCase {

  const CHANNELS = 'webhook';

  const URL = 'https://webhook.example.com/endpoint';

  protected function setUp(): void {
    parent::setUp();

    self::envSetMultiple([
      'VORTEX_NOTIFY_WEBHOOK_PROJECT' => 'webhook-project',
      'VORTEX_NOTIFY_WEBHOOK_LABEL' => 'main',
      'VORTEX_NOTIFY_WEBHOOK_LOGIN_URL' => 'https://example.com/login',
      'VORTEX_NOTIFY_WEBHOOK_URL' => self::URL,
    ]);
  }

  public function testDefaults(): void {
    $this->respond(200, '{"success": true}');

    $this->assertNotifies('Method         : POST', 'Webhook notification sent successfully with status 200.');

    $this->assertRequest(0, 'POST', self::URL, ['Content-type: application/json']);

    $data = $this->getRequestData();
    $this->assertSame(['channel', 'message', 'project', 'label', 'timestamp', 'environment_url', 'login_url'], array_keys($data));
    $this->assertSame(['webhook-project', 'main', 'https://example.com', 'https://example.com/login'], [$data['project'], $data['label'], $data['environment_url'], $data['login_url']]);
    $this->assertIsString($data['message']);
    $this->assertStringMatchesFormat("## This is an automated message ##\nSite webhook-project main has been deployed at %s and is available at https://example.com.\nLogin at: https://example.com/login\n\n", $data['message']);
  }

  #[DataProvider('dataProviderPayload')]
  public function testPayload(array $variables, array $expected): void {
    self::envSetMultiple($variables);
    $this->respond(200);

    $this->assertNotifies();
    $this->assertSame($expected, $this->getRequestData());
  }

  public static function dataProviderPayload(): array {
    return [
      'custom' => [
        ['VORTEX_NOTIFY_WEBHOOK_PAYLOAD' => '{"custom": "%project%", "info": "%label%"}'],
        ['custom' => 'webhook-project', 'info' => 'main'],
      ],
      'every token' => [
        [
          'VORTEX_NOTIFY_WEBHOOK_PAYLOAD' => '{"p":"%project%","l":"%label%","e":"%environment_url%","login":"%login_url%","msg":"%message%"}',
          'VORTEX_NOTIFY_WEBHOOK_MESSAGE' => '%project% is deployed',
        ],
        ['p' => 'webhook-project', 'l' => 'main', 'e' => 'https://example.com', 'login' => 'https://example.com/login', 'msg' => 'webhook-project is deployed'],
      ],
      'special characters' => [
        [
          'VORTEX_NOTIFY_WEBHOOK_PROJECT' => 'a "quoted" project',
          'VORTEX_NOTIFY_WEBHOOK_LABEL' => "line\nbreak \\ \xF0\x9F\x9A\x80",
          'VORTEX_NOTIFY_WEBHOOK_PAYLOAD' => '{"project":"%project%","label":"%label%"}',
        ],
        ['project' => 'a "quoted" project', 'label' => "line\nbreak \\ \xF0\x9F\x9A\x80"],
      ],
      'a token in a value stays as it is' => [
        ['VORTEX_NOTIFY_WEBHOOK_LABEL' => '%project%', 'VORTEX_NOTIFY_WEBHOOK_PAYLOAD' => '{"label":"%label%"}'],
        ['label' => '%project%'],
      ],
    ];
  }

  #[DataProvider('dataProviderLog')]
  public function testLog(string $payload, string $key, string $expected): void {
    self::envSetMultiple([
      'VORTEX_NOTIFY_WEBHOOK_PAYLOAD' => $payload,
      'VORTEX_NOTIFY_WEBHOOK_MESSAGE' => 'Log: %deployment_log%',
      'VORTEX_NOTIFY_WEBHOOK_LOG' => '1',
      'VORTEX_NOTIFY_WEBHOOK_LOG_FILE' => $this->createLog("\"one\" %label%\ntwo\n"),
    ]);
    $this->respond(200);

    $this->assertNotifies();
    $this->assertSame([$key => $expected], $this->getRequestData());
  }

  public static function dataProviderLog(): array {
    return [
      'in the message' => ['{"message": "%message%"}', 'message', "Log: \"one\" %label%\ntwo"],
      'on its own' => ['{"log": "%deployment_log%"}', 'log', "\"one\" %label%\ntwo"],
    ];
  }

  #[DataProvider('dataProviderSkipped')]
  public function testSkipped(array $variables, string $expected): void {
    self::envSetMultiple($variables);
    self::envUnset('VORTEX_NOTIFY_WEBHOOK_URL');

    $this->assertNotifies($expected);
    $this->assertSame([], $this->http->requests);
  }

  public static function dataProviderSkipped(): array {
    return [
      'before the deployment' => [['VORTEX_NOTIFY_WEBHOOK_EVENT' => 'pre_deployment'], 'Skipped webhook notification for pre_deployment event.'],
      'other branch' => [['VORTEX_NOTIFY_WEBHOOK_BRANCHES' => 'main,master', 'VORTEX_NOTIFY_BRANCH' => 'develop'], "Skipped webhook notification for branch 'develop'."],
    ];
  }

  public function testBranchInFilter(): void {
    self::envSetMultiple(['VORTEX_NOTIFY_WEBHOOK_BRANCHES' => 'main,develop', 'VORTEX_NOTIFY_BRANCH' => 'develop']);
    $this->respond(200);

    $this->assertNotifies('sent successfully');
  }

  #[DataProvider('dataProviderMissing')]
  public function testMissing(array $unset, string $expected): void {
    self::envUnsetMultiple($unset);

    $this->assertNotifyFails($expected);
    $this->assertSame([], $this->http->requests);
  }

  public static function dataProviderMissing(): array {
    return [
      'URL' => [['VORTEX_NOTIFY_WEBHOOK_URL'], 'VORTEX_NOTIFY_WEBHOOK_URL is required, but it is not set.'],
      'project' => [['VORTEX_NOTIFY_WEBHOOK_PROJECT', 'VORTEX_NOTIFY_PROJECT'], 'VORTEX_NOTIFY_WEBHOOK_PROJECT or'],
    ];
  }

  public function testFallbacks(): void {
    self::envUnsetMultiple(['VORTEX_NOTIFY_WEBHOOK_PROJECT', 'VORTEX_NOTIFY_WEBHOOK_LABEL', 'VORTEX_NOTIFY_WEBHOOK_LOGIN_URL']);
    $this->respond(200);

    $this->assertNotifies();

    $data = $this->getRequestData();
    $this->assertSame(['test-project', 'main-label', 'https://example.com/user/login'], [$data['project'], $data['label'], $data['login_url']]);
  }

  #[DataProvider('dataProviderMethods')]
  public function testMethods(string $method): void {
    self::envSet('VORTEX_NOTIFY_WEBHOOK_METHOD', $method);
    $this->respond(200);

    $this->assertNotifies('Method         : ' . $method);
    $this->assertRequest(0, $method, self::URL);
  }

  public static function dataProviderMethods(): array {
    return [
      'POST' => ['POST'],
      'GET' => ['GET'],
      'PUT' => ['PUT'],
    ];
  }

  public function testHeaders(): void {
    self::envSet('VORTEX_NOTIFY_WEBHOOK_HEADERS', 'Content-type: application/json|Authorization: Bearer token123| X-Custom: value |');
    $this->respond(200);

    $output = $this->assertNotifies('Headers        : Content-type, Authorization, X-Custom');

    $this->assertStringNotContainsString('token123', $output);
    $this->assertRequest(0, 'POST', self::URL, ['Content-type: application/json', 'Authorization: Bearer token123', 'X-Custom: value']);
  }

  public function testCustomStatus(): void {
    self::envSet('VORTEX_NOTIFY_WEBHOOK_RESPONSE_STATUS', '201');
    $this->respond(201);

    $this->assertNotifies('Expected status: 201');
  }

  public function testFailure(): void {
    $this->respond(500, 'Internal Server Error');

    $this->assertNotifyFails('Webhook notification failed. Expected status 200 but got 500.');
  }

  #[DataProvider('dataProviderHiddenUrl')]
  public function testHiddenUrl(string $url, string $expected): void {
    self::envSet('VORTEX_NOTIFY_WEBHOOK_URL', $url);
    $this->respond(200);

    $output = $this->assertNotifies('Webhook URL    : ' . $expected . PHP_EOL);

    $this->assertStringNotContainsString('s3cret', $output);
    $this->assertRequest(0, 'POST', $url);
  }

  public static function dataProviderHiddenUrl(): array {
    return [
      'path' => ['https://webhook.example.com/s3cret/path', 'https://webhook.example.com/***'],
      'user' => ['https://user:s3cret@webhook.example.com/hook', 'https://webhook.example.com/***'],
      'query' => ['https://webhook.example.com?token=s3cret', 'https://webhook.example.com/***'],
      'port' => ['http://webhook.example.com:8080/s3cret', 'http://webhook.example.com:8080/***'],
      'not HTTP' => ['ftp://user:s3cret@webhook.example.com/hook', '***'],
      'not a URL' => ['s3cret', '***'],
    ];
  }

}
