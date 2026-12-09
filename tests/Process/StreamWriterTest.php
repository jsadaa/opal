<?php

declare(strict_types = 1);

namespace Opal\Tests\Process;

use Opal\Process\StreamWriter;
use Opal\Type\Unit;
use PHPUnit\Framework\TestCase;

final class StreamWriterTest extends TestCase
{
    public function testWriteChunkedWaitsForRoomWithoutSpinning(): void
    {
        $process = \proc_open(['sh', '-c', 'sleep 0.5; wc -c'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        \stream_set_blocking($pipes[0], false);

        $cpuBefore = $this->cpuSeconds();
        $result = StreamWriter::from($pipes[0])->writeChunked(\str_repeat('x', 2_000_000));
        $cpu = $this->cpuSeconds() - $cpuBefore;
        \fclose($pipes[0]);

        $this->assertSame(2_000_000, $result->unwrap());
        $this->assertSame('2000000', \trim((string) \stream_get_contents($pipes[1])));
        // Retrying a full pipe in a loop keeps the CPU busy for the whole half-second the reader sleeps.
        $this->assertLessThan(0.25, $cpu);

        \fclose($pipes[1]);
        \proc_close($process);
    }

    public function testFlushReturnsUnit(): void
    {
        $stream = \fopen('php://memory', 'w');
        $this->assertIsResource($stream);

        $flushed = StreamWriter::from($stream)->flush();
        $this->assertInstanceOf(Unit::class, $flushed->unwrap());
    }

    private function cpuSeconds(): float
    {
        $usage = \getrusage();

        return $usage['ru_utime.tv_sec'] + $usage['ru_utime.tv_usec'] / 1e6
            + $usage['ru_stime.tv_sec'] + $usage['ru_stime.tv_usec'] / 1e6;
    }
}
