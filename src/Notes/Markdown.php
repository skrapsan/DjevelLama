<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;

final class Markdown
{
    private WikiLinks $links;
    private ImageEmbeds $images;
    private MarkdownConverter $converter;

    public function __construct()
    {
        $this->links = new WikiLinks();
        $this->images = new ImageEmbeds();
        $env = new Environment(['html_input' => 'escape', 'allow_unsafe_links' => false, 'max_nesting_level' => 50]);
        $env->addExtension(new CommonMarkCoreExtension());
        $env->addExtension(new GithubFlavoredMarkdownExtension());
        $env->addExtension($this->links);
        $env->addExtension($this->images);
        $env->addExtension(new Boxes());
        $this->converter = new MarkdownConverter($env);
    }

    public function html(string $text, callable $resolver, ?callable $images = null): string
    {
        $this->links->resolver = $resolver;
        $this->images->resolver = $images ?? static fn (string $name): ?array => null;
        return (string) $this->converter->convert($text);
    }

    /**
     * Names of the notes and pictures the text refers to. Uses the real parser, so anything in code is not counted.
     *
     * @return array{list<string>,list<string>}
     */
    public function references(string $text): array
    {
        $names = [];
        $pictures = [];
        $this->html($text, function (string $name) use (&$names): ?array {
            $names[WikiLinks::key($name)] = true;
            return null;
        }, function (string $name) use (&$pictures): ?array {
            $pictures[WikiLinks::key($name)] = true;
            return null;
        });
        return [array_map('strval', array_keys($names)), array_map('strval', array_keys($pictures))];
    }
}
