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
 * ![[picture.jpg]], with any of these after a |: a width, a description, and left, right or center.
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
        return preg_replace_callback('/!\[\[[^\[\]|#\n]+\.(?:jpe?g|png|gif|webp)((?:\|[^\[\]|\n]*)*)\]\]/iu', fn ($m) => ($alt = self::options($m[1])['alt']) === '' ? '' : "|$alt", $text) ?? '';
    }

    /** @return array{width:int,place:string,alt:string} width 0 and an empty place mean that nothing was chosen */
    private static function options(string $text): array
    {
        $found = ['width' => 0, 'place' => '', 'alt' => ''];
        foreach (array_map('trim', explode('|', $text)) as $option) {
            if (preg_match('/^(\d{1,4})(?:x\d+)?$/', $option, $w) && (int) $w[1] > 0) {
                $found['width'] = (int) $w[1];
            } elseif (preg_match('/^(left|right|center|centre)$/i', $option)) {
                $found['place'] = str_replace('centre', 'center', strtolower($option));
            } elseif ($option !== '') {
                $found['alt'] = $option;
            }
        }
        return $found;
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
        ['width' => $w, 'place' => $place, 'alt' => $alt] = self::options($m[2] ?? '');
        if ($w > 0) {
            [$width, $height] = [$w, max(1, (int) round($height * $w / $width))];
        }
        $image = new Image($url, $alt !== '' ? $alt : 'Picture');
        $image->data->set('attributes', ['width' => (string) $width, 'height' => (string) $height, 'loading' => 'lazy']);
        $link = new Link($url);
        $link->data->set('attributes/class', 'picture' . ($place === '' ? '' : " is-$place"));
        $link->appendChild($image);
        $inlineContext->getContainer()->appendChild($link);
        return true;
    }
}
