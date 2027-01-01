<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

use DjevelLama\Db;

/** What one person may see in one campaign. All visibility decisions go through here. */
final class Viewer
{
    private array $revealed = [];

    /**
     * @param ?int $userId 0 for someone who only sees what the whole party knows, null for what everyone may see
     * @param ?\Closure $fields from Fields::ruler(). Without it, nothing in the fields of a game system is seen.
     */
    public function __construct(Db $db, int $campaignId, public readonly bool $seesAll, ?int $userId, private ?\Closure $fields = null)
    {
        if ($seesAll) {
            return;
        }
        // What is public counts only while the note still belongs to the campaign, or the world, that made it so.
        $rows = $db->all('SELECT p.note_uid, p.secret_key FROM {public_reveals} p JOIN {notes} n ON n.uid = p.note_uid AND COALESCE(n.campaign_id, 0) = p.campaign_id WHERE p.campaign_id IN (0, ?)', [$campaignId]);
        if ($userId !== null) {
            array_push($rows, ...$db->all('SELECT note_uid, secret_key FROM {reveals} WHERE campaign_id = ? AND user_id IN (0, ?)', [$campaignId, $userId]));
        }
        foreach ($rows as $r) {
            $this->revealed[$r['note_uid'] . '|' . $r['secret_key']] = true;
        }
    }

    public static function forRole(Db $db, int $campaignId, string $role, int $userId, ?\Closure $fields = null): self
    {
        return new self($db, $campaignId, in_array($role, ['gm', 'cogm'], true), $role === 'player' ? $userId : 0, $fields);
    }

    /** Someone who is not logged in, reading the public wiki. */
    public static function forPublic(Db $db, int $campaignId, ?\Closure $fields = null): self
    {
        return new self($db, $campaignId, false, null, $fields);
    }

    public function canSee(string $noteUid, string $secretPath = ''): bool
    {
        if ($this->seesAll) {
            return true;
        }
        if (!isset($this->revealed["$noteUid|"])) {
            return false;
        }
        if (str_starts_with($secretPath, '~')) {
            // A field is as visible as its group is now, which may have changed since the note was saved.
            $secretPath = $this->fields === null ? null : ($this->fields)($secretPath);
            if ($secretPath === null) {
                return false;
            }
        }
        foreach ($secretPath === '' ? [] : explode('/', $secretPath) as $key) {
            if ($key === Secrets::UNKEYED || !isset($this->revealed["$noteUid|$key"])) {
                return false;
            }
        }
        return true;
    }
}
