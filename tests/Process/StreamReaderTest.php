<?php

declare(strict_types = 1);

namespace Opal\Tests\Process;

use Opal\Process\Exception\ProcessTimeout;
use Opal\Process\StreamReader;
use PHPUnit\Framework\TestCase;
use Time\Duration;

final class StreamReaderTest extends TestCase
{
    /** @var resource */
    private $readEnd;

    /** @var resource|null */
    private $writeEnd;

    protected function setUp(): void
    {
        // A socket pair, unlike php://memory, works with stream_select().
        $pair = \stream_socket_pair(\STREAM_PF_UNIX, \STREAM_SOCK_STREAM, \STREAM_IPPROTO_IP);
        $this->assertIsArray($pair);
        [$this->readEnd, $this->writeEnd] = $pair;
    }

    protected function tearDown(): void
    {
        $this->closeWriteEnd();

        if (\is_resource($this->readEnd)) {
            \fclose($this->readEnd);
        }
    }

    public function testReadUntilStopsAtEachDelimiter(): void
    {
        $reader = $this->readerOf("first\nsecond\nthird");

        foreach (["first\n", "second\n", 'third'] as $expected) {
            $line = $reader->readUntil("\n", Duration::fromSeconds(1));

            $this->assertSame($expected, $line->unwrap()->toString());
        }

        $this->assertTrue($reader->isEof());
    }

    public function testReadUntilFindsDelimiterCutByARead(): void
    {
        $reader = $this->readerOf("ab\r\ncd", 3);

        $line = $reader->readUntil("\r\n", Duration::fromSeconds(1));
        $rest = $reader->readAll(Duration::fromSeconds(1));

        $this->assertSame("ab\r\n", $line->unwrap()->toString());
        $this->assertSame('cd', $rest->unwrap()->toString());
    }

    public function testReadAllAndReadAvailableStartWithBytesReadAhead(): void
    {
        $reader = $this->readerOf("line\nrest");

        $reader->readUntil("\n", Duration::fromSeconds(1))->unwrap();

        $this->assertFalse($reader->isEof());

        $available = $reader->readAvailable();
        $rest = $reader->readAll(Duration::fromSeconds(1));

        $this->assertSame('rest', $available->unwrap()->toString());
        $this->assertSame('', $rest->unwrap()->toString());
    }

    public function testTimeoutKeepsWhatWasRead(): void
    {
        \fwrite($this->writeEnd(), 'partial');
        $reader = StreamReader::from($this->readEnd);

        $result = $reader->readUntil("\n", Duration::fromMilliseconds(100));
        $this->assertInstanceOf(ProcessTimeout::class, $result->unwrapErr());

        \fwrite($this->writeEnd(), "\n");
        $this->closeWriteEnd();

        $line = $reader->readUntil("\n", Duration::fromSeconds(1));
        $this->assertSame("partial\n", $line->unwrap()->toString());
    }

    private function readerOf(string $data, int $bufferSize = 8192): StreamReader
    {
        \fwrite($this->writeEnd(), $data);
        $this->closeWriteEnd();

        return StreamReader::from($this->readEnd, $bufferSize);
    }

    /** @return resource */
    private function writeEnd()
    {
        $this->assertIsResource($this->writeEnd);

        return $this->writeEnd;
    }

    private function closeWriteEnd(): void
    {
        if (\is_resource($this->writeEnd)) {
            \fclose($this->writeEnd);
        }

        $this->writeEnd = null;
    }
}
