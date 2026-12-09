<?php

declare(strict_types = 1);

namespace Opal\Tests\Filesystem;

/** A temporary directory per test, under sys_get_temp_dir(), after Symfony's FilesystemTestCase. */
trait FilesystemTestTrait
{
    private string $workspace;

    protected function setUpWorkspace(): void
    {
        $this->workspace = \sys_get_temp_dir() . '/opal-test-' . \uniqid('', true);
        \mkdir($this->workspace, 0777, true);
    }

    protected function tearDownWorkspace(): void
    {
        if (!\is_dir($this->workspace)) {
            return;
        }

        $this->removeDirectory($this->workspace);
    }

    private function removeDirectory(string $dir): void
    {
        if (!\is_dir($dir)) {
            return;
        }

        $entries = \scandir($dir);

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $dir . '/' . $entry;

            if (\is_link($path)) {
                \unlink($path);
            } elseif (\is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                @\chmod($path, 0666);
                @\unlink($path);
            }
        }

        @\rmdir($dir);
    }
}
