<?php

declare(strict_types = 1);

namespace Opal\Tests\Filesystem;

use Opal\Collection\Sequence;
use Opal\Filesystem\Exception\AlreadyExists;
use Opal\Filesystem\Exception\CreateFailed;
use Opal\Filesystem\Exception\FileNotFound;
use Opal\Filesystem\Exception\InvalidFileType;
use Opal\Filesystem\Exception\PermissionDenied;
use Opal\Filesystem\Exception\RenameFailed;
use Opal\Filesystem\Exception\WriteFailed;
use Opal\Filesystem\File;
use Opal\Filesystem\FileTimes;
use Opal\Filesystem\Metadata;
use Opal\Filesystem\OpenMode;
use Opal\Filesystem\Path;
use Opal\Filesystem\Permissions;
use Opal\Result\Result;
use Opal\Time\SystemTime;
use Opal\Type\Str;
use Opal\Type\Unit;
use PHPUnit\Framework\TestCase;

final class FileTest extends TestCase
{
    use FilesystemTestTrait;

    private string $tempFile;
    private string $testContent = "Line 1\nLine 2\nLine 3\n";
    private string $binaryContent;

    protected function setUp(): void
    {
        $this->binaryContent = \pack('C*', 0x00, 0x01, 0x02, 0x03, 0xFF, 0xFE);

        $this->setUpWorkspace();

        $this->tempFile = $this->workspace . '/testFile.txt';
        \file_put_contents($this->tempFile, $this->testContent);

        \file_put_contents($this->workspace . '/binaryFile.bin', $this->binaryContent);
        \file_put_contents($this->workspace . '/emptyFile.txt', '');
        \mkdir($this->workspace . '/emptyDir');
    }

    protected function tearDown(): void
    {
        $this->tearDownWorkspace();
    }

    public function testOpen(): void
    {
        $result = File::open($this->tempFile);

        $this->assertTrue($result->isOk());
        $file = $result->unwrap();
        $this->assertInstanceOf(File::class, $file);
        $this->assertEquals($this->tempFile, $file->path()->toString());
        $file->close();
    }

    public function testOpenReadOnlyFileByDefault(): void
    {
        $path = $this->workspace . '/readOnly.txt';
        \file_put_contents($path, 'content');
        \chmod($path, 0444);

        $content = File::withOpen($path, static fn(File $file): Result => $file->readAll());

        $this->assertSame('content', $content->unwrap()->toString());
        $this->assertInstanceOf(PermissionDenied::class, File::open($path, OpenMode::ReadWrite)->unwrapErr());
    }

    public function testWriteThroughReadModeHandleFails(): void
    {
        $file = File::open($this->tempFile)->unwrap();

        $this->assertInstanceOf(WriteFailed::class, $file->write('data')->unwrapErr());
        $this->assertInstanceOf(WriteFailed::class, $file->writeAtomic('data')->unwrapErr());
        $file->close();
    }

    public function testOpenWithPath(): void
    {
        $path = Path::from($this->tempFile);
        $result = File::open($path);

        $this->assertTrue($result->isOk());
        $file = $result->unwrap();
        $this->assertEquals($this->tempFile, $file->path()->toString());
        $file->close();
    }

    public function testOpenNonExistentFile(): void
    {
        $result = File::open($this->workspace . '/nonExistent.txt');

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(FileNotFound::class, $result->unwrapErr());
    }

    public function testOpenDirectory(): void
    {
        $result = File::open($this->workspace . '/emptyDir');

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(InvalidFileType::class, $result->unwrapErr());
    }

    public function testCreate(): void
    {
        $path = $this->workspace . '/newFile.txt';
        $result = File::create($path);

        $this->assertTrue($result->isOk());
        $file = $result->unwrap();
        $this->assertInstanceOf(File::class, $file);
        $this->assertEquals($path, $file->path()->toString());
        $this->assertTrue(\file_exists($path));
        $file->close();
    }

    public function testCreateAlreadyExistingFile(): void
    {
        $result = File::create($this->tempFile);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(AlreadyExists::class, $result->unwrapErr());
    }

    public function testCreateInNonExistentDirectory(): void
    {
        $result = File::create($this->workspace . '/nonExistentDir/file.txt');

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(CreateFailed::class, $result->unwrapErr());
    }

