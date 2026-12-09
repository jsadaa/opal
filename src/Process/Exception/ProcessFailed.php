<?php

declare(strict_types = 1);

namespace Opal\Process\Exception;

use Opal\Process\Output;

/** The program ran to the end with a non-zero exit code. The message is its stderr, the code its exit code. */
final class ProcessFailed extends \RuntimeException implements ProcessExceptionInterface
{
    private Output $output;

    /** @psalm-capabilities write-this-props */
    public function __construct(Output $output, ?\Throwable $previous = null)
    {
        parent::__construct($output->stderr()->toString(), $output->exitCode(), $previous);
        $this->output = $output;
    }

    public function output(): Output
    {
        return $this->output;
    }
}
