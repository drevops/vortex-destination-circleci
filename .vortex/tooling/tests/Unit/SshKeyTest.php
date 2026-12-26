<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\SshKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Process;

/**
 * Tests finding the SSH key file.
 */
#[CoversClass(SshKey::class)]
#[Group('cli')]
class SshKeyTest extends UnitTestCase {

  #[DataProvider('dataProviderFind')]
  public function testFind(array $keys, ?string $file, string $fingerprint, string $expected): void {
    $this->createDirectoryStructure(self::$tmp . '/.ssh', array_fill_keys($keys, ''));

    $actual = SshKey::find($file === NULL || $file === '' ? $file : self::$tmp . '/.ssh/' . $file, $fingerprint, self::$tmp);

    $this->assertSame($expected === '' ? '' : self::$tmp . '/.ssh/' . $expected, $actual);
  }

  public static function dataProviderFind(): array {
    return [
      'nothing' => [[], NULL, '', ''],
      'first usual file' => [['id_rsa', 'id_ed25519', 'id_ecdsa'], NULL, '', 'id_ed25519'],
      'second usual file' => [['id_rsa', 'id_ecdsa'], NULL, '', 'id_ecdsa'],
      'last usual file' => [['id_rsa', 'other'], NULL, '', 'id_rsa'],
      'configured file' => [['id_ed25519', 'other'], 'other', '', 'other'],
      'turned off' => [['id_ed25519', 'id_rsa_aabb'], '', 'aa:bb', ''],
      'MD5 fingerprint' => [['id_ed25519', 'id_rsa_aabb'], NULL, 'aa:bb', 'id_rsa_aabb'],
      'fingerprint before file' => [['other', 'id_rsa_aabb'], 'other', 'aa:bb', 'id_rsa_aabb'],
    ];
  }

  public function testFindBySha256(): void {
    mkdir(self::$tmp . '/.ssh/id_directory', 0755, TRUE);

    foreach (['id_first', 'id_second'] as $name) {
      (new Process(['ssh-keygen', '-q', '-t', 'ed25519', '-N', '', '-C', 'example', '-f', self::$tmp . '/.ssh/' . $name]))->mustRun();
    }

    $process = (new Process(['ssh-keygen', '-l', '-E', 'sha256', '-f', self::$tmp . '/.ssh/id_second']))->mustRun();

    $this->assertSame(self::$tmp . '/.ssh/id_second', SshKey::find(NULL, explode(' ', $process->getOutput())[1], self::$tmp));
  }

  #[DataProvider('dataProviderNotFound')]
  public function testNotFound(?string $file, string $fingerprint, string $expected): void {
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage($expected);

    SshKey::find($file, $fingerprint, '/missing');
  }

  public static function dataProviderNotFound(): array {
    return [
      'file' => ['/missing/key', '', 'The SSH key file "/missing/key" does not exist.'],
      'MD5 fingerprint' => [NULL, 'aa:bb', 'No SSH key in "/missing/.ssh" has the fingerprint "aa:bb".'],
      'SHA-256 fingerprint' => [NULL, 'SHA256:abc', 'No SSH key in "/missing/.ssh" has the fingerprint "SHA256:abc".'],
    ];
  }

}
