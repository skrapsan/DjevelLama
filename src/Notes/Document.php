<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/** A Markdown file with YAML front matter. Unknown front matter keys are kept as they are. */
final class Document
{
    public function __construct(public array $meta, public string $body)
    {
    }

    public static function parse(string $raw): self
    {
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        if (!mb_check_encoding($raw, 'UTF-8')) {
            throw new NoteException('The file is not saved as UTF-8.');
        }
        if (!preg_match('/\A---[ \t]*\R(.*?)(?:\R)?^---[ \t]*(?:\R|\z)(.*)\z/ms', $raw, $m)) {
            return new self([], $raw);
        }
        try {
            $meta = Yaml::parse($m[1], Yaml::PARSE_DATETIME);
        } catch (ParseException $e) {
            throw new NoteException('The properties at the top of the file are not valid YAML: ' . $e->getMessage());
        }
        $meta = is_array($meta) ? $meta : [];
        array_walk_recursive($meta, function (&$v): void {
            if ($v instanceof \DateTimeInterface) {
                $v = $v->format('His') === '000000' ? $v->format('Y-m-d') : $v->format('c');
            }
        });
        return new self($meta, ltrim($m[2], "\r\n"));
    }

    public function toString(): string
    {
        return "---\n" . Yaml::dump($this->meta, 3, 2) . "---\n\n" . rtrim($this->body) . "\n";
    }

    /** @return list<string> */
    public function list(string $key): array
    {
        $v = $this->meta[$key] ?? [];
        $v = is_string($v) ? explode(',', $v) : (is_array($v) ? $v : [$v]);
        $v = array_map(fn ($x) => is_scalar($x) ? ltrim(trim((string) $x), '#') : '', $v);
        return array_values(array_unique(array_filter($v, fn ($x) => $x !== '')));
    }

    /** @return array<string,string> */
    public function properties(): array
    {
        $out = [];
        $props = $this->meta['properties'] ?? [];
        foreach (is_array($props) ? $props : [] as $k => $v) {
            $out[(string) $k] = is_array($v) ? implode(', ', array_filter($v, 'is_scalar')) : (string) $v;
        }
        return $out;
    }
}
