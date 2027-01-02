<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

use League\CommonMark\Node\Block\AbstractBlock;

/** A box with its title first. */
final class Box extends AbstractBlock
{
    public function __construct(public readonly string $look, public readonly string $fold)
    {
        parent::__construct();
    }
}