    public function testReadAll(): void
    {
        $file = File::open($this->tempFile)->unwrap();
        $result = $file->readAll();

        $this->assertTrue($result->isOk());
        $content = $result->unwrap();
        $this->assertInstanceOf(Str::class, $content);
        $this->assertSame($this->testContent, $content->toString());
        $file->close();
    }

    public function testReadAllEmptyFile(): void
    {
        $file = File::open($this->workspace . '/emptyFile.txt')->unwrap();
        $result = $file->readAll();

        $this->assertTrue($result->isOk());
        $this->assertSame('', $result->unwrap()->toString());
        $file->close();
    }

    public function testReadLine(): void
    {
        $file = File::open($this->tempFile)->unwrap();

        $result = $file->readLine();
        $this->assertTrue($result->isOk());
        $line = $result->unwrap();
        $this->assertTrue($line->isSome());
        $this->assertSame("Line 1\n", $line->unwrap()->toString());

        $result = $file->readLine();
        $this->assertTrue($result->isOk());
        $line = $result->unwrap();
        $this->assertTrue($line->isSome());
        $this->assertSame("Line 2\n", $line->unwrap()->toString());

        $result = $file->readLine();
        $this->assertTrue($result->isOk());
        $line = $result->unwrap();
        $this->assertTrue($line->isSome());
        $this->assertSame("Line 3\n", $line->unwrap()->toString());

        $result = $file->readLine();
        $this->assertTrue($result->isOk());
        $this->assertTrue($result->unwrap()->isNone());

        $file->close();
    }

    public function testReadChunk(): void
    {
        $file = File::open($this->tempFile)->unwrap();

        $result = $file->readChunk(6);
        $this->assertTrue($result->isOk());
        $this->assertSame('Line 1', $result->unwrap()->toString());

        $result = $file->readChunk(1);
        $this->assertTrue($result->isOk());
        $this->assertSame("\n", $result->unwrap()->toString());

        $file->close();
    }

    public function testReadChunkWithSmallSize(): void
    {
        $file = File::open($this->tempFile)->unwrap();

        $result = $file->readChunk(4);
        $this->assertTrue($result->isOk());
        $this->assertSame('Line', $result->unwrap()->toString());

        $file->close();
    }

    public function testBytes(): void
    {
        $file = File::open($this->workspace . '/binaryFile.bin')->unwrap();
        $result = $file->bytes();

        $this->assertTrue($result->isOk());
        $bytes = $result->unwrap();

        $this->assertInstanceOf(Sequence::class, $bytes);
        $this->assertEquals(6, $bytes->size());
        $this->assertEquals(0x00, $bytes->get(0)->unwrap());
        $this->assertEquals(0x01, $bytes->get(1)->unwrap());
        $this->assertEquals(0xFF, $bytes->get(4)->unwrap());
        $this->assertEquals(0xFE, $bytes->get(5)->unwrap());

        $file->close();
    }

    public function testBytesEmptyFile(): void
    {
        $file = File::open($this->workspace . '/emptyFile.txt')->unwrap();
        $result = $file->bytes();

        $this->assertTrue($result->isOk());
        $this->assertEquals(0, $result->unwrap()->size());

        $file->close();
    }

    public function testWrite(): void
    {
        $path = $this->workspace . '/writeTest.txt';
        $file = File::create($path)->unwrap();

        $result = $file->write('Hello, world!');

        $this->assertTrue($result->isOk());
        $bytesWritten = $result->unwrap();
        $this->assertIsInt($bytesWritten);
        $this->assertEquals(13, $bytesWritten);

        $content = $file->readAll()->unwrap();
        $this->assertSame('Hello, world!', $content->toString());

        $file->close();
    }

    public function testWriteWithStr(): void
    {
        $path = $this->workspace . '/writeStrTest.txt';
        $file = File::create($path)->unwrap();

        $result = $file->write(Str::from('typed content'));

        $this->assertTrue($result->isOk());
        $this->assertEquals(13, $result->unwrap());

        $file->close();
    }

    public function testAppend(): void
    {
        $file = File::open($this->tempFile, OpenMode::ReadWrite)->unwrap();

        $result = $file->append('Appended line');

        $this->assertTrue($result->isOk());
        $bytesWritten = $result->unwrap();
        $this->assertIsInt($bytesWritten);
        $this->assertEquals(13, $bytesWritten);

        $content = $file->readAll()->unwrap();
        $this->assertSame($this->testContent . 'Appended line', $content->toString());

        $file->close();
    }

