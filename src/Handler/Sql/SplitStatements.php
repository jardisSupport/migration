<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Sql;

use JardisSupport\Migration\Data\Dialect;

/**
 * Splits SQL text into statements at each `;` outside of quoted text and comments. Comments are dropped.
 *
 * Dialect rules: a backslash escapes inside quoted text and `#` starts a comment in MySQL only, dollar quotes
 * exist in PostgreSQL only. In MySQL `--` starts a comment only before white space or at the end.
 */
final class SplitStatements
{
    /**
     * @return list<string>
     */
    public function __invoke(string $sql, Dialect $dialect): array
    {
        $statements = [];
        $current = '';
        $length = strlen($sql);
        $position = 0;
        while ($position < $length) {
            $plain = strcspn($sql, '-#/\'"`$;', $position);
            $current .= substr($sql, $position, $plain);
            $position += $plain;
            if ($position === $length) {
                break;
            }

            $commentEnd = $this->commentEnd($sql, $position, $dialect);
            if ($commentEnd !== null) {
                $current .= ' ';
                $position = $commentEnd;
                continue;
            }
            if ($sql[$position] === ';') {
                $statements[] = trim($current);
                $current = '';
                $position++;
                continue;
            }
            $end = $this->quoteEnd($sql, $position, $dialect) ?? $position + 1;
            $current .= substr($sql, $position, $end - $position);
            $position = $end;
        }
        $statements[] = trim($current);

        return array_values(array_filter($statements, static fn (string $statement): bool => $statement !== ''));
    }

    /** Position after the comment that starts here, null when none does. */
    private function commentEnd(string $sql, int $start, Dialect $dialect): ?int
    {
        $two = substr($sql, $start, 2);
        if ($two === '/*') {
            return $this->after($sql, '*/', $start + 2);
        }
        $isMySql = $dialect === Dialect::MySql;
        $isDashComment = $two === '--' && (!$isMySql || ord($sql[$start + 2] ?? ' ') <= 32);
        if ($isDashComment || ($sql[$start] === '#' && $isMySql)) {
            return $this->after($sql, "\n", $start);
        }

        return null;
    }

    /** Position after the quoted text that starts here, null when none does. */
    private function quoteEnd(string $sql, int $start, Dialect $dialect): ?int
    {
        $quote = $sql[$start];
        if ($quote === '$') {
            return $dialect === Dialect::Postgres ? $this->dollarQuoteEnd($sql, $start) : null;
        }
        if ($quote !== "'" && $quote !== '"' && $quote !== '`') {
            return null;
        }
        if ($dialect !== Dialect::MySql || $quote === '`') {
            return $this->after($sql, $quote, $start + 1);
        }

        $position = $start + 1;
        $position += strcspn($sql, $quote . '\\', $position);
        while (($sql[$position] ?? '') === '\\') {
            $position += 2;
            $position += strcspn($sql, $quote . '\\', min($position, strlen($sql)));
        }

        return min($position + 1, strlen($sql));
    }

    /** A dollar inside an identifier or a parameter such as `$1` opens no quote. */
    private function dollarQuoteEnd(string $sql, int $start): ?int
    {
        $tag = '/\G(?<![A-Za-z0-9_$\x80-\xff])\$(?:[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)?\$/';
        if (preg_match($tag, $sql, $match, 0, $start) !== 1) {
            return null;
        }

        return $this->after($sql, $match[0], $start + strlen($match[0]));
    }

    private function after(string $sql, string $needle, int $offset): int
    {
        $found = strpos($sql, $needle, $offset);

        return $found === false ? strlen($sql) : $found + strlen($needle);
    }
}
