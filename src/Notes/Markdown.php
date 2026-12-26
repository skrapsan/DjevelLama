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
    private MarkdownConverter $converter;

    public function __construct()
    {
        $this->links = new WikiLinks();
        $env = new Environment(['html_input' => 'escape', 'allow_unsafe_links' => false, 'max_nesting_level' => 50]);
        $env->addExtension(new CommonMarkCoreExtension());
        $env->addExtension(new GithubFlavoredMarkdownExtension());
        $env->addExtension($this->links);
        $this->converter = new MarkdownConverter($env);
    }

    public function html(string $text, callable $resolver): string
    {
        $this->links->resolver = $resolver;
        return (string) $this->converter->convert($text);
    }

    /** Names linked from the text. Uses the real parser, so links in code are not counted. */
    public function linkedNames(string $text): array
    {
        $names = [];
        $this->html($text, function (string $name) use (&$names): ?array {
            $names[WikiLinks::key($name)] = true;
            return null;
        });
        return array_map('strval', array_keys($names));
    }
}
