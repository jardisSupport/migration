<?php

declare(strict_types=1);

namespace JardisSupport\Migration\Tests\Unit\Handler\Sql;

use JardisSupport\Migration\Data\Dialect;
use JardisSupport\Migration\Exception\InvalidMigrationFile;
use JardisSupport\Migration\Handler\Sql\SplitStatements;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Statements end at a semicolon outside of quoted text and comments, by the rules of the dialect. */
final class SplitStatementsTest extends TestCase
{
    /**
     * @return array<string, array{0: list<Dialect>, 1: string, 2: list<string>}>
     */
    public static function texts(): array
    {
        $all = Dialect::cases();
        $mysql = [Dialect::MySql];
        $postgres = [Dialect::Postgres];
        $notMysql = [Dialect::Postgres, Dialect::Sqlite];
        $notPostgres = [Dialect::MySql, Dialect::Sqlite];

        return [
            'empty text' => [$all, " \n;\n; ", []],
            'comments, literals, several statements' => [
                $all,
                "-- header; comment\nCREATE TABLE a (id INT);\nCREATE TABLE b (id INT); /* x; y */\n"
                    . "INSERT INTO a VALUES (1, 'x;y');\n",
                ['CREATE TABLE a (id INT)', 'CREATE TABLE b (id INT)', "INSERT INTO a VALUES (1, 'x;y')"],
            ],
            'last statement without semicolon' => [$all, 'A; B', ['A', 'B']],
            'minus and slash are plain text' => [$all, 'SELECT 3-1/2; B', ['SELECT 3-1/2', 'B']],
            'comment marks inside a literal' => [$all, "SELECT '-- /* # ;'; B", ["SELECT '-- /* # ;'", 'B']],
            'quote inside a comment' => [$all, "A -- it's\n; /* it's */ B", ['A', 'B']],
            'line comment at the end' => [$all, 'A; -- done;', ['A']],
            'semicolon in quoted identifiers' => [$all, 'A "x;y"; B `x;y`; C', ['A "x;y"', 'B `x;y`', 'C']],
            'doubled quote' => [$all, "A 'it''s;'; B", ["A 'it''s;'", 'B']],
            'double minus without white space is text' => [$mysql, "A 5--3; B\n--\n; C --", ['A 5--3', 'B', 'C']],
            'double minus always starts a comment' => [$notMysql, "A 5--3; B\n; C", ['A 5', 'C']],
            'hash comment' => [$mysql, "A; # it's; x\nB", ['A', 'B']],
            'hash is an operator' => [$notMysql, 'A 5 # 3; B', ['A 5 # 3', 'B']],
            'backslash escapes the quote' => [$mysql, "A 'it\\'s;', \"\\\";\"; B", ["A 'it\\'s;', \"\\\";\"", 'B']],
            'escaped backslash before the quote' => [$mysql, "A 'x\\\\'; B", ["A 'x\\\\'", 'B']],
            'backslash in an identifier is text' => [$mysql, 'A `x\\`; B', ['A `x\\`', 'B']],
            'backslash is text' => [$notMysql, "A 'x\\'; B", ["A 'x\\'", 'B']],
            'backslash escapes in an E literal' => [$postgres, "A E'it\\'s;'; B", ["A E'it\\'s;'", 'B']],
            'E at the end of a word opens no E literal' => [$postgres, "A LIKE'x\\'; B", ["A LIKE'x\\'", 'B']],
            'dollar quote' => [$postgres, "DO $$ a; 'b; -- c; $$; B", ["DO $$ a; 'b; -- c; $$", 'B']],
            'tagged dollar quote' => [$postgres, 'DO $t$ a; $$ b; $t$; B', ['DO $t$ a; $$ b; $t$', 'B']],
            'dollar quote inside a literal' => [$postgres, "A '$$'; B '$$'; C", ["A '$$'", "B '$$'", 'C']],
            'dollar in an identifier' => [$postgres, 'A x$y$z; B x$y$z', ['A x$y$z', 'B x$y$z']],
            'executable comment is a comment elsewhere' => [$notMysql, 'A /*!1 x */; /*M! y */ B', ['A', 'B']],
            'dollar is text' => [$notPostgres, 'A $$; B $$', ['A $$', 'B $$']],
        ];
    }

    /**
     * @param list<Dialect> $dialects
     * @param list<string> $expected
     */
    #[DataProvider('texts')]
    public function testSplitsByTheRulesOfTheDialect(array $dialects, string $sql, array $expected): void
    {
        foreach ($dialects as $dialect) {
            self::assertSame($expected, (new SplitStatements())($sql, $dialect, 'x.sql'), $dialect->name);
        }
    }

    /**
     * @return array<string, array{0: list<Dialect>, 1: string, 2: string}>
     */
    public static function refusedTexts(): array
    {
        $all = Dialect::cases();
        $mysql = [Dialect::MySql];

        return [
            'open comment' => [$all, "A;\n/* B;\nC;", '"/*" is never closed: /* B;'],
            'comment end shares the star' => [$all, 'A; /*/ B;', '"/*" is never closed'],
            'open single quote' => [$all, "A; B 'x; C;", "\"'\" is never closed: 'x; C;"],
            'open double quote' => [$all, 'A "x; C;', '""" is never closed'],
            'open backtick' => [$all, 'A `x; C;', '"`" is never closed'],
            'escaped closing quote' => [$mysql, "A 'x\\'; B;", "\"'\" is never closed"],
            'backslash at the end' => [$mysql, "A 'x\\", "\"'\" is never closed"],
            'open dollar quote' => [[Dialect::Postgres], 'DO $t$ a; $$; B;', '"$t$" is never closed'],
            'executable comment' => [$mysql, 'A; /*!40101 SET x = 1 */; B', 'executable comment: /*!40101 SET x = 1 */'],
            'executable comment of MariaDB' => [$mysql, 'A /*M!100100 B */;', 'executable comment: /*M!100100 B */'],
        ];
    }

    /**
     * @param list<Dialect> $dialects
     */
    #[DataProvider('refusedTexts')]
    public function testRefusesTextThatWouldBeLost(array $dialects, string $sql, string $problem): void
    {
        foreach ($dialects as $dialect) {
            try {
                (new SplitStatements())($sql, $dialect, 'x.sql');
                self::fail('not refused for ' . $dialect->name);
            } catch (InvalidMigrationFile $exception) {
                self::assertSame('x.sql', $exception->path);
                self::assertStringContainsString($problem, $exception->getMessage());
            }
        }
    }
}
