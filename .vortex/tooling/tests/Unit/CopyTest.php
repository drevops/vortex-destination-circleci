<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\EnvironmentDetector\Environment;
use DrevOps\VortexTooling\Copy;
use DrevOps\VortexTooling\Variables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests reading, writing and picking the names of copies.
 */
#[CoversClass(Copy::class)]
#[Group('cli')]
class CopyTest extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();

    self::envUnsetPrefix('AH_');
    self::envUnsetMultiple(['CI', 'CIRCLECI', 'GITHUB_WORKFLOW', 'GITLAB_CI']);
    Environment::reset();
  }

  protected function tearDown(): void {
    Environment::reset();

    parent::tearDown();
  }

  #[DataProvider('dataProviderParse')]
  public function testParse(string $name, array $expected): void {
    $copy = Copy::parse($name);

    $this->assertInstanceOf(Copy::class, $copy);
    $this->assertSame($expected, [$copy->dataset, $copy->from, $copy->sanitized, $copy->time->format('c'), $copy->extension]);
    $this->assertSame($name, (string) $copy);
  }

  public static function dataProviderParse(): array {
    $time = '2026-12-25T02:00:00+00:00';

    return [
      'sanitized dump' => ['db.prod.sanitized.20261225-020000.sql', ['db', 'prod', TRUE, $time, 'sql']],
      'raw dump' => ['db.prod.raw.20261225-020000.sql', ['db', 'prod', FALSE, $time, 'sql']],
      'second database from an origin' => ['db2.origin.sanitized.20261225-020000.sql', ['db2', 'origin', TRUE, $time, 'sql']],
      'files directory' => ['files.prod.sanitized.20261225-020000', ['files', 'prod', TRUE, $time, '']],
      'files archive' => ['files2.origin2.raw.20261225-020000.tar.gz', ['files2', 'origin2', FALSE, $time, 'tar.gz']],
      'pull request' => ['db.pr-123.raw.20261225-020000.sql', ['db', 'pr-123', FALSE, $time, 'sql']],
      'dots in a branch' => ['db.release-1.2.raw.20261225-020000.sql', ['db', 'release-1.2', FALSE, $time, 'sql']],
      'branch that looks like a mark' => ['db.a.sanitized.20200101-000000.raw.20261225-020000.sql', ['db', 'a.sanitized.20200101-000000', FALSE, $time, 'sql']],
    ];
  }

  #[DataProvider('dataProviderParseOtherName')]
  public function testParseOtherName(string $name): void {
    $this->assertNull(Copy::parse($name));
  }

  public static function dataProviderParseOtherName(): array {
    return [
      'empty' => [''],
      'client file' => ['client.sql'],
      'export of a script' => ['export_db_20261225_020000.sql'],
      'unknown dataset' => ['cache.prod.sanitized.20261225-020000.sql'],
      'no source' => ['db.sanitized.20261225-020000.sql'],
      'empty source' => ['db..sanitized.20261225-020000.sql'],
      'unknown mark' => ['db.prod.clean.20261225-020000.sql'],
      'mark in upper case' => ['db.prod.SANITIZED.20261225-020000.sql'],
      'date that does not exist' => ['db.prod.sanitized.20260230-020000.sql'],
      'time that does not exist' => ['db.prod.sanitized.20261225-250000.sql'],
      'other extension' => ['db.prod.sanitized.20261225-020000.sql.bak'],
      'temporary name' => ['.db.prod.sanitized.20261225-020000.sql.0a1b2c3d.tmp'],
      'path' => ['copies/db.prod.sanitized.20261225-020000.sql'],
      'path in the source' => ['db.../prod.sanitized.20261225-020000.sql'],
      'newline at the end' => ["db.prod.sanitized.20261225-020000.sql\n"],
    ];
  }

  #[DataProvider('dataProviderCreate')]
  public function testCreate(string $from, string $time, string $expected): void {
    $this->assertSame($expected, (string) new Copy('db', $from, TRUE, new \DateTimeImmutable($time), 'sql'));
  }

  public static function dataProviderCreate(): array {
    return [
      'UTC' => ['prod', '2026-12-25 02:00:00 UTC', 'db.prod.sanitized.20261225-020000.sql'],
      'other time zone' => ['prod', '2026-12-25 02:00:00 +11:00', 'db.prod.sanitized.20261224-150000.sql'],
      'branch with a slash' => ['feature/login', '2026-12-25 02:00:00 UTC', 'db.feature-login.sanitized.20261225-020000.sql'],
      'branch with other characters' => ["../a b'\n", '2026-12-25 02:00:00 UTC', 'db...-a-b--.sanitized.20261225-020000.sql'],
    ];
  }

  #[DataProvider('dataProviderCreateInvalid')]
  public function testCreateInvalid(string $dataset, string $from, string $extension): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('is not a valid name for a copy.');

    new Copy($dataset, $from, TRUE, new \DateTimeImmutable(), $extension);
  }

  public static function dataProviderCreateInvalid(): array {
    return [
      'dataset' => ['../db', 'prod', 'sql'],
      'source' => ['db', '', 'sql'],
      'extension' => ['db', 'prod', 'zip'],
    ];
  }

  #[DataProvider('dataProviderAsSanitized')]
  public function testAsSanitized(string $name): void {
    $this->assertSame('db.prod.sanitized.20261225-020000.sql', (string) Copy::parse($name)?->asSanitized());
  }

  public static function dataProviderAsSanitized(): array {
    return [
      'raw' => ['db.prod.raw.20261225-020000.sql'],
      'sanitized' => ['db.prod.sanitized.20261225-020000.sql'],
    ];
  }

  #[DataProvider('dataProviderFindNewest')]
  public function testFindNewest(array $names, string $dataset, bool $sanitized, ?string $expected): void {
    $this->assertSame((string) $expected, (string) Copy::findNewest($names, $dataset, $sanitized));
  }

  public static function dataProviderFindNewest(): array {
    $names = [
      'db.prod.sanitized.20261224-020000.sql',
      'db.stage.sanitized.20261225-020000.sql',
      'db.prod.sanitized.20261223-020000.sql',
      'db.prod.raw.20261226-020000.sql',
      'db2.origin.sanitized.20261227-020000.sql',
      'files.prod.sanitized.20261228-020000.tar.gz',
      'zzz.sql',
    ];

    return [
      'sanitized' => [$names, 'db', TRUE, 'db.stage.sanitized.20261225-020000.sql'],
      'raw' => [$names, 'db', FALSE, 'db.prod.raw.20261226-020000.sql'],
      'second database' => [$names, 'db2', TRUE, 'db2.origin.sanitized.20261227-020000.sql'],
      'files' => [$names, 'files', TRUE, 'files.prod.sanitized.20261228-020000.tar.gz'],
      'other mark only' => [$names, 'files', FALSE, NULL],
      'same time in any order' => [['db.b.raw.20261225-020000.sql', 'db.a.raw.20261225-020000.sql'], 'db', FALSE, 'db.b.raw.20261225-020000.sql'],
      'none' => [[], 'db', TRUE, NULL],
    ];
  }

  #[DataProvider('dataProviderPick')]
  public function testPick(array $copies, string $dataset, ?string $pulled_last, ?string $for_push): void {
    $dir = self::$tmp . '/copies';
    mkdir($dir);

    foreach ($copies as $name => $date) {
      str_ends_with($name, '/') ? mkdir($dir . '/' . $name) : file_put_contents($dir . '/' . $name, 'data');
      touch($dir . '/' . $name, (int) strtotime($date . ' UTC'));
    }

    $this->assertSame((string) $pulled_last, (string) Copy::findPulledLast($dir, $dataset));
    $this->assertSame((string) $for_push, (string) Copy::findForPush($dir, $dataset, TRUE));
  }

  public static function dataProviderPick(): array {
    $exported = '2026-12-25 02:00:00';

    return [
      'nothing here' => [[], 'db', NULL, NULL],
      'pulled last wins over the latest name' => [
        ['db.prod.sanitized.20261220-020000.sql' => '2026-12-26 10:00:00', 'db.prod.raw.20261225-020000.sql' => '2026-12-26 09:00:00'],
        'db', 'db.prod.sanitized.20261220-020000.sql', NULL,
      ],
      'pulled in the same second' => [
        ['db.prod.raw.20261225-020000.sql' => '2026-12-26 09:00:00', 'db.prod.sanitized.20261220-020000.sql' => '2026-12-26 09:00:00'],
        'db', 'db.prod.raw.20261225-020000.sql', NULL,
      ],
      'export is pushed and never loaded' => [
        ['db.local.sanitized.20261225-020000.sql' => $exported, 'db.prod.sanitized.20261220-020000.sql' => '2026-12-21 09:00:00'],
        'db', 'db.prod.sanitized.20261220-020000.sql', 'db.local.sanitized.20261225-020000.sql',
      ],
      'only an export' => [
        ['db.local.sanitized.20261225-020000.sql' => $exported],
        'db', NULL, 'db.local.sanitized.20261225-020000.sql',
      ],
      'local export of a colleague is loaded and not pushed' => [
        ['db.local.sanitized.20261225-020000.sql' => '2026-12-26 09:00:00'],
        'db', 'db.local.sanitized.20261225-020000.sql', NULL,
      ],
      'pulled from an origin is loaded and pushed' => [
        ['db2.origin2.sanitized.20261225-020000.sql' => '2026-12-26 09:00:00'],
        'db2', 'db2.origin2.sanitized.20261225-020000.sql', 'db2.origin2.sanitized.20261225-020000.sql',
      ],
      'raw export is not pushed as sanitized' => [
        ['db.local.raw.20261225-020000.sql' => $exported],
        'db', NULL, NULL,
      ],
      'other names are left out' => [
        ['client.sql' => '2026-12-26 09:00:00', '.db.prod.sanitized.20261225-020000.sql.0a1b2c3d.tmp' => $exported, 'db.prod.sanitized.20261225-020000.sql/' => $exported, 'db.prod.sanitized.20261225-020000' => $exported],
        'db', NULL, NULL,
      ],
      'files are directories' => [
        ['files.prod.sanitized.20261225-020000/' => $exported, 'files.origin.sanitized.20261226-020000' => '2026-12-26 09:00:00', 'files.origin.sanitized.20261226-020000.tar.gz' => '2026-12-26 09:00:00'],
        'files', NULL, 'files.prod.sanitized.20261225-020000',
      ],
    ];
  }

  public function testPickWithoutDirectory(): void {
    $this->assertNotInstanceOf(Copy::class, Copy::findPulledLast(self::$tmp . '/missing', 'db'));
    $this->assertNotInstanceOf(Copy::class, Copy::findForPush(self::$tmp . '/missing', 'db', TRUE));
  }

  #[DataProvider('dataProviderGetDir')]
  public function testGetDir(array $platform, array $variables, string $dataset, string $expected): void {
    self::envSetMultiple($platform);

    $this->assertSame($expected, Copy::getDir(new Variables($variables, [], []), $dataset));
  }

  public static function dataProviderGetDir(): array {
    $acquia = ['AH_SITE_ENVIRONMENT' => 'prod'];
    $lagoon = ['LAGOON_KUBERNETES' => 'cluster'];

    return [
      'local' => [[], [], 'db', './.data'],
      'CI' => [['GITHUB_WORKFLOW' => 'Test'], [], 'db', './.data'],
      'Lagoon' => [$lagoon, [], 'db', './web/sites/default/files/private/copies'],
      'Acquia with another web root' => [$acquia, ['WEBROOT' => 'docroot'], 'db', './docroot/sites/default/files/private/copies'],
      'other private files directory' => [$lagoon, ['DRUPAL_PRIVATE_FILES' => 'sites/default/private/'], 'db', './web/sites/default/private/copies'],
      'absolute private files directory' => [$acquia, ['DRUPAL_PRIVATE_FILES' => '/mnt/files/private'], 'db', '/mnt/files/private/copies'],
      'variable' => [$lagoon, ['VORTEX_DB_DIR' => '/data/'], 'db', '/data'],
      'root directory' => [[], ['VORTEX_DB_DIR' => '/'], 'db', '/'],
      'files are kept with the database' => [[], ['VORTEX_DB_DIR' => '/data'], 'files', '/data'],
      'second database has its own variable' => [[], ['VORTEX_DB_DIR' => '/data', 'VORTEX_DB2_DIR' => '/data2'], 'db2', '/data2'],
      'second database does not fall back' => [[], ['VORTEX_DB_DIR' => '/data'], 'db2', './.data'],
    ];
  }

  public function testGetDirEmpty(): void {
    $this->expectException(\UnexpectedValueException::class);
    $this->expectExceptionMessage('VORTEX_DB_DIR is empty.');

    Copy::getDir(new Variables(['VORTEX_DB_DIR' => ''], [], []));
  }

}
