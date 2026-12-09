<?php

declare(strict_types = 1);

namespace Opal\Tests\Filesystem;

use Opal\Filesystem\Directory;
use Opal\Filesystem\Exception\AlreadyExists;
use Opal\Filesystem\Exception\CreateFailed;
use Opal\Filesystem\Exception\DirectoryNotEmpty;
use Opal\Filesystem\Exception\DirectoryNotFound;
use Opal\Filesystem\Exception\PermissionDenied;
use Opal\Filesystem\Exception\RemoveFailed;
use Opal\Filesystem\Exception\RenameFailed;
use Opal\Filesystem\Path;
use Opal\Filesystem\Permissions;
use PHPUnit\Framework\TestCase;

final class DirectoryTest extends TestCase
{
    use FilesystemTestTrait;

    protected function setUp(): void
    {
        $this->setUpWorkspace();

        \mkdir($this->workspace . '/emptyDir');
        \mkdir($this->workspace . '/nonEmptyDir');
        \file_put_contents($this->workspace . '/nonEmptyDir/file1.txt', 'content1');
        \file_put_contents($this->workspace . '/nonEmptyDir/file2.txt', 'content2');
        \mkdir($this->workspace . '/nonEmptyDir/subDir');
        \file_put_contents($this->workspace . '/nonEmptyDir/subDir/subFile.txt', 'subcontent');
        \mkdir($this->workspace . '/readOnlyDir', 0555);
    }

    protected function tearDown(): void
    {
        $readOnlyDir = $this->workspace . '/readOnlyDir';

        if (\is_dir($readOnlyDir)) {
            \chmod($readOnlyDir, 0777);
        }

        $this->tearDownWorkspace();
    }

    public function testCreate(): void
    {
        $path = Path::from($this->workspace . '/newDir');
        $result = Directory::create($path);

        $this->assertTrue($result->isOk());
        $this->assertTrue(\is_dir($path->toString()));
    }

    public function testCreateWhenAlreadyExists(): void
    {
        $path = Path::from($this->workspace . '/emptyDir');
        $result = Directory::create($path);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(AlreadyExists::class, $result->unwrapErr());
    }

    public function testCreateWithInvalidPermissions(): void
    {
        $path = Path::from($this->workspace . '/readOnlyDir/subDir');
        $result = Directory::create($path);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(CreateFailed::class, $result->unwrapErr());
    }

    public function testCreateAll(): void
    {
        $path = Path::from($this->workspace . '/level1/level2/level3');
        $result = Directory::createAll($path);

        $this->assertTrue($result->isOk());
        $this->assertTrue(\is_dir($this->workspace . '/level1'));
        $this->assertTrue(\is_dir($this->workspace . '/level1/level2'));
        $this->assertTrue(\is_dir($this->workspace . '/level1/level2/level3'));
    }

    public function testCreateAllWithExistingPath(): void
    {
        $path = Path::from($this->workspace . '/emptyDir');
        $result = Directory::createAll($path);

        $this->assertTrue($result->isOk());
    }

    public function testCreateAllWithPartiallyExistingPath(): void
    {
        \mkdir($this->workspace . '/parent');

        $fullPath = Path::from($this->workspace . '/parent/child1/child2');
        $result = Directory::createAll($fullPath);

        $this->assertTrue($result->isOk());
        $this->assertTrue(\is_dir($fullPath->toString()));
    }

    public function testRemove(): void
    {
        $path = Path::from($this->workspace . '/emptyDir');
        $result = Directory::remove($path);

        $this->assertTrue($result->isOk());
        $this->assertFalse(\is_dir($path->toString()));
    }

    public function testRemoveWithNonEmptyDir(): void
    {
        $path = Path::from($this->workspace . '/nonEmptyDir');
        $result = Directory::remove($path);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(DirectoryNotEmpty::class, $result->unwrapErr());
        $this->assertTrue(\is_dir($path->toString()));
    }

    public function testRemoveWithGlobCharactersInPath(): void
    {
        $dir = $this->workspace . '/data[1]';
        \mkdir($dir);
        \file_put_contents($dir . '/.hidden', 'x');

        $result = Directory::remove($dir);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(DirectoryNotEmpty::class, $result->unwrapErr());
    }

