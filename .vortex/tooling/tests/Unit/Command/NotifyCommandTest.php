<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\NotifyCommand;
use DrevOps\VortexTooling\Tests\Unit\Notify\ChannelTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests 'vortex notify'.
 */
#[CoversClass(NotifyCommand::class)]
#[Group('cli')]
class NotifyCommandTest extends ChannelTestCase {

  const CHANNELS = 'slack,webhook';

  protected function setUp(): void {
    parent::setUp();

    self::envSetMultiple([
      'VORTEX_NOTIFY_SLACK_WEBHOOK' => 'https://hooks.slack.com/services/SECRET',
      'VORTEX_NOTIFY_WEBHOOK_URL' => 'https://webhook.example.com/SECRET',
    ]);
  }

  public function testEveryChannel(): void {
    self::envSet('VORTEX_NOTIFY_CHANNELS', ' slack , webhook , slack ');
    $this->respond(200);
    $this->respond(200);

    $output = $this->assertNotifies(
      'Project        : test-project',
      'Branch         : main',
      'SHA            : abc123def456',
      'PR Number      : <none>',
      'Label          : main-label',
      'Login URL      : https://example.com/user/login',
      'Deployment log : <disabled>',
      'Event          : post_deployment',
      '[ OK ] notify-slack',
      '[ OK ] notify-webhook',
    );

    $this->assertStringNotContainsString('SECRET', $output);
    $this->assertCount(2, $this->http->requests);
  }

