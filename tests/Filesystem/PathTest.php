<?php

declare(strict_types = 1);

namespace Opal\Tests\Filesystem;

use Opal\Filesystem\Exception\InvalidPath;
use Opal\Filesystem\Exception\PrefixNotFound;
use Opal\Filesystem\Path;
use Opal\Type\Str;
use PHPUnit\Framework\TestCase;

final class PathTest extends TestCase
{
    use FilesystemTestTrait;

    protected function setUp(): void
    {
        $this->setUpWorkspace();

        \file_put_contents($this->workspace . '/file.txt', 'content');
        \mkdir($this->workspace . '/subdir');
        \symlink($this->workspace . '/file.txt', $this->workspace . '/link.txt');
    }

    protected function tearDown(): void
    {
        $this->tearDownWorkspace();
    }

    public function testFromString(): void
    {
        $path = Path::from('/usr/local/bin');

        $this->assertSame('/usr/local/bin', $path->toString());
    }

    public function testFromStr(): void
    {
        $str = Str::from('/usr/local/bin');
        $path = Path::from($str);

        $this->assertSame('/usr/local/bin', $path->toString());
    }

    public function testFromPath(): void
    {
        $path = Path::from('/usr/local/bin');

        $this->assertSame($path, Path::from($path));
    }

    public function testToString(): void
    {
        $path = Path::from('/tmp/file.txt');

        $this->assertSame('/tmp/file.txt', $path->toString());
    }

    public function testMagicToString(): void
    {
        $path = Path::from('/tmp/file.txt');

        $this->assertSame('/tmp/file.txt', (string) $path);
    }

    public function testToStr(): void
    {
        $path = Path::from('/tmp/file.txt');
        $str = $path->toStr();

        $this->assertInstanceOf(Str::class, $str);
        $this->assertSame('/tmp/file.txt', $str->toString());
    }

    public function testExistsWithExistingFile(): void
    {
        $path = Path::from($this->workspace . '/file.txt');

        $this->assertTrue($path->exists());
    }

    public function testExistsWithExistingDirectory(): void
    {
        $path = Path::from($this->workspace . '/subdir');

        $this->assertTrue($path->exists());
    }

    public function testExistsWithNonExistentPath(): void
    {
        $path = Path::from($this->workspace . '/nonexistent');

        $this->assertFalse($path->exists());
    }

    public function testIsFileWithRegularFile(): void
    {
        $path = Path::from($this->workspace . '/file.txt');

        $this->assertTrue($path->isFile());
    }

    public function testIsFileWithDirectory(): void
    {
        $path = Path::from($this->workspace . '/subdir');

        $this->assertFalse($path->isFile());
    }

    public function testIsFileFollowsSymlink(): void
    {
        $path = Path::from($this->workspace . '/link.txt');

        $this->assertTrue($path->isFile());
    }

    public function testIsFileWithNonExistentPath(): void
    {
        $path = Path::from($this->workspace . '/nonexistent');

        $this->assertFalse($path->isFile());
    }

    public function testIsDirWithDirectory(): void
    {
        $path = Path::from($this->workspace . '/subdir');

        $this->assertTrue($path->isDir());
    }

    public function testIsDirWithFile(): void
    {
        $path = Path::from($this->workspace . '/file.txt');

        $this->assertFalse($path->isDir());
    }

    public function testIsDirWithNonExistentPath(): void
    {
        $path = Path::from($this->workspace . '/nonexistent');

        $this->assertFalse($path->isDir());
    }

    public function testIsSymLinkWithSymlink(): void
    {
        $path = Path::from($this->workspace . '/link.txt');

        $this->assertTrue($path->isSymLink());
    }

    public function testIsSymLinkWithRegularFile(): void
    {
        $path = Path::from($this->workspace . '/file.txt');

        $this->assertFalse($path->isSymLink());
    }