    public function testRemoveWithNonExistentDir(): void
    {
        $path = Path::from($this->workspace . '/nonExistentDir');
        $result = Directory::remove($path);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(DirectoryNotFound::class, $result->unwrapErr());
    }

    public function testRemoveAll(): void
    {
        $path = Path::from($this->workspace . '/nonEmptyDir');
        $result = Directory::removeAll($path);

        $this->assertTrue($result->isOk());
        $this->assertFalse(\is_dir($path->toString()));
        $this->assertFalse(\file_exists($this->workspace . '/nonEmptyDir/file1.txt'));
        $this->assertFalse(\is_dir($this->workspace . '/nonEmptyDir/subDir'));
    }

    public function testRemoveAllWithNonExistentDir(): void
    {
        $path = Path::from($this->workspace . '/nonExistentDir');
        $result = Directory::removeAll($path);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(DirectoryNotFound::class, $result->unwrapErr());
    }

    public function testRemoveAllWithPermissionDenied(): void
    {
        if (\posix_getuid() === 0) {
            $this->markTestSkipped('Cannot test permission denied as root.');
        }

        $dir = $this->workspace . '/testDirWithReadOnly';
        \mkdir($dir);
        \file_put_contents($dir . '/file.txt', 'content');
        // Make the directory non-writable so file deletion is denied
        \chmod($dir, 0555);

        $path = Path::from($dir);
        $result = Directory::removeAll($path);

        // Restore permissions for teardown cleanup
        \chmod($dir, 0755);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(RemoveFailed::class, $result->unwrapErr());
    }

    public function testRemoveAllDoesNotFollowSymlinks(): void
    {
        \mkdir($this->workspace . '/outside');
        \file_put_contents($this->workspace . '/outside/keep.txt', 'keep');
        \mkdir($this->workspace . '/tree');
        \symlink($this->workspace . '/outside', $this->workspace . '/tree/linkToDir');
        \symlink($this->workspace . '/outside/keep.txt', $this->workspace . '/tree/linkToFile');
        \symlink($this->workspace . '/missing', $this->workspace . '/tree/danglingLink');

        $result = Directory::removeAll($this->workspace . '/tree');

        $this->assertTrue($result->isOk());
        $this->assertFalse(\file_exists($this->workspace . '/tree'));
        $this->assertFileExists($this->workspace . '/outside/keep.txt');
    }

    public function testRemoveAllOnSymlinkRemovesOnlyTheLink(): void
    {
        \symlink($this->workspace . '/nonEmptyDir', $this->workspace . '/link');

        $result = Directory::removeAll($this->workspace . '/link');

        $this->assertTrue($result->isOk());
        $this->assertFalse(\is_link($this->workspace . '/link'));
        $this->assertFileExists($this->workspace . '/nonEmptyDir/file1.txt');
    }

    public function testRemoveAllRemovesReadOnlyFiles(): void
    {
        \chmod($this->workspace . '/nonEmptyDir/subDir/subFile.txt', 0444);

        $result = Directory::removeAll($this->workspace . '/nonEmptyDir');

        $this->assertTrue($result->isOk());
        $this->assertFalse(\file_exists($this->workspace . '/nonEmptyDir'));
    }

    public function testRename(): void
    {
        \mkdir($this->workspace . '/sourceDir');
        \file_put_contents($this->workspace . '/sourceDir/file1.txt', 'content1');
        \mkdir($this->workspace . '/sourceDir/subDir');

        $sourcePath = Path::from($this->workspace . '/sourceDir');
        $destPath = Path::from($this->workspace . '/renamedDir');

        $result = Directory::rename($sourcePath, $destPath);

        $this->assertTrue($result->isOk());
        $this->assertFalse(\is_dir($sourcePath->toString()));
        $this->assertTrue(\is_dir($destPath->toString()));
        $this->assertTrue(\file_exists($destPath->toString() . '/file1.txt'));
        $this->assertTrue(\is_dir($destPath->toString() . '/subDir'));
    }

    public function testRenameAcceptsStrings(): void
    {
        \mkdir($this->workspace . '/sourceDir');

        $result = Directory::rename($this->workspace . '/sourceDir', $this->workspace . '/renamedDir');

        $this->assertTrue($result->isOk());
        $this->assertTrue(\is_dir($this->workspace . '/renamedDir'));
    }

