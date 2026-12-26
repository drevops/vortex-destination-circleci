<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use DrevOps\VortexTooling\Command\ShowStepsCommand;
use DrevOps\VortexTooling\Command\VortexCommand;
use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Mark;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Settings;
use DrevOps\VortexTooling\StepScripts;
use DrevOps\VortexTooling\Tests\Fixtures\Command\ExampleCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests the project's own scripts for the steps of a command.
 */
#[CoversClass(StepScripts::class)]
#[CoversClass(Contract::class)]
#[CoversClass(ShowStepsCommand::class)]
#[CoversClass(VortexCommand::class)]
#[CoversClass(Settings::class)]
#[Group('cli')]
class StepScriptsTest extends CommandTestCase {

  const DIR = 'scripts/vortex/example';

  protected function setUp(): void {
    parent::setUp();

    self::envSet('VORTEX_EXAMPLE_PLACE', 'here');
    // Symfony wraps an error at the terminal's width.
    self::envSet('COLUMNS', '300');
  }

  #[DataProvider('dataProviderOrder')]
  public function testOrder(array $scripts, array $expected): void {
    $this->writeLogScripts($scripts);

    $tester = $this->runExample();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($expected, $this->readLog());
  }

  public static function dataProviderOrder(): array {
    return [
      'no scripts' => [[], ['prepare', 'import']],
      'before a step' => [['import.before.sh'], ['prepare', 'import.before.sh', 'import']],
      'after a step' => [['prepare.after.sh'], ['prepare', 'prepare.after.sh', 'import']],
      'instead of a step' => [['import.sh'], ['prepare', 'import.sh']],
      'around the whole command' => [['before.sh', 'after.sh'], ['before.sh', 'prepare', 'import', 'after.sh']],
      'PHP' => [
        ['before.php', 'import.before.php', 'import.php', 'import.after.php', 'after.php'],
        ['before.php', 'prepare', 'import.before.php', 'import.php', 'import.after.php', 'after.php'],
      ],
      'every place' => [
        ['before.sh', 'prepare.before.sh', 'prepare.sh', 'prepare.after.sh', 'import.before.php', 'import.sh', 'import.after.sh', 'after.php'],
        ['before.sh', 'prepare.before.sh', 'prepare.sh', 'prepare.after.sh', 'import.before.php', 'import.sh', 'import.after.sh', 'after.php'],
      ],
      'files with other names do not run' => [['import.txt', 'import.before.sh.bak', 'other.sh', 'import', '.sh'], ['prepare', 'import']],
    ];
  }

  #[DataProvider('dataProviderScriptsDir')]
  public function testScriptsDir(string $value, string $dir, array $expected): void {
    self::envSet('VORTEX_SCRIPTS_DIR', $value);
    $this->writeLogScripts(['import.sh'], $dir);

    $tester = $this->runExample();

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame($expected, $this->readLog());
  }

  public static function dataProviderScriptsDir(): array {
    return [
      'other directory' => ['./custom', 'custom/example', ['prepare', 'import.sh']],
      'trailing slash' => ['custom/', 'custom/example', ['prepare', 'import.sh']],
      'starts with a hyphen' => ['./-custom', '-custom/example', ['prepare', 'import.sh']],
      'default is not used as well' => ['custom', self::DIR, ['prepare', 'import']],
      'empty turns the scripts off' => ['', self::DIR, ['prepare', 'import']],
    ];
  }

  public function testCommandOfSeveralWords(): void {
    $this->writeLogScripts(['import.sh'], 'scripts/vortex/example-of-words');

    $tester = $this->runExample('example of words');

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame(['prepare', 'import.sh'], $this->readLog());
  }

  #[DataProvider('dataProviderFailedScript')]
  public function testFailedScript(string $script, string $content, int $exit_code, array $expected_log): void {
    $this->writeLogScripts(['after.sh']);
    $this->writeScript($script, $content);

    $tester = $this->runExample();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString(sprintf('The script %s/%s failed with exit code %d.', self::DIR, $script, $exit_code), $this->normalize($tester->getErrorOutput()));
    $this->assertStringContainsString('[FAIL]', $tester->getDisplay());
    $this->assertSame($expected_log, $this->readLog());
  }