    public function testIsSymLinkWithNonExistentPath(): void
    {
        $path = Path::from($this->workspace . '/nonexistent');

        $this->assertFalse($path->isSymLink());
    }

    public function testIsAbsoluteWithAbsolutePath(): void
    {
        $path = Path::from('/usr/local/bin');

        $this->assertTrue($path->isAbsolute());
    }

    public function testIsAbsoluteWithRelativePath(): void
    {
        $path = Path::from('relative/path');

        $this->assertFalse($path->isAbsolute());
    }

    public function testIsRelativeWithRelativePath(): void
    {
        $path = Path::from('relative/path');

        $this->assertTrue($path->isRelative());
    }

    public function testIsRelativeWithAbsolutePath(): void
    {
        $path = Path::from('/usr/local/bin');

        $this->assertFalse($path->isRelative());
    }

    public function testIsAbsoluteWithRootPath(): void
    {
        $path = Path::from('/');

        $this->assertTrue($path->isAbsolute());
    }

    public function testCanonicalizeWithExistingPath(): void
    {
        $path = Path::from($this->workspace . '/subdir/../file.txt');
        $result = $path->canonicalize();

        $this->assertTrue($result->isOk());
        $this->assertSame(\realpath($this->workspace . '/file.txt'), $result->unwrap()->toString());
    }

    public function testCanonicalizeWithNonExistentPath(): void
    {
        $path = Path::from('/nonexistent/path/that/does/not/exist');
        $result = $path->canonicalize();

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(InvalidPath::class, $result->unwrapErr());
        $this->assertStringContainsString('Failed to canonicalize', $result->unwrapErr()->getMessage());
    }

    public function testCanonicalizeResolvesSymlink(): void
    {
        $path = Path::from($this->workspace . '/link.txt');
        $result = $path->canonicalize();

        $this->assertTrue($result->isOk());
        $this->assertSame(\realpath($this->workspace . '/file.txt'), $result->unwrap()->toString());
    }

    public function testFileName(): void
    {
        $path = Path::from('/usr/local/bin/php');
        $fileName = $path->fileName();

        $this->assertTrue($fileName->isSome());
        $this->assertSame('php', $fileName->unwrap()->toString());
    }

    public function testFileNameWithExtension(): void
    {
        $path = Path::from('/path/to/file.txt');
        $fileName = $path->fileName();

        $this->assertTrue($fileName->isSome());
        $this->assertSame('file.txt', $fileName->unwrap()->toString());
    }

    public function testFileNameForRelativePath(): void
    {
        $path = Path::from('file.txt');
        $fileName = $path->fileName();

        $this->assertTrue($fileName->isSome());
        $this->assertSame('file.txt', $fileName->unwrap()->toString());
    }

    public function testFileStem(): void
    {
        $path = Path::from('/path/to/file.txt');
        $fileStem = $path->fileStem();

        $this->assertTrue($fileStem->isSome());
        $this->assertSame('file', $fileStem->unwrap()->toString());
    }

    public function testFileStemWithNoExtension(): void
    {
        $path = Path::from('/path/to/file');
        $fileStem = $path->fileStem();

        $this->assertTrue($fileStem->isSome());
        $this->assertSame('file', $fileStem->unwrap()->toString());
    }

    public function testFileStemWithMultipleDots(): void
    {
        $path = Path::from('/path/to/archive.tar.gz');
        $fileStem = $path->fileStem();

        $this->assertTrue($fileStem->isSome());
        $this->assertSame('archive.tar', $fileStem->unwrap()->toString());
    }

    public function testFileStemForDotfile(): void
    {
        $path = Path::from('/path/to/.gitignore');

        // PHP's pathinfo treats .gitignore as having no filename (empty string) and "gitignore" as extension
        $this->assertTrue($path->fileStem()->isNone());
    }

    public function testExtension(): void
    {
        $path = Path::from('/path/to/file.txt');
        $extension = $path->extension();

        $this->assertTrue($extension->isSome());
        $this->assertSame('txt', $extension->unwrap()->toString());
    }

