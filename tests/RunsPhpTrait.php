<?php

declare(strict_types = 1);

namespace Opal\Tests;

/** Runs code in a separate PHP process, for what the PHPUnit process cannot show: another SAPI, its own streams. */
trait RunsPhpTrait
{
    /**
     * Opal is autoloaded from src/, not with vendor/autoload.php: amphp/byte-stream, a Psalm dependency,
     * defines STDOUT outside the CLI. stdin receives $stdin, then is closed; stdout and stderr go to files,
     * so that a large output on one cannot block the process while the test reads the other.
     *
     * @param list<string> $php The command that runs the script
     * @return array{int, string, string} Exit code, stdout, stderr
     */
    private function runPhp(string $code, array $php = ['php'], string $stdin = ''): array
    {
        $src = \realpath(__DIR__ . '/../src');
        $script = \tempnam(\sys_get_temp_dir(), 'opal_test_');
        $stdoutFile = \tempnam(\sys_get_temp_dir(), 'opal_test_out_');
        $stderrFile = \tempnam(\sys_get_temp_dir(), 'opal_test_err_');
        $this->assertIsString($script);
        $this->assertIsString($stdoutFile);
        $this->assertIsString($stderrFile);

        \file_put_contents($script, <<<PHP
            <?php
            spl_autoload_register(static function (string \$class): void {
                if (str_starts_with(\$class, 'Opal\\\\')) {
                    require '{$src}/' . str_replace('\\\\', '/', substr(\$class, 5)) . '.php';
                }
            });
            {$code}
            PHP);

        $process = \proc_open(
            [...$php, $script],
            [0 => ['pipe', 'r'], 1 => ['file', $stdoutFile, 'w'], 2 => ['file', $stderrFile, 'w']],
            $pipes,
        );
        $this->assertIsResource($process);
        \fwrite($pipes[0], $stdin);
        \fclose($pipes[0]);
        $exitCode = \proc_close($process);

        $stdout = (string) \file_get_contents($stdoutFile);
        $stderr = (string) \file_get_contents($stderrFile);
        @\unlink($script);
        @\unlink($stdoutFile);
        @\unlink($stderrFile);

        return [$exitCode, $stdout, $stderr];
    }

    /** @return list<string> */
    private function phpCgi(): array
    {
        $cgi = \dirname(\PHP_BINARY) . '/php-cgi';

        if (!\is_executable($cgi)) {
            $this->markTestSkipped('php-cgi is not installed next to ' . \PHP_BINARY);
        }

        // -q: no CGI headers in the output
        return [$cgi, '-q'];
    }
}
