<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Exception;

/** The file can't be read (missing, wrong format, sheet not found, download failed). */
class SourceException extends \RuntimeException
{
}
