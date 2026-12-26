<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit\Command;

use AlexSkrypnyk\Prompty\PromptyTestTrait;
use DrevOps\VortexTooling\Command\EnvironmentsTrait;
use DrevOps\VortexTooling\Environments;
use DrevOps\VortexTooling\EnvironmentTypeDetector;
use DrevOps\VortexTooling\HostingEnvironment;
use DrevOps\VortexTooling\Questions;
use DrevOps\VortexTooling\Tests\Fixtures\Command\EnvironmentCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests finding an environment by a role, a branch or a pull request.
 */
#[CoversClass(Environments::class)]
#[CoversClass(EnvironmentTypeDetector::class)]
#[CoversClass(HostingEnvironment::class)]
#[CoversClass(Questions::class)]
#[CoversTrait(EnvironmentsTrait::class)]
#[Group('cli')]
class EnvironmentsTraitTest extends EnvironmentsTestCase {

  use PromptyTestTrait;

  const LAGOON_ENVIRONMENTS = ['production' => 'production', 'main' => 'development', 'develop' => 'development', 'feature/a' => 'development', 'pr-123' => 'development'];

  const ACQUIA_ENVIRONMENTS = ['dev' => 'develop', 'test' => 'release/1', 'prod' => 'tags/1.0', 'ode1' => 'feature/a'];

  protected function tearDown(): void {
    $this->promptyTearDown();

    parent::tearDown();
  }

  #[DataProvider('dataProviderFound')]
  public function testFound(string $hosting, array $environments, string $env, string $word, string $expected): void {
    $hosting === 'lagoon' ? $this->createLagoonProject($environments, $env) : $this->createAcquiaProject($environments, $env);

    $tester = $this->runCommand(['command' => 'use environment', '--from' => $word, '--yes' => TRUE], new EnvironmentCommand());

    $this->assertSame(0, $tester->getStatusCode(), $tester->getErrorOutput());
    $this->assertMatchesRegularExpression('/^ *From +' . preg_quote($expected, '/') . ' *$/m', $tester->getDisplay());
    $id = explode(':', $expected)[0];
    $this->assertStringContainsString('Used ' . ($hosting === 'lagoon' ? '' : 'id-') . $id . PHP_EOL, $tester->getDisplay());
  }

  public static function dataProviderFound(): array {
    $lagoon = self::LAGOON_ENVIRONMENTS;
    $acquia = self::ACQUIA_ENVIRONMENTS;

    return [
      'Lagoon prod' => ['lagoon', $lagoon, '', 'prod', 'production: the Production environment (prod), branch production'],
      'Lagoon stage is main when it is not Production' => ['lagoon', $lagoon, '', 'stage', 'main: the Stage environment (stage), branch main'],
      'Lagoon stage is master when it is not Production' => ['lagoon', ['live' => 'production', 'master' => 'development'], '', 'stage', 'master: the Stage environment (stage), branch master'],
      'Lagoon stage is a release' => ['lagoon', ['main' => 'production', 'release/1' => 'development'], '', 'stage', 'release/1: the Stage environment (stage), branch release/1'],
      'Lagoon stage is a hotfix' => ['lagoon', ['main' => 'production', 'hotfix/1' => 'development'], '', 'stage', 'hotfix/1: the Stage environment (stage), branch hotfix/1'],
      'Lagoon dev' => ['lagoon', $lagoon, '', 'dev', 'develop: the Development environment (dev), branch develop'],
      'Lagoon branch' => ['lagoon', $lagoon, '', 'feature/a', 'feature/a: a preview environment, branch feature/a'],
      'Lagoon pull request' => ['lagoon', $lagoon, '', 'pr-123', 'pr-123: a preview environment'],
      'Lagoon branch with a role' => ['lagoon', $lagoon, '', 'main', 'main: the Stage environment (stage), branch main'],
      'Lagoon role wins over a branch' => ['lagoon', $lagoon + ['dev' => 'development'], '', 'dev', 'develop: the Development environment (dev), branch develop'],

      'Acquia prod' => ['acquia', $acquia, '', 'prod', 'prod: the Production environment (prod), branch tags/1.0'],
      'Acquia stage is test' => ['acquia', $acquia, '', 'stage', 'test: the Stage environment (stage), branch release/1'],
      'Acquia stage is stage' => ['acquia', ['stage' => 'main'], '', 'stage', 'stage: the Stage environment (stage), branch main'],
      'Acquia dev' => ['acquia', $acquia, '', 'dev', 'dev: the Development environment (dev), branch develop'],
      'Acquia branch is the slot that runs it' => ['acquia', $acquia, '', 'feature/a', 'ode1: a preview environment, branch feature/a'],
      'Acquia name of a preview' => ['acquia', $acquia, '', 'ode1', 'ode1: a preview environment, branch feature/a'],
      'Acquia pull request with its own environment' => ['acquia', $acquia + ['pr-123' => ''], '', 'pr-123', 'pr-123: a preview environment'],
      'Acquia branch wins over a name' => ['acquia', ['ode1' => 'a', 'ode2' => 'ode1'], '', 'ode1', 'ode2: a preview environment, branch ode1'],

      'own name for prod' => ['lagoon', $lagoon, 'VORTEX_ENVIRONMENT_PROD=main', 'prod', 'main: the Production environment (prod), branch main'],
      'own name for stage' => ['lagoon', $lagoon, 'VORTEX_ENVIRONMENT_STAGE=pr-123', 'stage', 'pr-123: the Stage environment (stage)'],
      'own pattern for uat' => ['lagoon', $lagoon, 'VORTEX_ENVIRONMENT_UAT="uat, feature/*"', 'uat', 'feature/a: the UAT environment (uat), branch feature/a'],
      'own name for dev on Acquia' => ['acquia', $acquia, 'VORTEX_ENVIRONMENT_DEV=ode1', 'dev', 'ode1: the Development environment (dev), branch feature/a'],
      'empty own name' => ['lagoon', $lagoon, 'VORTEX_ENVIRONMENT_PROD=', 'prod', 'production: the Production environment (prod), branch production'],
    ];
  }

