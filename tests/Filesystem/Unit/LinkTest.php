<?php

declare(strict_types = 1);

namespace Opal\Tests\Filesystem\Unit;

use Opal\Filesystem\Exception\AlreadyExists;
use Opal\Filesystem\Exception\FileNotFound;
use Opal\Filesystem\Exception\InvalidFileType;
use Opal\Filesystem\Link;
use Opal\Filesystem\Path;
use Opal\Tests\Filesystem\FilesystemTestTrait;
use PHPUnit\Framework\TestCase;

final class LinkTest extends TestCase
{
    use FilesystemTestTrait;

    protected function setUp(): void
    {
        $this->setUpWorkspace();

        \file_put_contents($this->workspace . '/sourceFile.txt', 'source content');
        \mkdir($this->workspace . '/targetDir');
    }

    protected function tearDown(): void
    {
        $this->tearDownWorkspace();
    }

    public function testHard(): void
    {
        $sourcePath = Path::from($this->workspace . '/sourceFile.txt');
        $linkPath = Path::from($this->workspace . '/hardlink.txt');

        $result = Link::hard($sourcePath, $linkPath);

        $this->assertTrue($result->isOk());
        $this->assertTrue(\file_exists($linkPath->toString()));
        $this->assertSame('source content', \file_get_contents($linkPath->toString()));

        \file_put_contents($sourcePath->toString(), 'updated content');
        $this->assertSame('updated content', \file_get_contents($linkPath->toString()));
    }

    public function testHardToNonExistentFile(): void
    {
        $sourcePath = Path::from($this->workspace . '/nonExistentFile.txt');
        $linkPath = Path::from($this->workspace . '/hardlink.txt');

        $result = Link::hard($sourcePath, $linkPath);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(FileNotFound::class, $result->unwrapErr());
    }

    public function testSym(): void
    {
        $sourcePath = Path::from($this->workspace . '/sourceFile.txt');
        $linkPath = Path::from($this->workspace . '/softlink.txt');

        $result = Link::sym($sourcePath, $linkPath);

        $this->assertTrue($result->isOk());
        $this->assertTrue(\is_link($linkPath->toString()));
        $this->assertTrue(\file_exists($linkPath->toString()));
        $this->assertSame('source content', \file_get_contents($linkPath->toString()));

        \file_put_contents($sourcePath->toString(), 'updated through symlink');
        $this->assertSame('updated through symlink', \file_get_contents($linkPath->toString()));
    }

    public function testSymToMissingTargetCreatesBrokenLink(): void
    {
        $linkPath = $this->workspace . '/softlink.txt';

        $result = Link::sym($this->workspace . '/nonExistentFile.txt', $linkPath);

        $this->assertTrue($result->isOk());
        $this->assertTrue(\is_link($linkPath));
        $this->assertFalse(\file_exists($linkPath));
    }

    public function testSymResolvesRelativeTargetFromLinkDirectory(): void
    {
        $linkPath = $this->workspace . '/targetDir/softlink.txt';

        $result = Link::sym('../sourceFile.txt', $linkPath);

        $this->assertTrue($result->isOk());
        $this->assertSame('../sourceFile.txt', \readlink($linkPath));
        $this->assertSame('source content', \file_get_contents($linkPath));
    }

    public function testSymRefusesBrokenLinkAsDestination(): void
    {
        $brokenLink = $this->workspace . '/broken';
        \symlink($this->workspace . '/elsewhere', $brokenLink);

        $result = Link::sym($this->workspace . '/sourceFile.txt', $brokenLink);

        $this->assertInstanceOf(AlreadyExists::class, $result->unwrapErr());
        $this->assertFalse(\file_exists($this->workspace . '/elsewhere'));
        $this->assertFalse(\is_link($this->workspace . '/elsewhere'));
    }

    public function testHardRefusesBrokenLinkAsDestination(): void
    {
        $brokenLink = $this->workspace . '/broken';
        \symlink($this->workspace . '/elsewhere', $brokenLink);

        $result = Link::hard($this->workspace . '/sourceFile.txt', $brokenLink);

        $this->assertInstanceOf(AlreadyExists::class, $result->unwrapErr());
    }

    public function testSymWithExistingTarget(): void
    {
        $sourcePath = Path::from($this->workspace . '/sourceFile.txt');
        $linkPath = Path::from($this->workspace . '/targetDir/softlink.txt');

        $result = Link::sym($sourcePath, $linkPath);
        $this->assertTrue($result->isOk());

        // Try to create the same symlink again
        $result = Link::sym($sourcePath, $linkPath);
        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(AlreadyExists::class, $result->unwrapErr());
    }

    public function testRead(): void
    {
        $sourcePath = Path::from($this->workspace . '/sourceFile.txt');
        $linkPath = Path::from($this->workspace . '/symlink.txt');

        Link::sym($sourcePath, $linkPath);

        $result = Link::read($linkPath);

        $this->assertTrue($result->isOk());
        $this->assertEquals($sourcePath->toString(), $result->unwrap()->toString());
    }

    public function testReadForNonSymlink(): void
    {
        $path = Path::from($this->workspace . '/sourceFile.txt');
        $result = Link::read($path);

        $this->assertTrue($result->isErr());
        $this->assertInstanceOf(InvalidFileType::class, $result->unwrapErr());
    }
}
