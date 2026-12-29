<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Event;

/**
 * After the mappings filled the object, before it is saved (also in a dry run: check $context->dryRun before you
 * store anything). Add problems with $event->context->problems->add(...) to refuse the row, or change the object.
 */
final class PreSaveRowEvent extends RowEvent
{
}
