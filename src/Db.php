<?php
declare(strict_types=1);

namespace DjevelLama;

use PDO;
use PDOStatement;

/** Thin PDO wrapper. Table names are written as {table} so an install can use a prefix. */
final class Db
{
    private PDO $pdo;

    public function __construct(array $c)
    {
        $dsn = "mysql:host={$c['host']};port=" . (int) ($c['port'] ?? 3306) . ";dbname={$c['name']};charset=utf8mb4";
        $this->pdo = new PDO($dsn, $c['user'], $c['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $this->pdo->exec("SET time_zone = '+00:00', sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION'");
        $this->prefix = $c['prefix'] ?? '';
    }

    private string $prefix;

    public function run(string $sql, array $params = []): PDOStatement
    {
        $st = $this->pdo->prepare($this->sql($sql));
        $st->execute($params);
        return $st;
    }

    public function exec(string $sql): void
    {
        $this->pdo->exec($this->sql($sql));
    }

    public function all(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    public function one(string $sql, array $params = []): ?array
    {
        return $this->run($sql, $params)->fetch() ?: null;
    }

    public function value(string $sql, array $params = []): mixed
    {
        $v = $this->run($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    public function insert(string $sql, array $params = []): int
    {
        $this->run($sql, $params);
        return (int) $this->pdo->lastInsertId();
    }

    /** Rows one at a time, for tables that may not fit in memory. Finish before asking for anything else. */
    public function each(string $sql): \Generator
    {
        $this->pdo->setAttribute(\Pdo\Mysql::ATTR_USE_BUFFERED_QUERY, false);
        try {
            $st = $this->pdo->query($this->sql($sql));
            while ($row = $st->fetch()) {
                yield $row;
            }
            $st->closeCursor();
        } finally {
            unset($st);
            $this->pdo->setAttribute(\Pdo\Mysql::ATTR_USE_BUFFERED_QUERY, true);
        }
    }

    public function hasTable(string $name): bool
    {
        return $this->value('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$this->prefix . $name]) !== null;
    }

    /** Adds many rows at once, which is much faster than one at a time. @param list<list> $rows */
    public function insertAll(string $into, array $rows): void
    {
        foreach (array_chunk($rows, 200) as $some) {
            $row = '(' . implode(',', array_fill(0, count($some[0]), '?')) . ')';
            $this->run("INSERT INTO $into VALUES " . implode(',', array_fill(0, count($some), $row)), array_merge(...$some));
        }
    }

    public function transaction(callable $fn): mixed
    {
        if ($this->pdo->inTransaction()) {
            return $fn();
        }
        $this->pdo->beginTransaction();
        try {
            $r = $fn();
            $this->pdo->commit();
            return $r;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    private function sql(string $sql): string
    {
        return preg_replace('/\{(\w+)\}/', '`' . $this->prefix . '$1`', $sql);
    }
}