    public function testExtensionWithNoExtension(): void
    {
        $path = Path::from('/path/to/file');

        $this->assertTrue($path->extension()->isNone());
    }

    public function testExtensionWithMultipleDots(): void
    {
        $path = Path::from('/path/to/archive.tar.gz');
        $extension = $path->extension();

        $this->assertTrue($extension->isSome());
        $this->assertSame('gz', $extension->unwrap()->toString());
    }

    public function testExtensionForDotfile(): void
    {
        $path = Path::from('/path/to/.gitignore');
        $extension = $path->extension();

        // PHP's pathinfo treats "gitignore" as the extension of .gitignore
        $this->assertTrue($extension->isSome());
        $this->assertSame('gitignore', $extension->unwrap()->toString());
    }

    public function testParent(): void
    {
        $path = Path::from('/usr/local/bin');
        $parent = $path->parent();

        $this->assertTrue($parent->isSome());
        $this->assertSame('/usr/local', $parent->unwrap()->toString());
    }

    public function testParentOfRootPath(): void
    {
        $path = Path::from('/');
        $parent = $path->parent();

        $this->assertTrue($parent->isNone());
    }

    public function testParentOfRelativeFileWithoutDirectory(): void
    {
        $path = Path::from('file.txt');
        $parent = $path->parent();

        $this->assertTrue($parent->isNone());
    }

    public function testParentOfRelativePathWithDirectory(): void
    {
        $path = Path::from('dir/file.txt');
        $parent = $path->parent();

        $this->assertTrue($parent->isSome());
        $this->assertSame('dir', $parent->unwrap()->toString());
    }

    public function testAncestorsOfAbsolutePath(): void
    {
        $path = Path::from('/usr/local/bin');
        $ancestors = $path->ancestors();

        $this->assertSame(4, $ancestors->size());

        $first = $ancestors->get(0)->unwrap();
        $second = $ancestors->get(1)->unwrap();
        $third = $ancestors->get(2)->unwrap();
        $fourth = $ancestors->get(3)->unwrap();

        $this->assertTrue($first->isSome());
        $this->assertSame('/usr/local', $first->unwrap()->toString());

        $this->assertTrue($second->isSome());
        $this->assertSame('/usr', $second->unwrap()->toString());

        $this->assertTrue($third->isSome());
        $this->assertSame('/', $third->unwrap()->toString());

        $this->assertTrue($fourth->isNone());
    }

    public function testAncestorsOfRelativeFileWithoutDirectory(): void
    {
        $path = Path::from('file.txt');
        $ancestors = $path->ancestors();

        $this->assertSame(1, $ancestors->size());

        $only = $ancestors->get(0)->unwrap();

        $this->assertTrue($only->isNone());
    }

    public function testAncestorsOfRootPath(): void
    {
        $path = Path::from('/');
        $ancestors = $path->ancestors();

        $this->assertSame(1, $ancestors->size());

        $only = $ancestors->get(0)->unwrap();

        $this->assertTrue($only->isNone());
    }

    public function testJoinWithRelativePath(): void
    {
        $base = Path::from('/usr/local');
        $child = Path::from('bin');

        $result = $base->join($child);

        $this->assertSame('/usr/local/bin', $result->toString());
    }

    public function testJoinAcceptsString(): void
    {
        $joined = Path::from('/usr/local')->join('bin');

        $this->assertSame('/usr/local/bin', $joined->toString());
    }

    public function testJoinWithAbsolutePathReplacesBase(): void
    {
        $base = Path::from('/usr/local');
        $child = Path::from('/etc/config');

        $result = $base->join($child);

        $this->assertSame('/etc/config', $result->toString());
    }

    public function testJoinMultipleSegments(): void
    {
        $path = Path::from('/usr')
            ->join(Path::from('local'))
            ->join(Path::from('bin'));

        $this->assertSame('/usr/local/bin', $path->toString());
    }