    public function testWriteAtomic(): void
    {
        $path = $this->workspace . '/atomicTest.txt';
        $file = File::create($path)->unwrap();

        $content = 'Atomic write content';
        $result = $file->writeAtomic($content);

        $this->assertTrue($result->isOk());
        $this->assertInstanceOf(Unit::class, $result->unwrap());

        // The handle now points to the new file.
        $readContent = $file->readAll()->unwrap();
        $this->assertSame($content, $readContent->toString());

        $file->close();
    }

    public function testWriteAtomicSync(): void
    {
        $path = $this->workspace . '/atomicSyncTest.txt';
        $file = File::create($path)->unwrap();

        $content = 'Atomic write with sync';
        $result = $file->writeAtomicSync($content);

        $this->assertTrue($result->isOk());
        $this->assertInstanceOf(Unit::class, $result->unwrap());

        $readContent = $file->readAll()->unwrap();
        $this->assertSame($content, $readContent->toString());

        $file->close();
    }

    public function testWriteAtomicKeepsPermissions(): void
    {
        $path = $this->workspace . '/atomicPermissions.txt';
        \file_put_contents($path, 'secret');
        \chmod($path, 0600);
        $file = File::open($path, OpenMode::ReadWrite)->unwrap();

        $result = $file->writeAtomic('new secret');
        $file->close();

        \clearstatcache();
        $this->assertTrue($result->isOk());
        $this->assertSame(0600, \fileperms($path) & 0777);
        $this->assertSame([], \glob($path . '.tmp.*'));
    }

    public function testWriteAtomicLeavesAWritableHandleAtTheStart(): void
    {
        $file = File::create($this->workspace . '/atomicPosition.txt')->unwrap();

        $file->writeAtomic('abc')->unwrap();
        $file->write('X')->unwrap();
        $content = $file->readAll()->unwrap();
        $file->close();

        $this->assertSame('Xbc', $content->toString());
    }

    public function testWriteAtomicToAFileMadeReadOnlyAfterOpening(): void
    {
        $path = $this->workspace . '/atomicReadOnly.txt';
        \file_put_contents($path, 'old');
        $file = File::open($path, OpenMode::ReadWrite)->unwrap();
        \chmod($path, 0444);

        $result = $file->writeAtomic('new');
        $content = $file->readAll()->unwrap();
        $file->close();

        $this->assertTrue($result->isOk());
        $this->assertSame('new', $content->toString());
    }

    public function testWriteAtomicKeepsTheHandleWhenTheRenameFails(): void
    {
        $path = $this->workspace . '/atomicRenameFails.txt';
        \file_put_contents($path, 'old');
        $file = File::open($path, OpenMode::ReadWrite)->unwrap();
        \unlink($path);
        \mkdir($path);

        $result = $file->writeAtomic('new');
        $content = $file->readAll()->unwrap();
        $file->close();

        $this->assertInstanceOf(WriteFailed::class, $result->unwrapErr());
        $this->assertSame('old', $content->toString());
        $this->assertSame([], \glob($path . '.tmp.*'));
    }

    public function testWriteAtomicSyncWithStr(): void
    {
        $path = $this->workspace . '/atomicSyncStrTest.txt';
        $file = File::create($path)->unwrap();

        $content = Str::from('Atomic sync write from Str');
        $result = $file->writeAtomicSync($content);

        $this->assertTrue($result->isOk());

        $readContent = $file->readAll()->unwrap();
        $this->assertSame($content->toString(), $readContent->toString());

        $file->close();
    }

    public function testFlush(): void
    {
        $path = $this->workspace . '/flushTest.txt';
        $file = File::create($path)->unwrap();

        $file->write('data to flush')->unwrap();
        $result = $file->flush();

        $this->assertTrue($result->isOk());
        $this->assertInstanceOf(Unit::class, $result->unwrap());

        $file->close();
    }

    public function testSeek(): void
    {
        $file = File::open($this->tempFile)->unwrap();

        $result = $file->seek(7);
        $this->assertTrue($result->isOk());

        $chunk = $file->readChunk(6)->unwrap();
        $this->assertSame('Line 2', $chunk->toString());

        $file->close();
    }

    public function testSeekToSpecificOffset(): void
    {
        $file = File::open($this->tempFile)->unwrap();

        $result = $file->seek(7);
        $this->assertTrue($result->isOk());

        $chunk = $file->readChunk(6)->unwrap();
        $this->assertSame('Line 2', $chunk->toString());

        $file->close();
    }

