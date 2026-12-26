<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

/**
 * The notes one person can see, arranged under their parents.
 *
 * A note whose parent is hidden or missing stands at the top level. It is not moved up to
 * a visible grandparent, since that would hint at where the hidden note belongs.
 */
final class Tree
{
    /** @var array<string,array> note rows by uid */
    public readonly array $notes;
    /** @var array<string,string> uid => parent uid, or '' at the top level */
    private array $parents = [];
    /** @var array<string,list<array>> */
    private array $children = [];

    /** @param list<array> $visible rows that already passed the viewer's checks */
    public function __construct(array $visible)
    {
        $this->notes = array_column($visible, null, 'uid');
        foreach ($this->notes as $uid => $n) {
            $p = (string) $n['parent_uid'];
            $this->parents[$uid] = isset($this->notes[$p]) ? $p : '';
        }
        // Files edited by hand can form a loop. Break it, so no note becomes unreachable.
        foreach (array_keys($this->parents) as $uid) {
            $seen = [];
            for ($at = (string) $uid; $at !== ''; $at = $this->parents[$at]) {
                if (isset($seen[$at])) {
                    $this->parents[$at] = '';
                    break;
                }
                $seen[$at] = true;
            }
        }
        foreach ($this->notes as $uid => $n) {
            $this->children[$this->parents[$uid]][] = $n;
        }
        foreach ($this->children as &$list) {
            // Notes placed by hand come first, then the rest by title.
            usort($list, fn ($a, $b) => ($a['sort_order'] ?? PHP_INT_MAX) <=> ($b['sort_order'] ?? PHP_INT_MAX)
                ?: strnatcmp(mb_strtolower($a['title']), mb_strtolower($b['title'])));
        }
    }

    /** @return list<array> children of a note, or the top level for '' */
    public function children(string $uid = ''): array
    {
        return $this->children[$uid] ?? [];
    }

    /** @return array<string,array> from the top level down, without the note itself */
    public function ancestors(string $uid): array
    {
        $out = [];
        for ($at = $this->parents[$uid] ?? ''; $at !== ''; $at = $this->parents[$at]) {
            $out[$at] = $this->notes[$at];
        }
        return array_reverse($out, true);
    }

    /** Every note in reading order as [depth, row], leaving out one branch. */
    public function flat(string $without = '', string $from = '', int $depth = 0): array
    {
        $out = [];
        foreach ($this->children($from) as $n) {
            if ($n['uid'] !== $without) {
                array_push($out, [$depth, $n], ...$this->flat($without, $n['uid'], $depth + 1));
            }
        }
        return $out;
    }
}
