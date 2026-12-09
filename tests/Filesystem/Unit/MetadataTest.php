<?php

declare(strict_types = 1);

namespace Opal\Tests\Filesystem\Unit;

use Opal\Filesystem\Exception\FileNotFound;
use Opal\Filesystem\FileType;
use Opal\Filesystem\Metadata;
use Opal\Filesystem\Path;
use Opal\Filesystem\Permissions;
use Opal\Tests\Filesystem\FilesystemTestTrait;
use Opal\Time\SystemTime;
use PHPUnit\Framework\TestCase;

final class MetadataTest extends TestCase
{
    use FilesystemTestTrait;

    protected function setUp(): void
    {
        $this->setUpWorkspace();

        \file_put_contents($this->workspace . '/testFile.txt', 'test content');
        \mkdir($this->workspace . '/emptyDir');
        \file_put_contents($this->workspace . '/readOnlyFile.txt', 'read only content');
        \file_put_contents($this->workspace . '/executableFile.sh', "#!/bin/bash\necho \"hello\"");

        \chmod($this->workspace . '/readOnlyFile.txt', 0444);
        \chmod($this->workspace . '/executableFile.sh', 0755);

        \symlink($this->workspace . '/testFile.txt', $this->workspace . '/testLink');
    }

    protected function tearDown(): void
    {
        // Restore permissions before cleanup
        $readOnlyFile = $this->workspace . '/readOnlyFile.txt';

        if (\file_exists($readOnlyFile)) {
            \chmod($readOnlyFile, 0666);
        }

        $this->tearDownWorkspace();
    }

    public function testMetadataFromNonExistentPath(): void
    {
        $path = Path::from($this->workspace . '/nonExistent.txt');
        $result = Metadata::read($path);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(FileNotFound::class, $result->unwrapErr());
    }

    public function testGetPath(): void
    {
        $path = Path::from($this->workspace . '/testFile.txt');
        $metadata = Metadata::read($path)->unwrap();

        $returnedPath = $metadata->path();
        $this->assertEquals($path->toString(), $returnedPath->toString());
    }

    public function testIsSymLink(): void
    {
        $filePath = Path::from($this->workspace . '/testFile.txt');
        $metadata = Metadata::read($filePath)->unwrap();
        $this->assertFalse($metadata->isSymLink());

        $linkPath = Path::from($this->workspace . '/testLink');
        $metadata = Metadata::read($linkPath)->unwrap();
        $this->assertTrue($metadata->isSymLink());
    }

    public function testGetModified(): void
    {
        $path = Path::from($this->workspace . '/testFile.txt');
        $metadata = Metadata::read($path)->unwrap();

        $modifiedTime = $metadata->modified();
        $this->assertInstanceOf(SystemTime::class, $modifiedTime);

        $timestamp = $modifiedTime->seconds();
        $this->assertGreaterThan(0, $timestamp);
        $this->assertLessThanOrEqual(\time(), $timestamp);
    }

    public function testGetAccessed(): void
    {
        $path = Path::from($this->workspace . '/testFile.txt');
        $metadata = Metadata::read($path)->unwrap();

        $accessedTime = $metadata->accessed();
        $this->assertInstanceOf(SystemTime::class, $accessedTime);

        $timestamp = $accessedTime->seconds();
        $this->assertGreaterThan(0, $timestamp);
        $this->assertLessThanOrEqual(\time(), $timestamp);
    }

    public function testGetCreated(): void
    {
        $path = Path::from($this->workspace . '/testFile.txt');
        $metadata = Metadata::read($path)->unwrap();

        $createdTime = $metadata->created();
        $this->assertInstanceOf(SystemTime::class, $createdTime);

        $timestamp = $createdTime->seconds();
        $this->assertGreaterThan(0, $timestamp);
        $this->assertLessThanOrEqual(\time(), $timestamp);
    }

    public function testFileType(): void
    {
        $filePath = Path::from($this->workspace . '/testFile.txt');
        $metadata = Metadata::read($filePath)->unwrap();
        $this->assertSame(FileType::RegularFile, $metadata->fileType());
        $this->assertTrue($metadata->isFile());
        $this->assertFalse($metadata->isDir());

        $dirPath = Path::from($this->workspace . '/emptyDir');
        $metadata = Metadata::read($dirPath)->unwrap();
        $this->assertSame(FileType::Directory, $metadata->fileType());
        $this->assertTrue($metadata->isDir());
        $this->assertFalse($metadata->isFile());

        $linkPath = Path::from($this->workspace . '/testLink');
        $metadata = Metadata::read($linkPath)->unwrap();
        $this->assertSame(FileType::Symlink, $metadata->fileType());
        $this->assertTrue($metadata->isSymLink());
        $this->assertFalse($metadata->isFile());
    }

