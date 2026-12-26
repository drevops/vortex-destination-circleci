<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Notify;

use DrevOps\VortexTooling\Notify\Channel;
use DrevOps\VortexTooling\Notify\EmailChannel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the email channel of 'vortex notify'.
 */
#[CoversClass(EmailChannel::class)]
#[CoversClass(Channel::class)]
#[Group('cli')]
class EmailChannelTest extends ChannelTestCase {

  const CHANNELS = 'email';

  /**
   * The messages that were sent.
   *
   * @var list<array{to: string, subject: string, message: string, headers: array<mixed>}>
   */
  protected array $mails = [];

  /**
   * What mail() returns.
   */
  protected bool $mailResult = TRUE;

  protected function setUp(): void {
    parent::setUp();

    self::envSetMultiple([
      'VORTEX_NOTIFY_EMAIL_PROJECT' => 'email-project',
      'VORTEX_NOTIFY_EMAIL_FROM' => 'noreply@example.com',
      'VORTEX_NOTIFY_EMAIL_RECIPIENTS' => 'to@example.com',
      'VORTEX_NOTIFY_EMAIL_LABEL' => 'main',
      'VORTEX_NOTIFY_EMAIL_LOGIN_URL' => 'https://example.com/login',
    ]);

    $this->getFunctionMock('DrevOps\VortexTooling\Notify', 'mail')
      ->expects($this->any())
      ->willReturnCallback(function (string $to, string $subject, string $message, array $headers): bool {
        $this->mails[] = ['to' => $to, 'subject' => $subject, 'message' => $message, 'headers' => $headers];

        return $this->mailResult;
      });
  }

  public function testDefaults(): void {
    $this->assertNotifies('From           : noreply@example.com', 'Recipients     : to@example.com', 'Email notification sent successfully to 1 recipient(s).');

    $this->assertCount(1, $this->mails);
    $this->assertSame('to@example.com', $this->mails[0]['to']);
    $this->assertSame('email-project deployment notification of main', $this->mails[0]['subject']);
    $this->assertMatchesRegularExpression('~^## This is an automated message ##\nSite email-project main has been deployed at \d{2}/\d{2}/\d{4} \d{2}:\d{2}:\d{2} \S+ and is available at https://example\.com\.\nLogin at: https://example\.com/login\n\n$~', $this->mails[0]['message']);
    $this->assertSame(['From' => 'noreply@example.com', 'Content-Type' => 'text/plain; charset=UTF-8'], $this->mails[0]['headers']);
  }

  public function testFailure(): void {
    $this->mailResult = FALSE;

    $this->assertNotifyFails('Failed to send email notification via mail().');
  }

  #[DataProvider('dataProviderAddresses')]
  public function testAddresses(array $variables, string $to, array $headers, int $count): void {
    self::envSetMultiple($variables);

    $this->assertNotifies(sprintf('sent successfully to %d recipient(s)', $count));

    // 1 message for all the recipients copies it to each CC and BCC once.
    $this->assertCount(1, $this->mails);
    $this->assertSame($to, $this->mails[0]['to']);
    $this->assertSame(['From' => 'noreply@example.com', 'Content-Type' => 'text/plain; charset=UTF-8'] + $headers, $this->mails[0]['headers']);
  }

