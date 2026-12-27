<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\CommonMark\Node\Inline\Strong;
use League\CommonMark\Extension\ExtensionInterface;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;

/**
 * ![[picture.jpg]], ![[picture.jpg|300]] for a width, ![[picture.jpg|a description]], or both.
 * The resolver receives the file name and returns [url, width, height], a message, or null for nothing.
 */
final class ImageEmbeds implements ExtensionInterface, InlineParserInterface
{
    /** @var callable(string): (array{string,int,int}|string|null) */
    public $resolver;

    public function __construct()
    {
        $this->resolver = static fn (string $name): ?array => null;
    }

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment->addInlineParser($this, 210);
    }

    public function getMatchDefinition(): InlineParserMatch
    {
        return InlineParserMatch::regex('!\[\[([^\[\]|#\n]+\.(?:jpe?g|png|gif|webp))((?:\|[^\[\]|\n]*)*)\]\]');
    }

    /** The text without its picture codes, for search: a file name can give away too much. */
    public static function strip(string $text): string
    {
        return preg_replace('/!\[\[[^\[\]|#\n]+\.(?:jpe?g|png|gif|webp)((?:\|[^\[\]|\n]*)*)\]\]/iu', '$1', $text) ?? '';
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $m = $inlineContext->getMatches();
        $inlineContext->getCursor()->advanceBy($inlineContext->getFullMatchLength());
        $found = ($this->resolver)(trim($m[1]));
        if ($found === null) {
            return true;
        }
        if (is_string($found)) {
            $note = new Strong();
            $note->appendChild(new Text($found));
            $inlineContext->getContainer()->appendChild($note);
            return true;
        }
        [$url, $width, $height] = $found;
        $alt = '';
        foreach (array_map('trim', explode('|', substr($m[2] ?? '', 1))) as $option) {
            if (preg_match('/^(\d{1,4})(?:x\d+)?$/', $option, $w) && (int) $w[1] > 0) {
                $height = max(1, (int) round($height * (int) $w[1] / $width));
                $width = (int) $w[1];
            } elseif ($option !== '') {
                $alt = $option;
            }
        }
        $image = new Image($url, $alt !== '' ? $alt : 'Picture');
        $image->data->set('attributes', ['width' => (string) $width, 'height' => (string) $height, 'loading' => 'lazy']);
        $link = new Link($url);
        $link->data->set('attributes/class', 'picture');
        $link->appendChild($image);
        $inlineContext->getContainer()->appendChild($link);
        return true;
    }
}
