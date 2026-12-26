<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\ExtensionInterface;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;

/**
 * [[Note]], [[Note#Heading]] and [[Note|label]].
 * The resolver receives a note name and returns [url, css class], or null for plain text.
 */
final class WikiLinks implements ExtensionInterface, InlineParserInterface
{
    /** @var callable(string): ?array{string,string} */
    public $resolver;

    public function __construct()
    {
        $this->resolver = static fn (string $name): ?array => null;
    }

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment->addInlineParser($this, 200);
    }

    public function getMatchDefinition(): InlineParserMatch
    {
        return InlineParserMatch::regex('\[\[([^\[\]|#\n]+)(#[^\[\]|\n]*)?(?:\|([^\[\]\n]+))?\]\]');
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $m = $inlineContext->getMatches();
        $name = trim($m[1]);
        if ($name === '') {
            return false;
        }
        $inlineContext->getCursor()->advanceBy($inlineContext->getFullMatchLength());
        $label = trim($m[3] ?? '') !== '' ? trim($m[3]) : $name;
        $target = ($this->resolver)($name);
        if ($target === null) {
            $inlineContext->getContainer()->appendChild(new Text($label));
            return true;
        }
        $link = new Link($target[0], $label);
        $link->data->set('attributes/class', $target[1]);
        $inlineContext->getContainer()->appendChild($link);
        return true;
    }

    /** Obsidian may write [[Folder/Note]]; only the last part names the note. */
    public static function key(string $name): string
    {
        $name = str_contains($name, '/') ? substr($name, strrpos($name, '/') + 1) : $name;
        return mb_substr(mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name) ?? '')), 0, 160);
    }
}
