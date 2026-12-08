<?php

declare(strict_types = 1);

namespace Opal\Process\Exception;

final class PipelineSpawnNotAllowed extends \LogicException implements ProcessExceptionInterface
{
    /** @psalm-capabilities write-this-props */
    public function __construct(string $message = 'Cannot spawn a pipeline command, use run() instead', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
