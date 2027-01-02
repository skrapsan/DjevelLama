<?php
declare(strict_types=1);

namespace DjevelLama;

use DjevelLama\Notes\NoteException;

/** Reads a ZIP file that a person has uploaded, so nothing in it can be trusted. It never writes anything to disk. */
final class Unzip
{
    private const MOST_FILES = 65000;
    private const BROKEN = 'This is not a ZIP file, or it did not arrive in one piece.';

    /** @var resource */
    private $in;
    private int $size;
    /** @var array<string,array{at:int,packed:int,size:int,method:int,crc:int,time:int}> */
    private array $entries = [];

    public function __construct(string $file, int $most = 2 << 30)
    {
        $this->in = @fopen($file, 'rb') ?: throw new NoteException(self::BROKEN);
        $this->size = (int) filesize($file);
        $from = max(0, $this->size - 65557);
        $tail = $this->bytes($from, $this->size - $from);
        $end = strrpos($tail, "PK\x05\x06");
        if ($end === false || strlen($tail) < $end + 22) {
            throw new NoteException(self::BROKEN);
        }
        $x = unpack('vcount/Vsize/Vat', $tail, $end + 10);
        if ($x['count'] > self::MOST_FILES || $x['at'] + $x['size'] > $this->size) {
            throw new NoteException(self::BROKEN);
        }
        $list = $this->bytes($x['at'], $x['size']);
        for ($i = 0, $at = 0, $total = 0; $i < $x['count']; $i++) {
            if (substr($list, $at, 4) !== "PK\x01\x02" || strlen($list) < $at + 46) {
                throw new NoteException(self::BROKEN);
            }
            $e = unpack('vflags/vmethod/vtime/vdate/Vcrc/Vpacked/Vsize/vname/vextra/vcomment/vdisk/vin/Vout/Vat', $list, $at + 8);
            $name = substr($list, $at + 46, $e['name']);
            $at += 46 + $e['name'] + $e['extra'] + $e['comment'];
            if (str_ends_with($name, '/')) {
                continue;
            }
            if (($total += $e['size']) > $most) {
                throw new NoteException($most < 1 << 30 ? 'There is more than ' . ($most >> 20) . ' MB in this file.' : 'There is more than ' . ($most >> 30) . ' GB in this file. Export it again in smaller parts, or without pictures.');
            }
            if ($e['flags'] & 1) {
                throw new NoteException('This file has a password. Save it again without one.');
            }
            $this->entries[$name] = ['at' => $e['at'], 'packed' => $e['packed'], 'size' => $e['size'], 'method' => $e['method'], 'crc' => $e['crc'],
                'time' => (int) mktime($e['time'] >> 11, $e['time'] >> 5 & 63, ($e['time'] & 31) * 2, $e['date'] >> 5 & 15, $e['date'] & 31, 1980 + ($e['date'] >> 9))];
        }
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_map(strval(...), array_keys($this->entries));
    }

    public function time(string $name): int
    {
        return min(time(), $this->entries[$name]['time']);
    }

    /** @return ?string null when it is not there, is larger than $most, or is damaged */
    public function read(string $name, int $most): ?string
    {
        $e = $this->entries[$name] ?? null;
        if ($e === null || $e['size'] > $most || $e['packed'] > $this->size) {
            return null;
        }
        $head = $this->bytes($e['at'], 30);
        if (strlen($head) < 30 || !str_starts_with($head, "PK\x03\x04")) {
            return null;
        }
        $x = unpack('vname/vextra', $head, 26);
        $data = $this->bytes($e['at'] + 30 + $x['name'] + $x['extra'], $e['packed']);
        // A little file can hide a huge one. This stops at the size it says it has.
        $data = match ($e['method']) {
            0 => $data,
            8 => $e['size'] === 0 ? '' : @gzinflate($data, $e['size']),
            default => false,
        };
        return is_string($data) && strlen($data) === $e['size'] && crc32($data) === $e['crc'] ? $data : null;
    }

    private function bytes(int $at, int $length): string
    {
        return $length < 1 || fseek($this->in, $at) !== 0 ? '' : (string) stream_get_contents($this->in, $length);
    }
}