    public function testRewind(): void
    {
        $file = File::open($this->tempFile)->unwrap();

        $file->readChunk(10)->unwrap();

        $result = $file->rewind();
        $this->assertTrue($result->isOk());

        $chunk = $file->readChunk(6)->unwrap();
        $this->assertSame('Line 1', $chunk->toString());

        $file->close();
    }

    public function testPath(): void
    {
        $file = File::open($this->tempFile)->unwrap();

        $this->assertEquals($this->tempFile, $file->path()->toString());

        $file->close();
    }

    public function testMetadata(): void
    {
        $file = File::open($this->tempFile)->unwrap();
        $result = $file->metadata();

        $this->assertTrue($result->isOk());
        $metadata = $result->unwrap();
        $this->assertInstanceOf(Metadata::class, $metadata);
        $this->assertTrue($metadata->isFile());
        $this->assertEquals(\strlen($this->testContent), $metadata->size());

        $file->close();
    }

    public function testSize(): void
    {
        $file = File::open($this->tempFile)->unwrap();
        $result = $file->size();

        $this->assertTrue($result->isOk());
        $this->assertEquals(\strlen($this->testContent), $result->unwrap());

        $file->close();
    }

    public function testSizeEmptyFile(): void
    {
        $file = File::open($this->workspace . '/emptyFile.txt')->unwrap();
        $result = $file->size();

        $this->assertTrue($result->isOk());
        $this->assertEquals(0, $result->unwrap());

        $file->close();
    }

    public function testSizeBinaryFile(): void
    {
        $file = File::open($this->workspace . '/binaryFile.bin')->unwrap();
        $result = $file->size();

        $this->assertTrue($result->isOk());
        $this->assertEquals(6, $result->unwrap());

        $file->close();
    }

    public function testSetPermissions(): void
    {
        $file = File::open($this->tempFile)->unwrap();

        $permissions = Permissions::from(0644);
        $result = $file->setPermissions($permissions);

        $this->assertTrue($result->isOk());

        $filePerms = \fileperms($this->tempFile) & 0777;
        $this->assertEquals(0644, $filePerms);

        $file->close();
    }

    public function testSetModified(): void
    {
        $file = File::open($this->tempFile)->unwrap();

        $timestamp = \mktime(0, 0, 0, 1, 1, 2000);
        $time = SystemTime::fromDateTimeImmutable(
            (new \DateTimeImmutable())->setTimestamp($timestamp),
        )->unwrap();

        $result = $file->setModified($time);
        $this->assertTrue($result->isOk());

        \clearstatcache(true, $this->tempFile);
        $modTime = \filemtime($this->tempFile);
        $this->assertEquals($timestamp, $modTime);

        $file->close();
    }

    public function testSetTimes(): void
    {
        $file = File::open($this->tempFile)->unwrap();

        $modTimestamp = \mktime(0, 0, 0, 1, 1, 2000);
        $accessTimestamp = \mktime(0, 0, 0, 1, 2, 2000);

        $modTime = SystemTime::fromDateTimeImmutable(
            (new \DateTimeImmutable())->setTimestamp($modTimestamp),
        )->unwrap();
        $accessTime = SystemTime::fromDateTimeImmutable(
            (new \DateTimeImmutable())->setTimestamp($accessTimestamp),
        )->unwrap();

        $times = FileTimes::new()
            ->withModified($modTime)
            ->withAccessed($accessTime);

        $result = $file->setTimes($times);
        $this->assertTrue($result->isOk());

        \clearstatcache(true, $this->tempFile);
        $this->assertEquals($modTimestamp, \filemtime($this->tempFile));
        $this->assertEquals($accessTimestamp, \fileatime($this->tempFile));

        $file->close();
    }

    public function testClose(): void
    {
        $this->expectNotToPerformAssertions();

        $file = File::open($this->tempFile)->unwrap();
        $file->close();

        $file->close();
    }

    public function testDestructClosesHandle(): void
    {
        $path = $this->workspace . '/destructTest.txt';
        \file_put_contents($path, 'test');

        $file = File::open($path)->unwrap();
        unset($file);

        $this->assertTrue(\file_exists($path));
        $this->assertSame('test', \file_get_contents($path));
    }

