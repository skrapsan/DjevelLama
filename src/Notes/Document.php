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

    /** Never takes a file that cannot be read for an empty one. */
    public static function load(string $file): self
    {
        $raw = @file_get_contents($file);
        return self::parse($raw === false ? throw new NoteException('The server may not read the file. Check its permissions.') : $raw);
    }

    public static function parse(string $raw): self
    {
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        if (!mb_check_encoding($raw, 'UTF-8')) {
            throw new NoteException('The file is not saved as UTF-8.');
        }
        // Templates without tags and properties were once saved with this at the top.
        $raw = preg_replace('/\A(?:---\n\{\}---\s+)+/', '', $raw);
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
        return "---\n" . ($this->meta === [] ? '' : Yaml::dump($this->meta, 3, 2)) . "---\n\n" . rtrim($this->body) . "\n";
    }

    /** @return list<string> */
    public function list(string $key): array
    {
        $v = $this->meta[$key] ?? [];
        $v = is_string($v) ? explode(',', $v) : (is_array($v) ? $v : [$v]);
        $v = array_map(fn ($x) => is_scalar($x) ? ltrim(trim((string) $x), '#') : '', $v);
        return array_values(array_unique(array_filter($v, fn ($x) => $x !== '')));
    }

    /** The properties as people write them, one "Name: value" per line. */
    public function propertyLines(): string
    {
        $lines = '';
        foreach ($this->properties() as $k => $v) {
            $lines .= "$k: " . preg_replace('/\s*\R\s*/', ' ', $v) . "\n";
        }
        return $lines;
    }

    /** @return array<string,string> */
    public static function readProperties(string $lines): array
    {
        $props = [];
        foreach (preg_split('/\R/', $lines, -1, PREG_SPLIT_NO_EMPTY) as $line) {
            if (trim($line) === '') {
                continue;
            }
            if (!str_contains($line, ':')) {
                throw new NoteException("Write each property as “Name: value”. This line has no colon: {$line}");
            }
            [$k, $v] = array_map('trim', explode(':', $line, 2));
            $props[$k] = $v;
        }
        return $props;
    }

    /** @return array<string,string> the properties readers see, without those that still hold a hint */
    public function shownProperties(): array
    {
        return array_filter($this->properties(), fn ($v) => !Hints::in($v));
    }

    /** What is written in the fields of each game system. @return array<string,array<string,string>> */
    public function stats(): array
    {
        $out = [];
        $stats = $this->meta['stats'] ?? [];
        foreach (is_array($stats) ? $stats : [] as $system => $fields) {
            foreach (is_array($fields) ? $fields : [] as $k => $v) {
                $v = is_array($v) ? implode(', ', array_filter($v, 'is_scalar')) : (string) $v;
                if (trim($v) !== '') {
                    $out[(string) $system][(string) $k] = $v;
                }
            }
        }
        return $out;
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