  public static function dataProviderAddresses(): array {
    $to = 'VORTEX_NOTIFY_EMAIL_RECIPIENTS';
    $cc = 'VORTEX_NOTIFY_EMAIL_CC';
    $bcc = 'VORTEX_NOTIFY_EMAIL_BCC';

    return [
      'names' => [[$to => 'a@example.com|Jane Doe, b@example.com|John Doe'], '"Jane Doe" <a@example.com>, "John Doe" <b@example.com>', [], 2],
      'no names' => [[$to => 'a@example.com, b@example.com, c@example.com'], 'a@example.com, b@example.com, c@example.com', [], 3],
      'quote and backslash in a name' => [[$to => 'a@example.com|Jane "JD" Doe\\'], '"Jane \\"JD\\" Doe\\\\" <a@example.com>', [], 1],
      'mixed' => [[$to => 'a@example.com, b@example.com|Jane Doe'], 'a@example.com, "Jane Doe" <b@example.com>', [], 2],
      'extra spaces' => [[$to => '  a@example.com  ,  b@example.com | Jane Doe  '], 'a@example.com, "Jane Doe" <b@example.com>', [], 2],
      'plus sign and subdomain' => [[$to => 'user+tag@mail.example.com|Tagged User'], '"Tagged User" <user+tag@mail.example.com>', [], 1],
      'apostrophe' => [[$to => "user@example.com|O'Brien"], '"O\'Brien" <user@example.com>', [], 1],
      'CC' => [[$cc => 'cc@example.com'], 'to@example.com', ['Cc' => 'cc@example.com'], 1],
      'several CC' => [[$cc => 'a@example.com|Jane Doe, b@example.com|John Doe'], 'to@example.com', ['Cc' => '"Jane Doe" <a@example.com>, "John Doe" <b@example.com>'], 1],
      'BCC' => [[$bcc => 'bcc@example.com'], 'to@example.com', ['Bcc' => 'bcc@example.com'], 1],
      'several BCC' => [[$bcc => 'a@example.com, b@example.com'], 'to@example.com', ['Bcc' => 'a@example.com, b@example.com'], 1],
      'CC and BCC' => [[$cc => 'cc@example.com|CC User', $bcc => 'bcc@example.com|BCC User'], 'to@example.com', ['Cc' => '"CC User" <cc@example.com>', 'Bcc' => '"BCC User" <bcc@example.com>'], 1],
      'CC and BCC, mixed' => [[$cc => 'a@example.com, b@example.com|Named', $bcc => 'c@example.com|First, d@example.com'], 'to@example.com', ['Cc' => 'a@example.com, "Named" <b@example.com>', 'Bcc' => '"First" <c@example.com>, d@example.com'], 1],
      'several recipients with a CC' => [[$to => 'a@example.com, b@example.com', $cc => 'cc@example.com'], 'a@example.com, b@example.com', ['Cc' => 'cc@example.com'], 2],
    ];
  }

  #[DataProvider('dataProviderTemplates')]
  public function testTemplates(string $variable, string $template, string $field, string $expected): void {
    self::envSet($variable, $template);

    $this->assertNotifies();

    $this->assertArrayHasKey(0, $this->mails);
    $text = $this->mails[0][$field] ?? NULL;
    $this->assertIsString($text);
    $this->assertStringMatchesFormat($expected, $text);
  }

  public static function dataProviderTemplates(): array {
    return [
      'message' => ['VORTEX_NOTIFY_EMAIL_MESSAGE', '%project% to %label% at %timestamp% - %environment_url%', 'message', 'email-project to main at %d/%d/%d %d:%d:%d %s - https://example.com'],
      'message with login URL' => ['VORTEX_NOTIFY_EMAIL_MESSAGE', 'Login here: %login_url%', 'message', 'Login here: https://example.com/login'],
      'subject' => ['VORTEX_NOTIFY_EMAIL_SUBJECT', '[%project%] Deployed %label%', 'subject', '[email-project] Deployed main'],
      'subject with URL' => ['VORTEX_NOTIFY_EMAIL_SUBJECT', 'Deployed %label% to %environment_url%', 'subject', 'Deployed main to https://example.com'],
    ];
  }

  #[DataProvider('dataProviderSkipped')]
  public function testSkipped(array $variables, string $expected): void {
    self::envSetMultiple($variables);
    // A channel that does not apply needs no complete settings.
    self::envUnset('VORTEX_NOTIFY_EMAIL_RECIPIENTS');

    $this->assertNotifies($expected);

    $this->assertSame([], $this->mails);
  }

