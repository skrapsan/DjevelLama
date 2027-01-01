<?php
declare(strict_types=1);

namespace DjevelLama;

use DjevelLama\Notes\NoteException;

/** Writes a ZIP file without PHP's zip extension, which some web hosts leave out. */
final class Zip
{
    /** @var resource */
    private $out;
    private string $directory = '';
    private int $count = 0;
    private array $names = [];

    public function __construct()
    {
        $this->out = tmpfile() ?: throw new NoteException('The server has no place for temporary files. Ask your web host about it.');
    }

    /** Whether a name is taken. Some systems do not tell capital letters from small ones. */
    public function has(string $name): bool
    {
        return isset($this->names[mb_strtolower($name)]);
    }

    public function isEmpty(): bool
    {
        return $this->count === 0;
    }

    public function add(string $name, string $data, ?int $time = null): void
    {
        $at = ftell($this->out);
        if ($this->count >= 65000 || $at + strlen($data) > 4_000_000_000) {
            throw new NoteException('This is too much for one file. Leave out pictures or earlier versions, or export one campaign at a time.');
        }
        $packed = preg_match('/\.(jpe?g|png|gif|webp)$/i', $name) ? $data : gzdeflate($data);
        $method = strlen($packed) < strlen($data) ? 8 : 0;
        $packed = $method ? $packed : $data;
        $d = getdate($time ?? time());
        $head = pack('vvvvvVVVvv', 20, 0x0800, $method, $d['hours'] << 11 | $d['minutes'] << 5 | $d['seconds'] >> 1,
            max(0, $d['year'] - 1980) << 9 | $d['mon'] << 5 | $d['mday'], crc32($data), strlen($packed), strlen($data), strlen($name), 0);
        $this->write("PK\x03\x04" . $head . $name . $packed);
        $this->directory .= "PK\x01\x02" . pack('v', 20) . $head . pack('vvvVV', 0, 0, 0, 0, $at) . $name;
        $this->names[mb_strtolower($name)] = true;
        $this->count++;
    }

    /** Sends the file to the browser. Nothing can be added after this. */
    public function send(string $name): void
    {
        $at = ftell($this->out);
        $this->write($this->directory . "PK\x05\x06" . pack('vvvvVVv', 0, 0, $this->count, $this->count, strlen($this->directory), $at, 0));
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . ftell($this->out));
        rewind($this->out);
        fpassthru($this->out);
    }

    private function write(string $bytes): void
    {
        if (@fwrite($this->out, $bytes) !== strlen($bytes)) {
            throw new NoteException('The server ran out of space for temporary files. Leave out pictures or earlier versions.');
        }
    }
}