  public static function dataProviderFailedScript(): array {
    return [
      'before the command' => ['before.sh', 'exit 3', 3, []],
      'before a step' => ['import.before.sh', 'exit 3', 3, ['prepare']],
      'instead of a step' => ['import.sh', 'exit 3', 3, ['prepare']],
      'after a step' => ['prepare.after.sh', 'exit 3', 3, ['prepare']],
      'PHP' => ['prepare.after.php', '<?php exit(4);', 4, ['prepare']],
    ];
  }

  #[DataProvider('dataProviderContract')]
  public function testContract(\Closure $check, ?string $script, string $expected_error, array $expected_log): void {
    if ($script !== NULL) {
      $this->writeLogScripts([$script]);
    }

    $this->writeLogScripts(['import.after.sh']);

    $tester = $this->runExample(contract: new Contract('the database is here', $check));

    $this->assertSame($expected_error === '' ? 0 : 1, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString($expected_error, $this->normalize($tester->getErrorOutput()));
    $this->assertSame($expected_log, $this->readLog());
  }

  public static function dataProviderContract(): array {
    $passes = static fn(): bool => TRUE;
    $fails = static fn(): bool => FALSE;
    $throws = static fn(): never => throw new \RuntimeException('No connection.');
    $named = 'The script scripts/vortex/example/import.sh replaced the step "import" and broke its contract. Expected after the step: the database is here.';

    return [
      'built-in step keeps it' => [$passes, NULL, '', ['prepare', 'import', 'import.after.sh']],
      'built-in step breaks it' => [$fails, NULL, 'Expected after the step: the database is here.', ['prepare', 'import']],
      'script keeps it' => [$passes, 'import.sh', '', ['prepare', 'import.sh', 'import.after.sh']],
      'script breaks it' => [$fails, 'import.sh', $named, ['prepare', 'import.sh']],
      'check of a script throws' => [$throws, 'import.sh', $named . ' No connection.', ['prepare', 'import.sh']],
    ];
  }

  #[DataProvider('dataProviderEnvironment')]
  public function testEnvironment(string $script, string $expected_file): void {
    file_put_contents('.env', "OTHER_NAME=from-file\nVORTEX_EXAMPLE_REGION=from-file");
    $this->writeScript($script, 'echo "env:$VORTEX_EXAMPLE_REGION,$VORTEX_EXAMPLE_OVERRIDE,$VORTEX_EXAMPLE_RETRIES,$OTHER_NAME,${VORTEX_STEP_FILE-unset}"');

    $contract = new Contract('it is done', static fn(): bool => TRUE, ['VORTEX_STEP_FILE' => static fn(): string => 'db.sql']);
    $tester = $this->runExample(options: ['--region' => 'from-option', '--replace' => TRUE], contract: $contract);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('env:from-option,1,3,from-file,' . $expected_file . PHP_EOL, $tester->getDisplay());
  }

  public static function dataProviderEnvironment(): array {
    return [
      'instead of a step' => ['import.sh', 'db.sql'],
      'before a step' => ['import.before.sh', 'db.sql'],
      'after a step' => ['import.after.sh', 'db.sql'],
      'the whole command' => ['before.sh', 'unset'],
      'step without a contract' => ['prepare.sh', 'unset'],
    ];
  }

  public function testScriptGetsChangedSettings(): void {
    self::envSet('VORTEX_EXAMPLE_REGION', 'from-shell');
    self::envSet('VORTEX_EXAMPLE_MAX_AGE', '');
    $this->writeScript('import.sh', 'echo "env:$VORTEX_EXAMPLE_REGION,$VORTEX_EXAMPLE_TABLES,${VORTEX_EXAMPLE_MAX_AGE-unset}"');

    $command = new ExampleCommand(stepsCallback: function (): void {
      // @phpstan-ignore-next-line
      $this->region = 'corrected';
      // @phpstan-ignore-next-line
      $this->tables = ['one', 'two'];
      // @phpstan-ignore-next-line
      $this->step('import', 'Import it', fn(): null => NULL);
    });
    $tester = $this->runCommand(['command' => 'example'], $command);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('env:corrected,one,two,' . PHP_EOL, $tester->getDisplay());
  }

  public function testGivenValueMustBeScalar(): void {
    $contract = new Contract('it is done', static fn(): bool => TRUE, ['VORTEX_STEP_FILE' => static fn(): array => []]);

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('A value that a step is given must be a string.');

    $contract->getGiven();
  }

  public function testScriptsDoNotRunWhenStartupFails(): void {
    self::envUnset('VORTEX_EXAMPLE_PLACE');
    $this->writeLogScripts(['before.sh', 'prepare.sh', 'after.sh']);

    $tester = $this->runExample();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('VORTEX_EXAMPLE_PLACE is required', $tester->getErrorOutput());
    $this->assertSame([], $this->readLog());
  }

  #[DataProvider('dataProviderScriptsDoNotRunWithoutApproval')]
  public function testScriptsDoNotRunWithoutApproval(Facts $facts, array $options, int $expected_code): void {
    $this->writeLogScripts(['before.sh', 'import.before.sh', 'import.sh', 'import.after.sh', 'after.sh']);

    $tester = $this->runExample(options: $options, facts: $facts);

    $this->assertSame($expected_code, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertSame([], $this->readLog());
  }

  public static function dataProviderScriptsDoNotRunWithoutApproval(): array {
    return [
      'refused by the approval' => [new Facts(Operation::Import, Location::Production, mark: Mark::Raw, isMarkNamed: TRUE, copy: Mark::Raw, isCopyNamed: TRUE, hasData: TRUE, environment: 'prod'), ['--yes' => TRUE], 1],
      'dry run' => [new Facts(Operation::Write), ['--dry-run' => TRUE], 0],
    ];
  }

  public function testApprovalIsNotGivenToScripts(): void {
    $this->writeScript('import.sh', 'echo "approval:${VORTEX_YES-unset}"');

    $tester = $this->runExample(options: ['--yes' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString('approval:unset', $tester->getDisplay());
  }

  public function testSameScriptTwice(): void {
    $this->writeLogScripts(['import.sh', 'import.php']);

    $tester = $this->runExample();

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString('scripts/vortex/example/import.php and scripts/vortex/example/import.sh do the same. Remove one of them.', $this->normalize($tester->getErrorOutput()));
    $this->assertSame([], $this->readLog());
  }

  public function testPreviewNamesScripts(): void {
    $this->writeLogScripts(['before.sh', 'import.sh', 'import.after.sh']);

    $display = $this->runExample()->getDisplay();
    $preview = substr($display, 0, (int) strpos($display, '[TASK]'));

    $this->assertMatchesRegularExpression('#import\s+Import it\s+changes the database\s+replaced by scripts/vortex/example/import\.sh, after it scripts/vortex/example/import\.after\.sh#', $preview);
    $this->assertStringContainsString('The whole command: before it scripts/vortex/example/before.sh', $preview);
  }

  public function testShowSteps(): void {
    $this->writeLogScripts(['before.sh', 'import.before.sh', 'import.php', 'typo.sh']);

    $contract = new Contract('the database is here', static fn(): bool => TRUE, ['VORTEX_STEP_FILE' => 'secret-value']);
    $tester = $this->runCommand(['command' => 'show steps', 'name' => ['example']], $this->createExample('example', $contract));

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString(<<<'TEXT'
example [changed]
  before it scripts/vortex/example/before.sh
prepare: Prepare it
import: Import it [changed]
  changes the database
  given VORTEX_STEP_FILE
  must be true after it: the database is here
  before it scripts/vortex/example/import.before.sh
  replaced by scripts/vortex/example/import.php
Scripts that match no step
  scripts/vortex/example/typo.sh

TEXT, $tester->getDisplay());
    $this->assertSame([], $this->readLog(), 'No step and no script runs.');
  }

  public function testShowStepsWithOwnScript(): void {
    $this->writeLogScripts(['before.sh'], 'scripts/vortex/show-steps');

    $tester = $this->runCommand(['command' => 'show steps', 'name' => ['show', 'steps']]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString("show steps [changed]\n  before it scripts/vortex/show-steps/before.sh\nprint-steps: Print the steps\n", $tester->getDisplay());
    $this->assertSame(['before.sh'], $this->readLog());
  }

  public function testShowStepsDryRun(): void {
    $tester = $this->runCommand(['command' => 'show steps', 'name' => ['show', 'variables'], '--dry-run' => TRUE]);

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertMatchesRegularExpression('/print-steps\s+Print the steps/', $tester->getDisplay());
    $this->assertStringNotContainsString('print-variables', $tester->getDisplay());
  }

  #[DataProvider('dataProviderShowStepsOfOtherCommands')]
  public function testShowStepsOfOtherCommands(array $name, int $expected_code, string $expected): void {
    self::envUnset('VORTEX_EXAMPLE_PLACE');

    $tester = $this->runCommand(['command' => 'show steps', 'name' => $name], $this->createExample('example'));

    $this->assertSame($expected_code, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertStringContainsString($expected, $this->normalize($tester->getDisplay() . $tester->getErrorOutput()));
  }

  public static function dataProviderShowStepsOfOtherCommands(): array {
    return [
      'several words' => [['show', 'variables'], 0, 'show variables print-variables: Print the variables'],
      'itself' => [['show', 'steps'], 0, 'show steps print-steps: Print the steps [ OK ] print-steps'],
      'built into Symfony' => [['list'], 1, 'The command "list" has no steps.'],
      'unknown' => [['missing'], 1, 'The command "missing" does not exist.'],
      'missing setting' => [['example'], 1, 'The steps of "example" cannot be listed: VORTEX_EXAMPLE_PLACE is required, but it is not set.'],
    ];
  }

  /**
   * Creates a command with 2 steps, which write their names to the log.
   */
  protected function createExample(string $name, ?Contract $contract = NULL, ?Facts $facts = NULL): ExampleCommand {
    return new ExampleCommand($name, function () use ($contract): void {
      // @phpstan-ignore-next-line
      $this->step('prepare', 'Prepare it', fn(): int|false => file_put_contents('log', "prepare\n", FILE_APPEND));
      // @phpstan-ignore-next-line
      $this->step('import', 'Import it', fn(): int|false => file_put_contents('log', "import\n", FILE_APPEND), changes: 'the database', contract: $contract);
    }, $facts ?? new Facts(Operation::Write));
  }

  /**
   * Runs the command with 2 steps.
   */
  protected function runExample(string $name = 'example', array $options = [], ?Contract $contract = NULL, ?Facts $facts = NULL): ApplicationTester {
    return $this->runCommand(['command' => $name] + $options, $this->createExample($name, $contract, $facts));
  }

  /**
   * Writes scripts that write their names to the log.
   */
  protected function writeLogScripts(array $names, string $dir = self::DIR): void {
    foreach ($names as $name) {
      $this->writeScript($name, str_ends_with($name, '.php') ? sprintf('<?php file_put_contents("log", "%s\n", FILE_APPEND);', $name) : sprintf('echo "%s" >> log', $name), $dir);
    }
  }

  /**
   * Writes a script.
   */
  protected function writeScript(string $name, string $content, string $dir = self::DIR): void {
    if (!is_dir($dir)) {
      mkdir($dir, 0755, TRUE);
    }

    file_put_contents($dir . '/' . $name, $content . PHP_EOL);
  }

  /**
   * Reads the names of the steps and scripts that ran, in order.
   */
  protected function readLog(): array {
    return is_file('log') ? file('log', FILE_IGNORE_NEW_LINES) ?: [] : [];
  }

  /**
   * Joins the lines of an error, which Symfony wraps at the terminal's width.
   */
  protected function normalize(string $output): string {
    return trim((string) preg_replace('/\s+/', ' ', $output));
  }

}