  public function testDryRunSendsNothing(): void {
    $tester = $this->notify(['--dry-run' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('notify-slack', $tester->getDisplay());
    $this->assertStringContainsString('Dry run: nothing was changed. The approval level is "none".', $tester->getDisplay());
    $this->assertSame([], $this->http->requests);
  }

  public function testUrlSecretsAreNotPrinted(): void {
    self::envSetMultiple([
      'VORTEX_NOTIFY_CHANNELS' => 'newrelic',
      'VORTEX_NOTIFY_ENVIRONMENT_URL' => 'https://user:SECRET@example.com',
      'VORTEX_NOTIFY_LOGIN_URL' => 'https://example.com/user/reset/1/SECRET',
      'VORTEX_NOTIFY_NEWRELIC_ENABLED' => '1',
      'VORTEX_NOTIFY_NEWRELIC_USER_KEY' => 'SECRET',
      'VORTEX_NOTIFY_NEWRELIC_APPID' => '123',
    ]);
    $this->respond(201);

    $output = $this->assertNotifies('Environment URL: https://[redacted]@example.com', 'Login URL      : <custom>', '[ OK ] notify-newrelic');

    $this->assertStringNotContainsString('SECRET', $output);
  }

  #[DataProvider('dataProviderFailedChannelDoesNotStopOthers')]
  public function testFailedChannelDoesNotStopOthers(array $variables, array $statuses, array $expected_errors, array $expected_output): void {
    self::envSetMultiple($variables);

    foreach ($statuses as $status) {
      $this->respond($status);
    }

    $tester = $this->notify();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertCount(count($statuses), $this->http->requests);

    foreach ($expected_errors as $expected) {
      $this->assertStringContainsString($expected, $tester->getErrorOutput());
    }

    foreach ($expected_output as $expected) {
      $this->assertStringContainsString($expected, $tester->getDisplay());
    }

    $this->assertStringNotContainsString('SECRET', $tester->getDisplay() . $tester->getErrorOutput());
  }

  public static function dataProviderFailedChannelDoesNotStopOthers(): array {
    return [
      'refused message' => [
        [],
        [500, 200],
        ['Unable to send notification to Slack. HTTP status: 500', 'Failed: notify-slack.'],
        ['[FAIL] notify-slack', '[ OK ] notify-webhook'],
      ],
      'missing setting' => [
        ['VORTEX_NOTIFY_SLACK_WEBHOOK' => ''],
        [200],
        ['VORTEX_NOTIFY_SLACK_WEBHOOK is required, but it is empty in shell.', 'Failed: notify-slack.'],
        ['[FAIL] notify-slack', '[ OK ] notify-webhook'],
      ],
      'invalid setting' => [
        ['VORTEX_NOTIFY_SLACK_LOG' => 'yes'],
        [200],
        ['VORTEX_NOTIFY_SLACK_LOG must be 0 or 1, but it is "yes" (shell).', 'Failed: notify-slack.'],
        ['[ OK ] notify-webhook'],
      ],
      'every channel' => [
        [],
        [500, 404],
        ['Failed: notify-slack, notify-webhook.'],
        ['[FAIL] notify-slack', '[FAIL] notify-webhook'],
      ],
    ];
  }

  #[DataProvider('dataProviderNothingToSend')]
  public function testNothingToSend(array $variables, string $expected): void {
    self::envSetMultiple($variables);

    $this->assertNotifies($expected);
    $this->assertSame([], $this->http->requests);
  }

  public static function dataProviderNothingToSend(): array {
    return [
      'skipped' => [['VORTEX_NOTIFY_SKIP' => '1'], 'Skipped dispatching notifications.'],
      'skipped with any value' => [['VORTEX_NOTIFY_SKIP' => 'true'], 'Skipped dispatching notifications.'],
      'only commas' => [['VORTEX_NOTIFY_CHANNELS' => ',,,'], 'No notification channels specified, skipping notifications.'],
      'no channels' => [['VORTEX_NOTIFY_CHANNELS' => ''], 'No notification channels specified, skipping notifications.'],
    ];
  }

  #[DataProvider('dataProviderProblems')]
  public function testProblems(array $variables, array $input, string $expected): void {
    self::envSetMultiple($variables);

    $tester = $this->notify($input);

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertSame([], $this->http->requests);
  }

  public static function dataProviderProblems(): array {
    $event = 'VORTEX_NOTIFY_EVENT must be 1 of pre_deployment, post_deployment, but it is "%s".';

    return [
      'no branch' => [['VORTEX_NOTIFY_BRANCH' => ''], [], 'VORTEX_NOTIFY_BRANCH is required'],
      'no SHA' => [['VORTEX_NOTIFY_SHA' => ''], [], 'VORTEX_NOTIFY_SHA is required'],
      'no label' => [['VORTEX_NOTIFY_LABEL' => ''], [], 'VORTEX_NOTIFY_LABEL is required'],
      'no environment URL' => [['VORTEX_NOTIFY_ENVIRONMENT_URL' => ''], [], 'VORTEX_NOTIFY_ENVIRONMENT_URL is required'],
      'unknown event' => [['VORTEX_NOTIFY_EVENT' => 'deployment'], [], sprintf($event, 'deployment')],
      'event with a dash' => [['VORTEX_NOTIFY_EVENT' => 'pre-deployment'], [], sprintf($event, 'pre-deployment')],
      'event without a separator' => [['VORTEX_NOTIFY_EVENT' => 'postdeployment'], [], sprintf($event, 'postdeployment')],
      'unknown channel' => [['VORTEX_NOTIFY_CHANNELS' => 'slack,nonexistent'], [], 'VORTEX_NOTIFY_CHANNELS has an unknown channel "nonexistent". Use email, slack, jira, github, newrelic, diffy, webhook.'],
      'unknown channel as an argument' => [[], ['channel' => 'nonexistent'], 'unknown channel "nonexistent"'],
      'argument and option' => [[], ['channel' => 'slack', '--channels' => ['webhook']], 'Give the channels either as an argument or with --channels, not both.'],
    ];
  }

  public function testDefaultChannel(): void {
    self::envUnset('VORTEX_NOTIFY_CHANNELS');
    self::envSet('VORTEX_NOTIFY_EMAIL_BRANCHES', 'other');

    $this->assertNotifies('Channels       : email', "Skipped email notification for branch 'main'.");
  }

  public function testBeforeDeployment(): void {
    self::envSet('VORTEX_NOTIFY_EVENT', 'pre_deployment');
    $this->respond(200);

    $this->assertNotifies('Event          : pre_deployment', '[ OK ] notify-slack', 'Skipped webhook notification for pre_deployment event.');
    $this->assertCount(1, $this->http->requests);
  }

  #[DataProvider('dataProviderCommandLine')]
  public function testCommandLine(array $input): void {
    self::envUnsetMultiple(['VORTEX_NOTIFY_LABEL', 'VORTEX_NOTIFY_WEBHOOK_URL']);
    $this->respond(200);

    $tester = $this->notify($input + [
      '--label' => 'option-label',
      '--environment-url' => 'https://option.example.com',
      '--project' => 'option-project',
      '--webhook-url' => 'https://webhook.example.com/option',
    ]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertRequest(0, 'POST', 'https://webhook.example.com/option');

    $data = $this->getRequestData();
    $this->assertSame(['option-project', 'option-label', 'https://option.example.com'], [$data['project'], $data['label'], $data['environment_url']]);
  }

  public static function dataProviderCommandLine(): array {
    return [
      'argument' => [['channel' => 'webhook']],
      'option' => [['--channels' => ['webhook']]],
    ];
  }

  public function testScriptReplacesChannel(): void {
    self::envUnset('VORTEX_NOTIFY_WEBHOOK_URL');
    $this->createDirectoryStructure('scripts/vortex/notify', ['notify-webhook.sh' => 'echo "script:$VORTEX_NOTIFY_CHANNELS,$VORTEX_NOTIFY_LABEL,$VORTEX_NOTIFY_WEBHOOK_URL,$VORTEX_NOTIFY_SHA"']);

    $tester = $this->notify(['channel' => 'webhook', '--label' => 'option-label', '--webhook-url' => 'https://webhook.example.com/option']);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('script:webhook,option-label,https://webhook.example.com/option,abc123def456', $tester->getDisplay());
    $this->assertSame([], $this->http->requests);
  }

  #[DataProvider('dataProviderFailedScriptDoesNotStopOthers')]
  public function testFailedScriptDoesNotStopOthers(string $script, int $expected_requests): void {
    $this->createDirectoryStructure('scripts/vortex/notify', [$script => 'exit 3', 'after.sh' => 'echo "after-everything"']);

    for ($i = 0; $i < $expected_requests; $i++) {
      $this->respond(200);
    }

    $tester = $this->notify();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertCount($expected_requests, $this->http->requests);
    $this->assertStringContainsString(sprintf('The script scripts/vortex/notify/%s failed with exit code 3.', $script), $tester->getErrorOutput());
    $this->assertStringContainsString('Failed: notify-slack.', $tester->getErrorOutput());
    $this->assertStringContainsString('[ OK ] notify-webhook', $tester->getDisplay());
    $this->assertStringNotContainsString('after-everything', $tester->getDisplay());
  }

  public static function dataProviderFailedScriptDoesNotStopOthers(): array {
    return [
      'before the channel' => ['notify-slack.before.sh', 1],
      'instead of the channel' => ['notify-slack.sh', 1],
      'after the channel' => ['notify-slack.after.sh', 2],
    ];
  }

  public function testProjectFallback(): void {
    self::envUnset('VORTEX_NOTIFY_PROJECT');
    file_put_contents('.env', 'VORTEX_PROJECT=env-project');
    $this->respond(200);
    $this->respond(200);

    $this->assertNotifies('Project        : env-project');
    $this->assertSame('env-project', $this->getRequestData(1)['project']);
  }

  #[DataProvider('dataProviderLog')]
  public function testLog(array $logs, array $variables, string $description, ?string $expected): void {
    $this->createDirectoryStructure('logs', $logs);
    file_put_contents('own.txt', 'own line');
    self::envSetMultiple(['VORTEX_NOTIFY_CHANNELS' => 'slack', 'VORTEX_NOTIFY_LOG' => '1', 'VORTEX_NOTIFY_LOG_DIR' => 'logs'] + $variables);
    $this->respond(200);

    $this->assertNotifies('Deployment log : ' . $description);

    $attachments = $this->getRequestData()['attachments'];
    $this->assertIsArray($attachments);
    $this->assertIsArray($attachments[0]);
    $this->assertSame($expected, $attachments[0]['text'] ?? NULL);
  }

  public static function dataProviderLog(): array {
    $logs = ['provision.log' => "provision line\n", 'deploy.log' => 'deploy line'];

    return [
      'collected' => [$logs, [], 'deploy.log, provision.log', "## deploy.log ##\n\ndeploy line\n\n## provision.log ##\n\nprovision line"],
      'nothing collected' => [[], [], '<missing>', NULL],
      'file' => [$logs, ['VORTEX_NOTIFY_LOG_FILE' => 'own.txt'], 'own.txt', 'own line'],
      'turned off for the channel' => [$logs, ['VORTEX_NOTIFY_SLACK_LOG' => '0'], 'deploy.log, provision.log', NULL],
    ];
  }

  public function testHelp(): void {
    $tester = $this->runCommand(['command' => 'help', 'command_name' => 'notify']);
    $help = $tester->getDisplay();

    $this->assertSame(0, $tester->getStatusCode());
    $this->assertStringContainsString('--slack-webhook', $help);
    $this->assertStringContainsString("  VORTEX_NOTIFY_GITHUB_TOKEN\n      GitHub token that can write deployments. Required, secret. Also read from: GITHUB_TOKEN", $help);
    $this->assertStringContainsString("  VORTEX_NOTIFY_WEBHOOK_METHOD\n      HTTP method. Default: POST", $help);
    $this->assertStringContainsString("  VORTEX_NOTIFY_WEBHOOK_HEADERS\n      HTTP headers, separated with \"|\". Secret", $help);
    $this->assertSame(1, substr_count($help, "  VORTEX_NOTIFY_BRANCH\n"));
  }

}
