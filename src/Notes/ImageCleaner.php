<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

/**
 * Removes hidden details from pictures, such as where a photo was taken. Only the
 * direction the camera was held is kept. The picture itself is not touched.
 */
final class ImageCleaner
{
    public static function clean(string $data, string $mime): string
    {
        return match ($mime) {
            'image/jpeg' => self::jpeg($data),
            'image/png' => self::png($data),
            'image/webp' => self::webp($data),
            default => $data,
        };
    }

    private static function jpeg(string $d): string
    {
        $head = '';
        $exif = '';
        $at = 2;
        $end = strlen($d);
        while ($at + 4 <= $end && $d[$at] === "\xFF") {
            $marker = ord($d[$at + 1]);
            if ($marker === 0xFF) { // padding
                $at++;
                continue;
            }
            if ($marker === 0xDA) { // the picture starts here
                return "\xFF\xD8" . $exif . $head . substr($d, $at);
            }
            $size = unpack('n', $d, $at + 2)[1];
            if ($size < 2 || $at + 2 + $size > $end) {
                break;
            }
            $segment = substr($d, $at, $size + 2);
            if ($marker === 0xE1 && ($o = self::orientation($segment)) > 1) {
                $exif = "\xFF\xE1\x00\x22Exif\x00\x00MM\x00\x2A\x00\x00\x00\x08\x00\x01\x01\x12\x00\x03\x00\x00\x00\x01\x00" . chr($o) . "\x00\x00\x00\x00\x00\x00";
            }
            // Keep what is needed to draw the picture: JFIF, colour profile and Adobe colour data.
            if (!in_array($marker, [0xE1, 0xED, 0xFE], true) && ($marker < 0xE0 || $marker > 0xEF || in_array($marker, [0xE0, 0xEE], true)
                || ($marker === 0xE2 && str_starts_with(substr($segment, 4), 'ICC_PROFILE')))) {
                $head .= $segment;
            }
            $at += $size + 2;
        }
        throw new NoteException('The picture is damaged and could not be read.');
    }

    private static function orientation(string $segment): int
    {
        if (substr($segment, 4, 6) !== "Exif\0\0") {
            return 0;
        }
        $t = substr($segment, 10);
        [$s, $l] = str_starts_with($t, 'II') ? ['v', 'V'] : ['n', 'N'];
        $ifd = strlen($t) >= 8 ? unpack($l, $t, 4)[1] : PHP_INT_MAX;
        if ($ifd + 2 > strlen($t)) {
            return 0;
        }
        for ($i = 0, $n = unpack($s, $t, $ifd)[1]; $i < $n; $i++) {
            $e = $ifd + 2 + $i * 12;
            if ($e + 12 > strlen($t)) {
                break;
            }
            if (unpack($s, $t, $e)[1] === 0x0112) {
                $o = unpack($s, $t, $e + 8)[1];
                return $o <= 8 ? $o : 0;
            }
        }
        return 0;
    }

    private static function png(string $d): string
    {
        $out = substr($d, 0, 8);
        for ($at = 8; $at + 12 <= strlen($d); $at += $size + 12) {
            $size = unpack('N', $d, $at)[1];
            $type = substr($d, $at + 4, 4);
            if ($at + 12 + $size > strlen($d)) {
                break;
            }
            if (!in_array($type, ['eXIf', 'tEXt', 'zTXt', 'iTXt', 'tIME'], true)) {
                $out .= substr($d, $at, $size + 12);
            }
            if ($type === 'IEND') {
                return $out;
            }
        }
        throw new NoteException('The picture is damaged and could not be read.');
    }

    private static function webp(string $d): string
    {
        $out = '';
        for ($at = 12; $at + 8 <= strlen($d); $at += 8 + $size + $size % 2) {
            $type = substr($d, $at, 4);
            $size = unpack('V', $d, $at + 4)[1];
            if ($at + 8 + $size > strlen($d)) {
                throw new NoteException('The picture is damaged and could not be read.');
            }
            $chunk = str_pad(substr($d, $at, 8 + $size), 8 + $size + $size % 2, "\0");
            if ($type === 'VP8X') {
                $chunk[8] = chr(ord($chunk[8]) & ~0x0C); // no longer has EXIF or XMP
            }
            if ($type !== 'EXIF' && $type !== 'XMP ') {
                $out .= $chunk;
            }
        }
        return 'RIFF' . pack('V', strlen($out) + 4) . 'WEBP' . $out;
    }
}
