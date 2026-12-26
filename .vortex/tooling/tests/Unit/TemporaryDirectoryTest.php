<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Tests\Unit;

use DrevOps\VortexTooling\TemporaryDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the temporary directory.
 */
#[CoversClass(TemporaryDirectory::class)]
#[Group('cli')]
class TemporaryDirectoryTest extends UnitTestCase {

  public function testIsPrivateAndRemoved(): void {
    $parent = self::$tmp . '/a/b';
    file_put_contents(self::$tmp . '/kept', 'kept');
    mkdir(self::$tmp . '/kept-dir');
    file_put_contents(self::$tmp . '/kept-dir/file', 'kept');

    $directory = new TemporaryDirectory($parent . '/', 'example');
    $other = new TemporaryDirectory($parent, 'example');
    $path = $directory->path;

    $this->assertStringStartsWith(realpath($parent) . '/example-', $path);
    $this->assertNotSame($path, $other->path);
    $this->assertSame(0700, fileperms($path) & 0777);

    $this->createDirectoryStructure($path, ['file' => '', '.hidden' => '', 'dir' => ['file' => '', 'empty' => []]]);
    symlink(self::$tmp . '/kept', $path . '/link');
    symlink(self::$tmp . '/kept-dir', $path . '/link-dir');

    unset($directory);

    $this->assertSame([$other->path], glob(realpath($parent) . '/*'));
    $this->assertStringEqualsFile(self::$tmp . '/kept', 'kept');
    $this->assertStringEqualsFile(self::$tmp . '/kept-dir/file', 'kept');
  }

  public function testAlreadyRemoved(): void {
    $directory = new TemporaryDirectory(self::$tmp, 'example');
    rmdir($directory->path);
    unset($directory);

    $this->assertSame([], glob(self::$tmp . '/example-*'));
  }

  public function testNotWritable(): void {
    file_put_contents(self::$tmp . '/file', '');

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage(sprintf('The directory "%s/file" is not writable.', self::$tmp));

    new TemporaryDirectory(self::$tmp . '/file', 'example');
  }

}
