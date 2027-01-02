<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

use League\CommonMark\Node\Inline\AbstractInline;

/** Stands at the start of the text until the whole document has been read. */
final class BoxStart extends AbstractInline
{
    public function __construct(public readonly string $kind, public readonly string $fold)
    {
        parent::__construct();
    }
}