    public function testStartsWithMatching(): void
    {
        $path = Path::from('/usr/local/bin');

        $this->assertTrue($path->startsWith('/usr'));
    }

    public function testStartsWithNonMatching(): void
    {
        $path = Path::from('/usr/local/bin');

        $this->assertFalse($path->startsWith('/etc'));
    }

    public function testStartsWithFullPath(): void
    {
        $path = Path::from('/usr/local/bin');

        $this->assertTrue($path->startsWith('/usr/local/bin'));
    }

    public function testStartsWithComparesWholeComponents(): void
    {
        $path = Path::from('/usr/local/bin');

        $this->assertFalse($path->startsWith('/us'));
        $this->assertFalse($path->startsWith('usr'));
        $this->assertTrue($path->startsWith('/usr/'));
        $this->assertTrue($path->startsWith(Path::from('/usr/local')));
        $this->assertTrue($path->startsWith(''));
    }

    public function testEndsWithMatching(): void
    {
        $path = Path::from('/usr/local/bin');

        $this->assertTrue($path->endsWith('bin'));
    }

    public function testEndsWithComparesWholeComponents(): void
    {
        $path = Path::from('/usr/local/bin');

        $this->assertFalse($path->endsWith('in'));
        $this->assertFalse(Path::from('/path/to/file.txt')->endsWith('.txt'));
        $this->assertTrue($path->endsWith('local/bin'));
        $this->assertTrue($path->endsWith(Path::from('local/bin/')));
        $this->assertTrue($path->endsWith(''));
    }

    public function testEndsWithAbsoluteSuffixMustBeTheWholePath(): void
    {
        $this->assertTrue(Path::from('/usr/local/bin')->endsWith('/usr/local/bin'));
        $this->assertFalse(Path::from('/usr/local/bin')->endsWith('/local/bin'));
        $this->assertFalse(Path::from('usr/local/bin')->endsWith('/usr/local/bin'));
    }

    public function testEndsWithNonMatching(): void
    {
        $path = Path::from('/usr/local/bin');

        $this->assertFalse($path->endsWith('lib'));
    }

    public function testStripPrefixSuccess(): void
    {
        $path = Path::from('/usr/local/bin');
        $result = $path->stripPrefix('/usr');

        $this->assertTrue($result->isOk());
        $this->assertSame('local/bin', $result->unwrap()->toString());
    }

    public function testStripPrefixAcceptsPath(): void
    {
        $stripped = Path::from('/usr/local/bin')->stripPrefix(Path::from('/usr'));

        $this->assertSame('local/bin', $stripped->unwrap()->toString());
    }

    public function testStripPrefixFailure(): void
    {
        $path = Path::from('/usr/local/bin');
        $result = $path->stripPrefix('/etc');

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(PrefixNotFound::class, $result->unwrapErr());
        $this->assertStringContainsString("Prefix '/etc' not found", $result->unwrapErr()->getMessage());
    }

    public function testStripPrefixEntirePath(): void
    {
        $path = Path::from('/usr/local');
        $result = $path->stripPrefix('/usr/local');

        $this->assertTrue($result->isOk());
        $this->assertSame('', $result->unwrap()->toString());
    }

    public function testStripPrefixRejectsPartialComponentMatch(): void
    {
        $path = Path::from('/usr/local');
        $result = $path->stripPrefix('/usr/loc');

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(PrefixNotFound::class, $result->unwrapErr());
    }

    public function testStripPrefixEmptyPrefixReturnsOriginalPath(): void
    {
        $path = Path::from('/usr/local');
        $result = $path->stripPrefix('');

        $this->assertTrue($result->isOk());
        $this->assertSame('/usr/local', $result->unwrap()->toString());
    }

