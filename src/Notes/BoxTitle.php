<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

use League\CommonMark\Node\Block\AbstractBlock;

/** The title of a box, which opens and closes it if it can be folded. */
final class BoxTitle extends AbstractBlock
{
    public function __construct(public readonly bool $folds)
    {
        parent::__construct();
    }
}