  public static function dataProviderSkipped(): array {
    return [
      'before the deployment' => [['VORTEX_NOTIFY_EMAIL_EVENT' => 'pre_deployment'], 'Skipped email notification for pre_deployment event.'],
      'other branch' => [['VORTEX_NOTIFY_EMAIL_BRANCHES' => 'main,master', 'VORTEX_NOTIFY_BRANCH' => 'develop'], "Skipped email notification for branch 'develop'."],
    ];
  }

  public function testBranchInFilter(): void {
    self::envSetMultiple(['VORTEX_NOTIFY_EMAIL_BRANCHES' => 'main,develop', 'VORTEX_NOTIFY_BRANCH' => 'develop']);

    $this->assertNotifies('sent successfully');
  }

  #[DataProvider('dataProviderMissing')]
  public function testMissing(string $variable, string $expected): void {
    self::envUnset($variable);

    $this->assertNotifyFails($expected);
    $this->assertSame([], $this->mails);
  }

  public static function dataProviderMissing(): array {
    return [
      'from' => ['VORTEX_NOTIFY_EMAIL_FROM', 'VORTEX_NOTIFY_EMAIL_FROM or DRUPAL_SITE_EMAIL is required, but it is not set.'],
      'recipients' => ['VORTEX_NOTIFY_EMAIL_RECIPIENTS', 'VORTEX_NOTIFY_EMAIL_RECIPIENTS is required, but it is not set.'],
    ];
  }

  public function testMissingProject(): void {
    self::envUnsetMultiple(['VORTEX_NOTIFY_EMAIL_PROJECT', 'VORTEX_NOTIFY_PROJECT']);

    $this->assertNotifyFails('VORTEX_NOTIFY_EMAIL_PROJECT or VORTEX_NOTIFY_PROJECT or VORTEX_PROJECT is required, but it is not set.');
  }

  public function testFallbacks(): void {
    self::envUnsetMultiple(['VORTEX_NOTIFY_EMAIL_PROJECT', 'VORTEX_NOTIFY_EMAIL_LABEL', 'VORTEX_NOTIFY_EMAIL_LOGIN_URL']);
    self::envSetMultiple(['VORTEX_NOTIFY_EMAIL_FROM' => '', 'DRUPAL_SITE_EMAIL' => 'site@example.com']);

    $this->assertNotifies('From           : site@example.com');

    $this->assertArrayHasKey(0, $this->mails);
    $this->assertSame('test-project deployment notification of main-label', $this->mails[0]['subject']);
    $this->assertStringContainsString('Login at: https://example.com/user/login', $this->mails[0]['message']);
    $this->assertSame('site@example.com', $this->mails[0]['headers']['From']);
  }

  #[DataProvider('dataProviderLog')]
  public function testLog(?string $content, array $variables, string $expected): void {
    $path = $content === NULL ? self::$tmp . '/nonexistent.txt' : $this->createLog($content);
    self::envSetMultiple(['VORTEX_NOTIFY_EMAIL_LOG_FILE' => $path, 'VORTEX_NOTIFY_EMAIL_MESSAGE' => '%project% [%deployment_log%]'] + $variables);

    $this->assertNotifies();

    $this->assertArrayHasKey(0, $this->mails);
    $this->assertSame('email-project [' . $expected . ']', $this->mails[0]['message']);
  }

  public static function dataProviderLog(): array {
    $on = ['VORTEX_NOTIFY_EMAIL_LOG' => '1'];

    return [
      'included' => ["line one\nline two\n", $on, "line one\nline two"],
      'turned on for every channel' => ['line', ['VORTEX_NOTIFY_LOG' => '1'], 'line'],
      'missing file' => [NULL, $on, ''],
      'empty file' => ['', $on, ''],
      'tokens and commands stay as they are' => ['%project% $(touch pwned)', $on, '%project% $(touch pwned)'],
      'turned off' => ['line', ['VORTEX_NOTIFY_EMAIL_LOG' => '0'], ''],
      'turned off for this channel only' => ['line', ['VORTEX_NOTIFY_LOG' => '1', 'VORTEX_NOTIFY_EMAIL_LOG' => '0'], ''],
    ];
  }

}
