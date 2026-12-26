<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

use DjevelLama\Db;

/** What one person may see in one campaign. All visibility decisions go through here. */
final class Viewer
{
    private array $revealed = [];

    /** @param int $userId 0 for someone who only sees what the whole party knows */
    public function __construct(Db $db, int $campaignId, public readonly bool $seesAll, int $userId)
    {
        if ($seesAll) {
            return;
        }
        $rows = $db->all('SELECT note_uid, secret_key FROM {reveals} WHERE campaign_id = ? AND user_id IN (0, ?)', [$campaignId, $userId]);
        foreach ($rows as $r) {
            $this->revealed[$r['note_uid'] . '|' . $r['secret_key']] = true;
        }
    }

    public static function forRole(Db $db, int $campaignId, string $role, int $userId): self
    {
        return new self($db, $campaignId, in_array($role, ['gm', 'cogm'], true), $role === 'player' ? $userId : 0);
    }

    public function canSee(string $noteUid, string $secretPath = ''): bool
    {
        if ($this->seesAll) {
            return true;
        }
        if (!isset($this->revealed["$noteUid|"])) {
            return false;
        }
        foreach ($secretPath === '' ? [] : explode('/', $secretPath) as $key) {
            if ($key === Secrets::UNKEYED || !isset($this->revealed["$noteUid|$key"])) {
                return false;
            }
        }
        return true;
    }
}