    public function testWithOpen(): void
    {
        $result = File::withOpen($this->tempFile, static fn(File $file): Result => $file->readAll());

        $this->assertTrue($result->isOk());
        $this->assertSame($this->testContent, $result->unwrap()->toString());
    }

    public function testWithOpenNonExistentFile(): void
    {
        $result = File::withOpen($this->workspace . '/nonExistent.txt', static fn(File $file): Result => $file->readAll());

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(FileNotFound::class, $result->unwrapErr());
    }

    public function testWithOpenWriteAndRead(): void
    {
        $path = $this->workspace . '/withOpenWrite.txt';
        \file_put_contents($path, '');

        $result = File::withOpen($path, static function(File $file): Result {
            $file->write('written via withOpen')->unwrap();

            return $file->readAll();
        }, OpenMode::ReadWrite);

        $this->assertTrue($result->isOk());
        $this->assertSame('written via withOpen', $result->unwrap()->toString());
    }

    public function testWithCreate(): void
    {
        $path = $this->workspace . '/withCreateTest.txt';

        $result = File::withCreate($path, static fn(File $file): Result => $file->write('created content'));

        $this->assertTrue($result->isOk());
        $this->assertTrue(\file_exists($path));
        $this->assertSame('created content', \file_get_contents($path));
    }

    public function testWithCreateAlreadyExists(): void
    {
        $result = File::withCreate($this->tempFile, static fn(File $file): Result => $file->write('data'));

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(AlreadyExists::class, $result->unwrapErr());
    }

    public function testCopy(): void
    {
        $sourcePath = Path::from($this->tempFile);
        $destPath = Path::from($this->workspace . '/copiedFile.txt');

        $result = File::copy($sourcePath, $destPath);

        $this->assertTrue($result->isOk());
        $this->assertTrue(\file_exists($destPath->toString()));
        $this->assertSame(
            \file_get_contents($sourcePath->toString()),
            \file_get_contents($destPath->toString()),
        );
    }

    public function testCopyFromNonExistentSource(): void
    {
        $sourcePath = Path::from($this->workspace . '/nonExistentFile.txt');
        $destPath = Path::from($this->workspace . '/destination.txt');

        $result = File::copy($sourcePath, $destPath);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(FileNotFound::class, $result->unwrapErr());
        $this->assertFalse(\file_exists($destPath->toString()));
    }

    public function testCopyOverwritesExistingDestination(): void
    {
        $sourcePath = Path::from($this->tempFile);
        $destPath = Path::from($this->workspace . '/emptyFile.txt');

        $result = File::copy($sourcePath, $destPath);

        $this->assertTrue($result->isOk());
        $this->assertSame(
            \file_get_contents($sourcePath->toString()),
            \file_get_contents($destPath->toString()),
        );
    }

    public function testRename(): void
    {
        $oldPath = Path::from($this->tempFile);
        $newPath = Path::from($this->workspace . '/renamedFile.txt');
        $initialContent = \file_get_contents($oldPath->toString());

        $result = File::rename($oldPath, $newPath);

        $this->assertTrue($result->isOk());
        $this->assertFalse(\file_exists($oldPath->toString()));
        $this->assertTrue(\file_exists($newPath->toString()));
        $this->assertSame($initialContent, \file_get_contents($newPath->toString()));
    }

    public function testRenameSymlinkToFileMovesTheLink(): void
    {
        \file_put_contents($this->workspace . '/target.txt', 'content');
        \symlink($this->workspace . '/target.txt', $this->workspace . '/link.txt');

        $result = File::rename($this->workspace . '/link.txt', $this->workspace . '/moved.txt');

        $this->assertTrue($result->isOk());
        $this->assertTrue(\is_link($this->workspace . '/moved.txt'));
        $this->assertSame('content', \file_get_contents($this->workspace . '/target.txt'));
    }

    public function testRemove(): void
    {
        \file_put_contents($this->workspace . '/fileToRemove.txt', 'content');
        $filePath = Path::from($this->workspace . '/fileToRemove.txt');

        $this->assertTrue(\file_exists($filePath->toString()));

        $result = File::remove($filePath);

        $this->assertTrue($result->isOk());
        $this->assertFalse(\file_exists($filePath->toString()));
    }

    public function testRemoveSymlinkToFileRemovesOnlyTheLink(): void
    {
        \file_put_contents($this->workspace . '/target.txt', 'content');
        \symlink($this->workspace . '/target.txt', $this->workspace . '/link.txt');

        $result = File::remove($this->workspace . '/link.txt');

        $this->assertTrue($result->isOk());
        $this->assertFalse(\is_link($this->workspace . '/link.txt'));
        $this->assertSame('content', \file_get_contents($this->workspace . '/target.txt'));
    }