  #[DataProvider('dataProviderNotFound')]
  public function testNotFound(string $hosting, array $environments, string $env, string $word, array $expected): void {
    $hosting === 'lagoon' ? $this->createLagoonProject($environments, $env) : $this->createAcquiaProject($environments, $env);

    $tester = $this->runCommand(['command' => 'use environment', '--from' => $word, '--yes' => TRUE], new EnvironmentCommand(TRUE));

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringNotContainsString('Used', $tester->getDisplay());

    foreach ($expected as $text) {
      $this->assertStringContainsString($text, $tester->getErrorOutput());
    }
  }

  public static function dataProviderNotFound(): array {
    $hosting_has = 'The hosting has:' . PHP_EOL . PHP_EOL;
    $uat = 'No environment matches "uat". To name one, set VORTEX_ENVIRONMENT_UAT. ' . $hosting_has;

    return [
      'Lagoon uat' => ['lagoon', self::LAGOON_ENVIRONMENTS, '', 'uat', [$uat . '  production: the Production environment (prod), branch production']],
      'Acquia uat' => ['acquia', self::ACQUIA_ENVIRONMENTS, '', 'uat', [$uat . '  dev: the Development environment (dev), branch develop']],
      'Lagoon branch' => ['lagoon', self::LAGOON_ENVIRONMENTS, '', 'feature/b', ['No environment matches "feature/b". ' . $hosting_has]],
      'Acquia branch that no slot runs' => ['acquia', self::ACQUIA_ENVIRONMENTS, '', 'feature/b', ['No environment matches "feature/b". ' . $hosting_has, '  ode1: a preview environment, branch feature/a']],
      'Acquia pull request' => ['acquia', self::ACQUIA_ENVIRONMENTS, '', 'pr-123', ['No environment matches "pr-123".']],
      'own name without an environment' => ['lagoon', self::LAGOON_ENVIRONMENTS, 'VORTEX_ENVIRONMENT_PROD=live', 'prod', ['No environment matches "prod". To name one, set VORTEX_ENVIRONMENT_PROD.']],
      'no environments' => ['lagoon', [], '', 'feature/b', ['No environment matches "feature/b". The hosting has no environments.']],
    ];
  }