    public function testStripPrefixRootPrefixOnAbsolutePath(): void
    {
        $path = Path::from('/usr/local');
        $result = $path->stripPrefix('/');

        $this->assertTrue($result->isOk());
        $this->assertSame('usr/local', $result->unwrap()->toString());
    }

    public function testStripPrefixAbsoluteVsRelativeMismatch(): void
    {
        $path = Path::from('/usr/local');
        $result = $path->stripPrefix('usr');

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(PrefixNotFound::class, $result->unwrapErr());
    }

    public function testStripPrefixRelativePath(): void
    {
        $path = Path::from('foo/bar/baz');
        $result = $path->stripPrefix('foo');

        $this->assertTrue($result->isOk());
        $this->assertSame('bar/baz', $result->unwrap()->toString());
    }

    public function testStripPrefixIgnoresRedundantComponents(): void
    {
        $path = Path::from('/usr//./local/bin');
        $result = $path->stripPrefix('/usr/local');

        $this->assertTrue($result->isOk());
        $this->assertSame('bin', $result->unwrap()->toString());
    }

    public function testPathWithSpecialCharacters(): void
    {
        $path = Path::from('/path/to/file with spaces.txt');
        $fileName = $path->fileName();

        $this->assertSame('/path/to/file with spaces.txt', $path->toString());
        $this->assertTrue($fileName->isSome());
        $this->assertSame('file with spaces.txt', $fileName->unwrap()->toString());
    }

    public function testPathWithUnicodeCharacters(): void
    {
        $path = Path::from('/chemin/vers/fichier-accentue.txt');
        $extension = $path->extension();

        $this->assertSame('/chemin/vers/fichier-accentue.txt', $path->toString());
        $this->assertTrue($extension->isSome());
        $this->assertSame('txt', $extension->unwrap()->toString());
    }

    public function testEmptyPath(): void
    {
        $path = Path::from('');

        $this->assertSame('', $path->toString());
        $this->assertTrue($path->isRelative());
        $this->assertFalse($path->isAbsolute());
    }

    public function testPathWithTrailingSlash(): void
    {
        $path = Path::from('/usr/local/');

        $this->assertSame('/usr/local/', $path->toString());
        $this->assertTrue($path->isAbsolute());
    }

    public function testPathWithDoubleDots(): void
    {
        $path = Path::from('/usr/local/../bin');

        $this->assertSame('/usr/local/../bin', $path->toString());
        $this->assertTrue($path->startsWith('/usr'));
    }

    public function testJoinPreservesPathSeparator(): void
    {
        $base = Path::from('/usr/local');
        $child = Path::from('bin/php');

        $result = $base->join($child);

        $this->assertSame('/usr/local/bin/php', $result->toString());
    }

    public function testAncestorsOfDeeplyNestedPath(): void
    {
        $path = Path::from('/a/b/c/d');
        $ancestors = $path->ancestors();

        $this->assertSame(5, $ancestors->size());

        $first = $ancestors->get(0)->unwrap();
        $second = $ancestors->get(1)->unwrap();
        $third = $ancestors->get(2)->unwrap();
        $fourth = $ancestors->get(3)->unwrap();
        $fifth = $ancestors->get(4)->unwrap();

        $this->assertSame('/a/b/c', $first->unwrap()->toString());
        $this->assertSame('/a/b', $second->unwrap()->toString());
        $this->assertSame('/a', $third->unwrap()->toString());
        $this->assertSame('/', $fourth->unwrap()->toString());
        $this->assertTrue($fifth->isNone());
    }

    public function testExtensionOnPathWithOnlyDot(): void
    {
        $path = Path::from('/path/to/.');

        $this->assertTrue($path->extension()->isNone());
    }

    public function testFileStemOnPathWithOnlyDot(): void
    {
        $path = Path::from('/path/to/.');

        // PHP's pathinfo returns empty FILENAME for ".", so fileStem returns None
        $this->assertTrue($path->fileStem()->isNone());
    }
}
