<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Handler\Sql;

use JardisSupport\Migration\Data\Dialect;
use JardisSupport\Migration\Exception\InvalidMigrationFile;

/**
 * Splits SQL text into statements at each `;` outside of quoted text and comments. Comments are dropped.
 *
 * Dialect rules: a backslash escapes inside quoted text in MySQL and inside `E'...'` in PostgreSQL. `#` starts a
 * comment in MySQL only, dollar quotes exist in PostgreSQL only. In MySQL `--` starts a comment only before white
 * space or at the end.
 *
 * Text that would be lost is refused: a quote or comment without its end, and comments that MySQL or MariaDB execute.
 */
final class SplitStatements
{
    private const E_LITERAL = '/\G(?<=[eE])(?<![A-Za-z0-9_$\x80-\xff][eE])\'/';

    /**
     * @param string $label path for messages
     * @return list<string>
     * @throws InvalidMigrationFile
     */
    public function __invoke(string $sql, Dialect $dialect, string $label): array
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

            $commentEnd = $this->commentEnd($sql, $position, $dialect, $label);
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
            $end = $this->quoteEnd($sql, $position, $dialect, $label) ?? $position + 1;
            $current .= substr($sql, $position, $end - $position);
            $position = $end;
        }
        $statements[] = trim($current);

        return array_values(array_filter($statements, static fn (string $statement): bool => $statement !== ''));
    }

    /** Position after the comment that starts here, null when none does. */
    private function commentEnd(string $sql, int $start, Dialect $dialect, string $label): ?int
    {
        $two = substr($sql, $start, 2);
        $isMySql = $dialect === Dialect::MySql;
        if ($two === '/*') {
            $end = $this->after($sql, '*/', $start, $two, $label);
            if ($isMySql && preg_match('~\G/\*M?!~', $sql, $match, 0, $start) === 1) {
                throw new InvalidMigrationFile($label, sprintf(
                    'executable comment: %s. Write its content as plain SQL or remove it.',
                    substr($sql, $start, $end - $start),
                ));
            }

            return $end;
        }
        $isDashComment = $two === '--' && (!$isMySql || ord($sql[$start + 2] ?? ' ') <= 32);
        if ($isDashComment || ($sql[$start] === '#' && $isMySql)) {
            return $start + strcspn($sql, "\n", $start);
        }

        return null;
    }

    /** Position after the quoted text that starts here, null when none does. */
    private function quoteEnd(string $sql, int $start, Dialect $dialect, string $label): ?int
    {
        $quote = $sql[$start];
        if ($quote === '$') {
            return $dialect === Dialect::Postgres ? $this->dollarQuoteEnd($sql, $start, $label) : null;
        }
        if ($quote !== "'" && $quote !== '"' && $quote !== '`') {
            return null;
        }
        $isEscaped = match ($dialect) {
            Dialect::MySql => $quote !== '`',
            Dialect::Postgres => preg_match(self::E_LITERAL, $sql, $match, 0, $start) === 1,
            Dialect::Sqlite => false,
        };
        if (!$isEscaped) {
            return $this->after($sql, $quote, $start, $quote, $label);
        }

        $position = $start + 1;
        $position += strcspn($sql, $quote . '\\', $position);
        while (($sql[$position] ?? '') === '\\') {
            $position += 2;
            $position += strcspn($sql, $quote . '\\', min($position, strlen($sql)));
        }

        return $position < strlen($sql) ? $position + 1 : throw $this->unclosed($sql, $start, $quote, $label);
    }

    /** A dollar inside an identifier or a parameter such as `$1` opens no quote. */
    private function dollarQuoteEnd(string $sql, int $start, string $label): ?int
    {
        $tag = '/\G(?<![A-Za-z0-9_$\x80-\xff])\$(?:[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)?\$/';
        if (preg_match($tag, $sql, $match, 0, $start) !== 1) {
            return null;
        }

        return $this->after($sql, $match[0], $start, $match[0], $label);
    }

    /** Position after the closing mark that belongs to the opening mark at the start. */
    private function after(string $sql, string $closing, int $start, string $opening, string $label): int
    {
        $found = strpos($sql, $closing, $start + strlen($opening));

        return $found !== false ? $found + strlen($closing) : throw $this->unclosed($sql, $start, $opening, $label);
    }

    private function unclosed(string $sql, int $start, string $opening, string $label): InvalidMigrationFile
    {
        return new InvalidMigrationFile($label, sprintf(
            '"%s" is never closed: %s. Close it, the rest of the file would be lost.',
            $opening,
            substr($sql, $start, strcspn($sql, "\n", $start)),
        ));
    }
}