  #[DataProvider('dataProviderSeveralWithoutTerminal')]
  public function testSeveralWithoutTerminal(string $hosting, array $environments, array $input, string $expected): void {
    $hosting === 'lagoon' ? $this->createLagoonProject($environments) : $this->createAcquiaProject($environments);

    $tester = $this->runCommand(['command' => 'use environment', '--yes' => TRUE] + $input, new EnvironmentCommand());

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getErrorOutput());
    $this->assertStringNotContainsString('Used', $tester->getDisplay());
  }

  public static function dataProviderSeveralWithoutTerminal(): array {
    return [
      'releases' => [
        'lagoon',
        ['main' => 'production', 'release/1' => 'development', 'hotfix/2' => 'development'],
        ['--from' => 'stage'],
        <<<'TEXT'
        Several environments match "stage". Run 1 of these commands instead:

          vendor/bin/vortex use environment --yes --from=release/1
            release/1: the Stage environment (stage), branch release/1
          vendor/bin/vortex use environment --yes --from=hotfix/2
            hotfix/2: the Stage environment (stage), branch hotfix/2
        TEXT,
      ],
      'slots with the same branch' => [
        'acquia',
        ['dev' => 'develop', 'ode1' => 'develop'],
        ['--from' => 'develop'],
        <<<'TEXT'
          vendor/bin/vortex use environment --yes --from=dev
            dev: the Development environment (dev), branch develop
          vendor/bin/vortex use environment --yes --from=ode1
            ode1: a preview environment, branch develop
        TEXT,
      ],
      'branch with an apostrophe' => [
        'acquia',
        ['ode1' => "feature/o'brien", 'ode2' => "feature/o'brien"],
        ['--from' => "feature/o'brien", '--correction-delay' => '0'],
        "  vendor/bin/vortex use environment --yes --correction-delay=0 --from=ode1\n",
      ],
      'slots of a role, 1 of them named after it' => [
        'acquia',
        ['stage' => 'main', 'test' => 'main'],
        ['--from' => 'stage'],
        <<<'TEXT'
          VORTEX_ENVIRONMENT_STAGE=stage vendor/bin/vortex use environment --yes --from=stage
            stage: the Stage environment (stage), branch main
          vendor/bin/vortex use environment --yes --from=test
            test: the Stage environment (stage), branch main
        TEXT,
      ],
    ];
  }

  public function testCommandToChooseFromIsUsable(): void {
    $this->createAcquiaProject(['stage' => 'main', 'test' => 'main']);
    self::envSet('VORTEX_ENVIRONMENT_STAGE', 'stage');

    $tester = $this->runCommand(['command' => 'use environment', '--from' => 'stage', '--yes' => TRUE], new EnvironmentCommand());

    $this->assertStringContainsString('Used id-stage', $tester->getDisplay(), $tester->getErrorOutput());
  }

  #[DataProvider('dataProviderSeveralInTerminal')]
  public function testSeveralInTerminal(string $keys, int $expected_code, string $expected): void {
    $this->createLagoonProject(['main' => 'production', 'release/1' => 'development', 'hotfix/2' => 'development']);
    $this->promptyInput($keys);

    $tester = $this->runCommand(['command' => 'use environment', '--from' => 'stage', '--yes' => TRUE], new EnvironmentCommand(TRUE));

    $this->assertStringContainsString('Several environments match "stage". Which one?', $tester->getDisplay());
    $this->assertSame($expected_code, $tester->getStatusCode());
    $this->assertStringContainsString($expected, $tester->getDisplay() . $tester->getErrorOutput());
  }

  public static function dataProviderSeveralInTerminal(): array {
    return [
      'first' => [self::KEY_ENTER, 0, 'Used release/1'],
      'second' => [self::KEY_DOWN . self::KEY_ENTER, 0, 'Used hotfix/2'],
      'none' => ['', 1, 'Run 1 of these commands instead:'],
    ];
  }

  #[DataProvider('dataProviderSettingProblem')]
  public function testSettingProblem(string $env, string $expected): void {
    file_put_contents('.env', $env);

    $tester = $this->runCommand(['command' => 'use environment', '--from' => 'prod'], new EnvironmentCommand());

    $this->assertSame(1, $tester->getStatusCode());
    $this->assertStringContainsString(str_replace(' ', '', $expected), (string) preg_replace('/\s+/', '', $tester->getErrorOutput()), 'The console wraps a long message.');
  }

  public static function dataProviderSettingProblem(): array {
    return [
      'no hosting' => ['', 'VORTEX_HOSTING is required to find an environment, but it has no value. Set it to lagoon or acquia.'],
      'unknown hosting' => ['VORTEX_HOSTING=example', 'VORTEX_HOSTING must be lagoon or acquia, but it is "example".'],
      'no Acquia application' => ['VORTEX_HOSTING=acquia', 'VORTEX_HOSTING_ACQUIA_APP_NAME is required to find an environment, but it has no value.'],
    ];
  }

  #[DataProvider('dataProviderProjectFile')]
  public function testProjectFile(?string $code, string $env, string $file, string $word, string $expected): void {
    $this->createLagoonProject(['main' => 'production', 'feature/a' => 'development'], $env);
    unlink('web/sites/default/includes/settings.environment.php');

    if ($code !== NULL) {
      mkdir(dirname($file), 0777, TRUE);
      file_put_contents($file, "<?php\n" . $code);
    }

    $tester = $this->runCommand(['command' => 'use environment', '--from' => $word, '--yes' => TRUE], new EnvironmentCommand());

    $this->assertStringContainsString($expected, (string) preg_replace('/\s+/', ' ', $tester->getDisplay() . $tester->getErrorOutput()));
  }

  public static function dataProviderProjectFile(): array {
    $rule = "print 'noise'; if (getenv('LAGOON_GIT_BRANCH') === 'feature/a') { putenv('ENVIRONMENT_TYPE=uat'); }";

    return [
      'no file' => [NULL, '', '', 'prod', 'Used main'],
      'own rule in another web root' => [$rule, 'WEBROOT=docroot', 'docroot/sites/default/includes/settings.environment.php', 'uat', 'Used feature/a'],
      'broken file' => ["throw new \\Exception('Broken rule');", 'WEBROOT=docroot', 'docroot/sites/default/includes/settings.environment.php', 'prod', 'Cannot detect the type of the environment "main".'],
    ];
  }

}
