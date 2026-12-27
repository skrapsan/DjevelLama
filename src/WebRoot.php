<?php
declare(strict_types=1);

namespace DjevelLama;

/**
 * Puts back .htaccess files that got lost on the way to the server. Their names start with
 * a dot, so FTP programs and file managers often hide them and leave them behind.
 */
final class WebRoot
{
    private const PRIVATE = ['config', 'data', 'docs', 'editor', 'migrations', 'src', 'templates', 'tests', 'vendor'];

    /** @return bool false when the main file is missing and cannot be written */
    public static function repair(string $root): bool
    {
        foreach (self::PRIVATE as $dir) {
            if (is_dir("$root/$dir") && !is_file("$root/$dir/.htaccess")) {
                @file_put_contents("$root/$dir/.htaccess", "Require all denied\n");
            }
        }
        $file = "$root/.htaccess";
        $rules = (string) file_get_contents("$root/src/htaccess.txt");
        if (!is_file($file)) {
            return @file_put_contents($file, $rules, LOCK_EX) !== false;
        }
        // Early versions of the site lived in public/. Change only our own rule, since
        // the web host may have added lines of its own to the file.
        $now = (string) file_get_contents($file);
        $old = 'RewriteRule ^(.*)$ public/$1 [L]';
        if (str_contains($now, $old)) {
            preg_match_all('/^RewriteRule .*$/m', $rules, $new);
            @file_put_contents($file, str_replace($old, implode("\n", $new[0]), $now), LOCK_EX);
        }
        return true;
    }
}
