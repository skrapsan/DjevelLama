<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Extension\ExtensionInterface;
use League\CommonMark\Node\Inline\{Newline, Text};
use League\CommonMark\Node\Node;
use League\CommonMark\Parser\Inline\{InlineParserInterface, InlineParserMatch};
use League\CommonMark\Parser\InlineParserContext;
use League\CommonMark\Renderer\{ChildNodeRendererInterface, NodeRendererInterface};
use League\CommonMark\Util\HtmlElement;

/**
 * Boxes as Obsidian writes them: a quote that starts with "[!note] Title". A - or + after the bracket makes one that can be folded,
 * closed or open from the start. A box only changes how text looks. It hides nothing.
 */
final class Boxes implements ExtensionInterface, InlineParserInterface, NodeRendererInterface
{
    // The same rule as in editor/src/markdown.js
    private const START = '\[!([\p{L}][\p{L}\p{N} _-]{0,30})\]([+-]?)[ \t]*';
    private const LOOKS = [
        'is-read' => ['read-aloud', 'read aloud', 'read', 'quote', 'cite'],
        'is-rules' => ['rules', 'rule', 'example'],
        'is-warning' => ['warning', 'caution', 'attention', 'danger', 'error', 'bug', 'failure', 'fail', 'missing', 'important'],
    ];
    private const NAMES = ['read' => 'Read aloud', 'read-aloud' => 'Read aloud', 'rule' => 'Rules'];

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment->addInlineParser($this, 205)
            ->addEventListener(DocumentParsedEvent::class, $this->shape(...))
            ->addRenderer(Box::class, $this)->addRenderer(BoxTitle::class, $this);
    }

    /** The text without the codes, for search. */
    public static function strip(string $text): string
    {
        return preg_replace('/^([ \t]*(?:[-*+>]|\d+[.)])[ \t>*+\-]*)' . self::START . '/mu', '$1', $text) ?? $text;
    }

    public function getMatchDefinition(): InlineParserMatch
    {
        return InlineParserMatch::regex(self::START);
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $at = $inlineContext->getContainer();
        $quote = $at->parent();
        if ($inlineContext->getCursor()->getPosition() !== 0 || !$quote instanceof BlockQuote || $quote->firstChild() !== $at) {
            return false;
        }
        [$kind, $fold] = $inlineContext->getSubMatches() + [1 => ''];
        $inlineContext->getCursor()->advanceBy($inlineContext->getFullMatchLength());
        $at->appendChild(new BoxStart(trim($kind), $fold));
        return true;
    }

    private function shape(DocumentParsedEvent $event): void
    {
        $found = [];
        foreach ($event->getDocument()->iterator() as $node) {
            if ($node instanceof BoxStart) {
                $found[] = $node;
            }
        }
        foreach ($found as $start) {
            $first = $start->parent();
            $quote = $first->parent();
            $title = new BoxTitle($start->fold !== '');
            for ($n = $start->next(); $n !== null && !$n instanceof Newline; $n = $next) {
                $next = $n->next();
                $title->appendChild($n);
            }
            $n?->detach();
            $start->detach();
            if (!$title->hasChildren()) {
                $title->appendChild(new Text(self::name($start->kind)));
            }
            $box = new Box(self::look($start->kind), $start->fold);
            $box->appendChild($title);
            foreach ([...$quote->children()] as $child) {
                if ($child !== $first || $first->hasChildren()) {
                    $box->appendChild($child);
                }
            }
            $quote->replaceWith($box);
        }
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): \Stringable
    {
        if ($node instanceof BoxTitle) {
            return new HtmlElement($node->folds ? 'summary' : 'p', ['class' => 'box-title'], $childRenderer->renderNodes($node->children()));
        }
        assert($node instanceof Box);
        return new HtmlElement($node->fold === '' ? 'div' : 'details', ['class' => "box $node->look"] + ($node->fold === '+' ? ['open' => true] : []), "\n" . $childRenderer->renderNodes($node->children()) . "\n");
    }

    private static function look(string $kind): string
    {
        return array_find_key(self::LOOKS, fn ($kinds) => in_array(mb_strtolower($kind), $kinds, true)) ?? 'is-note';
    }

    private static function name(string $kind): string
    {
        return self::NAMES[mb_strtolower($kind)] ?? mb_ucfirst(strtr($kind, '-_', '  '));
    }
}