    public function testRenameDoesNotNeedReadAccess(): void
    {
        \mkdir($this->workspace . '/unreadable', 0300);

        $result = Directory::rename($this->workspace . '/unreadable', $this->workspace . '/renamed');

        $this->assertTrue($result->isOk());
        \chmod($this->workspace . '/renamed', 0755);
    }

    public function testRenameInReadOnlyParentIsPermissionDenied(): void
    {
        if (\posix_getuid() === 0) {
            $this->markTestSkipped('Cannot test permission denied as root.');
        }

        \mkdir($this->workspace . '/locked/inner', 0755, true);
        \chmod($this->workspace . '/locked', 0555);

        $result = Directory::rename($this->workspace . '/locked/inner', $this->workspace . '/out');

        \chmod($this->workspace . '/locked', 0755);
        $this->assertInstanceOf(PermissionDenied::class, $result->unwrapErr());
    }

    public function testRenameToReadOnlyParentIsPermissionDenied(): void
    {
        if (\posix_getuid() === 0) {
            $this->markTestSkipped('Cannot test permission denied as root.');
        }

        \mkdir($this->workspace . '/locked');
        \chmod($this->workspace . '/locked', 0555);

        $result = Directory::rename($this->workspace . '/emptyDir', $this->workspace . '/locked/in');

        \chmod($this->workspace . '/locked', 0755);
        $this->assertInstanceOf(PermissionDenied::class, $result->unwrapErr());
    }

    public function testRenameWithNonExistentSource(): void
    {
        $sourcePath = Path::from($this->workspace . '/nonExistentDir');
        $destPath = Path::from($this->workspace . '/renamedDir');

        $result = Directory::rename($sourcePath, $destPath);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(DirectoryNotFound::class, $result->unwrapErr());
    }

    public function testRenameWithExistingDestination(): void
    {
        $sourcePath = Path::from($this->workspace . '/emptyDir');
        $destPath = Path::from($this->workspace . '/nonEmptyDir');

        $result = Directory::rename($sourcePath, $destPath);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(RenameFailed::class, $result->unwrapErr());
    }

    public function testRenameFallbackPassesDashPathsAsOperands(): void
    {
        \mkdir($this->workspace . '/-src');
        $cwd = \getcwd();
        \chdir($this->workspace);

        try {
            // rename() fails on the missing parent, so the mv fallback runs with "-src" as its first operand.
            $result = Directory::rename(Path::from('-src'), Path::from('missing/dest'));
        } finally {
            \chdir($cwd);
        }

        $this->assertInstanceOf(RenameFailed::class, $result->unwrapErr());
        $this->assertStringContainsString('No such file or directory', $result->unwrapErr()->getMessage());
    }

    public function testRead(): void
    {
        $path = Path::from($this->workspace . '/nonEmptyDir');
        $result = Directory::read($path);

        $this->assertTrue($result->isOk());
        $entries = $result->unwrap();

        $entryNames = $entries->map(
            static fn(Path $entry) => $entry
                ->fileName()
                ->unwrap()
                ->toString(),
        );

        $this->assertTrue($entryNames->contains('file1.txt'));
        $this->assertTrue($entryNames->contains('file2.txt'));
        $this->assertTrue($entryNames->contains('subDir'));
    }

    public function testReadForNonExistentDirectory(): void
    {
        $path = Path::from($this->workspace . '/nonExistentDir');
        $result = Directory::read($path);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(DirectoryNotFound::class, $result->unwrapErr());
    }

    public function testChmod(): void
    {
        $path = Path::from($this->workspace . '/emptyDir');
        $permissions = Permissions::from(0755);

        $result = Directory::chmod($path, $permissions);

        $this->assertTrue($result->isOk());

        $actualPerms = \fileperms($path->toString()) & 0777;
        $this->assertEquals(0755, $actualPerms);
    }

    public function testChmodOnNonExistentPath(): void
    {
        $path = Path::from($this->workspace . '/nonExistent');
        $permissions = Permissions::from(0755);

        $result = Directory::chmod($path, $permissions);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(PermissionDenied::class, $result->unwrapErr());
    }
}
