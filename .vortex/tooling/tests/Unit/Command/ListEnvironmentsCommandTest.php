<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\ListEnvironmentsCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests printing the environments.
 */
#[CoversClass(ListEnvironmentsCommand::class)]
#[Group('cli')]
class ListEnvironmentsCommandTest extends EnvironmentsTestCase {

  public function testLagoon(): void {
    $this->createLagoonProject(['pr-10' => 'development', 'pr-9' => 'development', 'main' => 'production', 'release/1' => 'development', 'hotfix/2' => 'development', 'develop' => 'development']);

    $this->assertTable([
      'Name Environment Type Branch',
      'prod main production main',
      'stage release/1 stage release/1',
      'stage hotfix/2 stage hotfix/2',
      'uat - - -',
      'dev develop development develop',
      '- pr-9 preview pr-9',
      '- pr-10 preview pr-10',
    ]);
  }

  public function testAcquia(): void {
    $this->createAcquiaProject(['dev' => 'develop', 'test' => 'release/1', 'prod' => 'tags/1.0', 'ode1' => 'feature/a', 'ode2' => '', 'live' => 'main'], 'VORTEX_ENVIRONMENT_PROD=live');

    $this->assertTable([
      'Name Environment Type Branch',
      'prod live production main',
      'stage test stage release/1',
      'uat - - -',
      'dev dev development develop',
      '- ode1 preview feature/a',
      '- ode2 preview -',
      '- prod production tags/1.0',
    ]);
  }

  public function testNoEnvironments(): void {
    $this->createLagoonProject([]);

    $this->assertTable(['Name Environment Type Branch', 'prod - - -', 'stage - - -', 'uat - - -', 'dev - - -']);
  }

  /**
   * Asserts what the command prints between the lines about its step.
   *
   * @param list<string> $expected
   *   The rows, with 1 space between the cells.
   */
  protected function assertTable(array $expected): void {
    $tester = $this->runCommand(['command' => 'list environments']);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $rows = array_map(static fn(string $line): string => trim((string) preg_replace('/ +/', ' ', $line)), explode(PHP_EOL, trim($tester->getDisplay())));
    $this->assertSame(['[TASK] Print the environments', ...$expected, '[ OK ] print-environments'], $rows);
  }

}