    public function testRemoveNonExistentFile(): void
    {
        $filePath = Path::from($this->workspace . '/nonExistentFile.txt');

        $result = File::remove($filePath);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(FileNotFound::class, $result->unwrapErr());
    }

    public function testRemoveDirectory(): void
    {
        $dirPath = Path::from($this->workspace . '/emptyDir');

        $result = File::remove($dirPath);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(InvalidFileType::class, $result->unwrapErr());
    }

    public function testRemoveReadOnlyFile(): void
    {
        \file_put_contents($this->workspace . '/readOnlyFileToRemove.txt', 'content');
        \chmod($this->workspace . '/readOnlyFileToRemove.txt', 0444);
        $filePath = Path::from($this->workspace . '/readOnlyFileToRemove.txt');

        $result = File::remove($filePath);

        $this->assertTrue($result->isOk());
        $this->assertFalse(\file_exists($filePath->toString()));
    }

    public function testRemoveInReadOnlyDirectory(): void
    {
        if (\posix_getuid() === 0) {
            $this->markTestSkipped('Cannot test permission denied as root.');
        }

        $dir = $this->workspace . '/lockedDir';
        \mkdir($dir);
        \file_put_contents($dir . '/file.txt', 'content');
        \chmod($dir, 0555);

        $result = File::remove($dir . '/file.txt');
        \chmod($dir, 0755);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(PermissionDenied::class, $result->unwrapErr());
    }

    public function testRenameWriteOnlyFile(): void
    {
        $source = $this->workspace . '/writeOnly.txt';
        \file_put_contents($source, 'content');
        \chmod($source, 0200);

        $result = File::rename($source, $this->workspace . '/renamed.txt');

        $this->assertTrue($result->isOk());
        $this->assertFileExists($this->workspace . '/renamed.txt');
    }

    public function testRenameToMissingParentIsRenameFailed(): void
    {
        $result = File::rename($this->tempFile, $this->workspace . '/missing/renamed.txt');

        $this->assertInstanceOf(RenameFailed::class, $result->unwrapErr());
    }

    public function testRenameFromOrToReadOnlyDirectoryIsPermissionDenied(): void
    {
        if (\posix_getuid() === 0) {
            $this->markTestSkipped('Cannot test permission denied as root.');
        }

        $dir = $this->workspace . '/lockedDir';
        \mkdir($dir);
        \file_put_contents($dir . '/file.txt', 'content');
        \chmod($dir, 0555);

        $from = File::rename($dir . '/file.txt', $this->workspace . '/out.txt');
        $to = File::rename($this->tempFile, $dir . '/in.txt');
        \chmod($dir, 0755);

        $this->assertInstanceOf(PermissionDenied::class, $from->unwrapErr());
        $this->assertInstanceOf(PermissionDenied::class, $to->unwrapErr());
    }

    public function testChmod(): void
    {
        $path = Path::from($this->tempFile);
        $permissions = Permissions::from(0600);

        $result = File::chmod($path, $permissions);

        $this->assertTrue($result->isOk());

        $actualPerms = \fileperms($this->tempFile) & 0777;
        $this->assertEquals(0600, $actualPerms);
    }

    public function testChmodOnNonExistentFile(): void
    {
        $path = Path::from($this->workspace . '/nonExistent.txt');
        $permissions = Permissions::from(0644);

        $result = File::chmod($path, $permissions);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(PermissionDenied::class, $result->unwrapErr());
    }

    public function testPermissionsFromFileMetadata(): void
    {
        $path = Path::from($this->tempFile);

        \chmod($path->toString(), 0644);

        $metadataResult = Metadata::read($path);
        $this->assertTrue($metadataResult->isOk());

        $metadata = $metadataResult->unwrap();
        $permissions = $metadata->permissions();

        $this->assertSame(0644, $permissions->mode() & 0777);
    }

    public function testCreateWriteRead(): void
    {
        $path = $this->workspace . '/createWriteRead.txt';
        $file = File::create($path)->unwrap();

        $file->write('test data')->unwrap();
        $content = $file->readAll()->unwrap();

        $this->assertSame('test data', $content->toString());

        $file->close();
    }
}