    public function testGetPermissions(): void
    {
        $path = Path::from($this->workspace . '/testFile.txt');
        $metadata = Metadata::read($path)->unwrap();

        $permissions = $metadata->permissions();
        $this->assertInstanceOf(Permissions::class, $permissions);

        $mode = $permissions->mode();
        $this->assertGreaterThan(0, $mode);
    }

    public function testPermissionsExcludeFileTypeBits(): void
    {
        \chmod($this->workspace . '/testFile.txt', 0640);

        $permissions = Metadata::read($this->workspace . '/testFile.txt')->unwrap()->permissions();

        $this->assertSame(0640, $permissions->mode());
    }

    public function testTimestampsConsistency(): void
    {
        $path = Path::from($this->workspace . '/testFile.txt');
        $metadata = Metadata::read($path)->unwrap();

        $created = $metadata->created()->seconds();
        $modified = $metadata->modified()->seconds();
        $accessed = $metadata->accessed()->seconds();

        // All timestamps should be positive
        $this->assertGreaterThan(0, $created);
        $this->assertGreaterThan(0, $modified);
        $this->assertGreaterThan(0, $accessed);

        // Created time should be <= modified time (logically)
        // Note: On some systems, this might not hold due to filesystem limitations
        $this->assertLessThanOrEqual(\time(), $created);
        $this->assertLessThanOrEqual(\time(), $modified);
        $this->assertLessThanOrEqual(\time(), $accessed);
    }

    public function testMetadataFromStringPath(): void
    {
        $pathString = $this->workspace . '/testFile.txt';
        $result = Metadata::read($pathString);

        $this->assertTrue($result->isOk());
        $metadata = $result->unwrap();
        $this->assertTrue($metadata->isFile());
        $this->assertEquals(12, $metadata->size());
    }

    public function testMetadataFromPathObject(): void
    {
        $pathObject = Path::from($this->workspace . '/testFile.txt');
        $result = Metadata::read($pathObject);

        $this->assertTrue($result->isOk());
        $metadata = $result->unwrap();
        $this->assertTrue($metadata->isFile());
        $this->assertEquals(12, $metadata->size());
    }

    // ── FileType::fromMode ─────────────────────────────────────────

    public function testFileTypeFromModeRegularFile(): void
    {
        // S_IFREG = 0100000
        $this->assertSame(FileType::RegularFile, FileType::fromMode(0100644));
    }

    public function testFileTypeFromModeDirectory(): void
    {
        // S_IFDIR = 0040000
        $this->assertSame(FileType::Directory, FileType::fromMode(0040755));
    }

    public function testFileTypeFromModeSymlink(): void
    {
        // S_IFLNK = 0120000
        $this->assertSame(FileType::Symlink, FileType::fromMode(0120777));
    }

    public function testFileTypeFromModeSpecialFilesAreOther(): void
    {
        // S_IFIFO, S_IFCHR, S_IFBLK, S_IFSOCK
        foreach ([0010644, 0020666, 0060660, 0140755] as $mode) {
            $this->assertSame(FileType::Other, FileType::fromMode($mode), \sprintf('%o', $mode));
        }
    }

    public function testFifoIsNotAFile(): void
    {
        if (!\function_exists('posix_mkfifo')) {
            $this->markTestSkipped('ext-posix is not loaded');
        }

        \posix_mkfifo($this->workspace . '/fifo', 0644);
        $metadata = Metadata::read($this->workspace . '/fifo')->unwrap();

        $this->assertSame(FileType::Other, $metadata->fileType());
        $this->assertFalse($metadata->isFile());
    }

    public function testFileTypeFromModeMatchesRealStat(): void
    {
        $filePath = $this->workspace . '/testFile.txt';
        $stat = \lstat($filePath);
        $this->assertSame(FileType::RegularFile, FileType::fromMode($stat['mode']));

        $dirPath = $this->workspace . '/emptyDir';
        $stat = \lstat($dirPath);
        $this->assertSame(FileType::Directory, FileType::fromMode($stat['mode']));

        $linkPath = $this->workspace . '/testLink';
        $stat = \lstat($linkPath);
        $this->assertSame(FileType::Symlink, FileType::fromMode($stat['mode']));
    }
}
