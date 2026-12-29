<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Exception;

/** The template can't be used as it is. The message is shown to the editor. */
class InvalidTemplateException extends \RuntimeException
{
    /** @param list<string> $problems */
    public function __construct(string $message, private readonly array $problems = [])
    {
        parent::__construct($problems === [] ? $message : $message.' '.implode(' ', $problems));
    }

    /** @return list<string> */
    public function problems(): array
    {
        return $this->problems;
    }
}
