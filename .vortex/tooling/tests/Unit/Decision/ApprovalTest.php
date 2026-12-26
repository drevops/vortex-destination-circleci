<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Decision;

use AlexSkrypnyk\Prompty\PromptyTestTrait;
use DrevOps\VortexTooling\Decision\Approval;
use DrevOps\VortexTooling\Decision\Level;
use DrevOps\VortexTooling\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Tests what the approval draws. The levels are tested through a command.
 */
#[CoversClass(Approval::class)]
#[Group('cli')]
class ApprovalTest extends UnitTestCase {

  use PromptyTestTrait;

  protected function tearDown(): void {
    $this->promptyTearDown();

    parent::tearDown();
  }

  #[DataProvider('dataProviderTimeout')]
  public function testTimeout(int $delay, array $expected_waits, string $expected_output): void {
    $output = new BufferedOutput();

    $approval = new class($output, TRUE, TRUE, $delay) extends Approval {

      /**
       * The waits, in seconds.
       *
       * @var list<int>
       */
      public array $waits = [];

      /**
       * {@inheritdoc}
       */
      protected function wait(int $seconds): void {
        $this->waits[] = $seconds;
      }

    };

    $this->assertNull($approval->request(Level::Timeout));
    $this->assertSame($expected_waits, $approval->waits);
    $this->assertSame($expected_output, trim($output->fetch()));
  }

  public static function dataProviderTimeout(): array {
    return [
      'default delay' => [3, [3], 'Running in 3 seconds. Press Ctrl+C to stop.'],
      'no delay' => [0, [], ''],
    ];
  }

  #[DataProvider('dataProviderStrict')]
  public function testStrict(string $keys, ?string $expected, string $expected_output): void {
    $output = new BufferedOutput();
    $this->promptyInput($keys);

    $this->assertSame($expected, (new Approval($output, TRUE, FALSE, 0))->request(Level::Strict, 'prod'));

    $display = $output->fetch();
    $this->assertStringContainsString('Type "prod" to continue', $display);
    $this->assertStringContainsString($expected_output, $display);
    $this->assertStringNotContainsString("\033[3", $display, 'Undecorated output has no colors.');
  }

  public static function dataProviderStrict(): array {
    $cancelled = 'Cancelled. Nothing was changed.';

    return [
      'name' => ['prod' . self::KEY_ENTER, NULL, 'prod'],
      'name with spaces around it' => [' prod ' . self::KEY_ENTER, NULL, 'prod'],
      'wrong, then right' => ['stage' . self::KEY_ENTER . str_repeat(self::KEY_BACKSPACE, 5) . 'prod' . self::KEY_ENTER, NULL, 'Type "prod", or press Ctrl+C to stop.'],
      'different case' => ['PROD' . self::KEY_ENTER, $cancelled, 'Type "prod", or press Ctrl+C to stop.'],
      'nothing' => [self::KEY_ENTER, $cancelled, 'Type "prod", or press Ctrl+C to stop.'],
      'end of input' => ['', $cancelled, 'prod'],
    ];
  }

  public function testStrictNeedsName(): void {
    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('A strict approval needs the name of the environment.');

    (new Approval(new BufferedOutput(), TRUE, FALSE, 0))->request(Level::Strict);
  }

}
