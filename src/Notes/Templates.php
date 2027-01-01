<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

/** What a new note of each type starts with. A world's own templates are files in its .templates folder. */
final class Templates
{
    public function __construct(private WorldFiles $files, private Fields $fields)
    {
    }

    /** @return array{body:string,properties:string,tags:string,own:bool,hash:string,error:string} */
    public function get(array $c, string $type): array
    {
        $raw = is_file($file = $this->file($c, $type)) ? (string) file_get_contents($file) : null;
        $error = '';
        try {
            $doc = $raw === null ? null : Document::parse($raw);
        } catch (NoteException $e) {
            $doc = null;
            $error = $e->getMessage();
        }
        $doc ??= new Document([], Types::template($type, $this->fields->has($c, $type)));
        return ['body' => $doc->body, 'properties' => $doc->propertyLines(), 'tags' => implode(', ', $doc->list('tags')), 'own' => $raw !== null, 'hash' => sha1((string) $raw), 'error' => $error];
    }

    /** @return array<string,array{body:string,properties:string,tags:string,scope:string}> for switching type in the editor */
    public function starters(array $c): array
    {
        $all = [];
        foreach (array_keys(Types::ALL) as $type) {
            $all[$type] = array_intersect_key($this->get($c, $type), ['body' => 1, 'properties' => 1, 'tags' => 1]) + ['scope' => Types::defaultScope($type)];
        }
        return $all;
    }

    /** @param ?array{body:string,properties:string,tags:string} $in null goes back to the built-in template */
    public function save(array $c, string $type, ?array $in, string $baseHash): void
    {
        $doc = $in === null ? null : new Document(array_filter(['tags' => (new Document(['tags' => $in['tags']], ''))->list('tags'), 'properties' => Document::readProperties($in['properties'])]), str_replace("\r\n", "\n", $in['body']));
        $this->files->locked($c, function () use ($c, $type, $doc, $baseHash): void {
            if ($this->get($c, $type)['hash'] !== $baseHash) {
                throw new NoteException('Someone else changed this template while you were editing. Copy your text, open the template again and add your changes.');
            }
            if ($doc === null) {
                WorldFiles::trash($this->files->dir($c), '.templates/' . basename($this->file($c, $type)));
            } else {
                WorldFiles::write($this->file($c, $type), $doc->toString());
            }
        });
    }

    private function file(array $c, string $type): string
    {
        return $this->files->dir($c) . '/.templates/' . Types::folder($type) . '.md';
    }
}
