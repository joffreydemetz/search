<?php

declare(strict_types=1);

namespace JDZ\Search\Tests;

use JDZ\Database\Contract\DatabaseInterface;
use JDZ\Database\Exception\DatabaseException;
use JDZ\Database\Exception\ExecutionFailureException;
use JDZ\Database\Pdo\PdoSqliteDatabase;
use JDZ\Database\Query\SelectQuery;
use JDZ\Search\Exception\SearchException;
use JDZ\Search\Repository\SearchRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class SearchRepositoryTest extends TestCase
{
    private DatabaseInterface $database;

    /** @var string[] the verb of each query the racing database executes */
    private array $executed = [];

    protected function setUp(): void
    {
        $this->database = new PdoSqliteDatabase(['dbname' => ':memory:', 'tblprefix' => 'x_']);
        $this->statement(
            'CREATE TABLE x_search (component VARCHAR(50) NOT NULL, term VARCHAR(255) NOT NULL,'
            . ' hits INT NOT NULL DEFAULT 1, PRIMARY KEY (component, term))',
        );
    }

    private function statement(string $sql): void
    {
        $this->database->setQuery($sql);
        $this->database->execute();
    }

    /** @return array<int, array{string, string, int}> */
    private function rows(): array
    {
        $this->database->setQuery((new SelectQuery())->select('component, term, hits')->from('#__search')->order('component, term'));

        return array_map(
            fn(\stdClass $row) => [$row->component, $row->term, (int) $row->hits],
            $this->database->loadObjectList(),
        );
    }

    private function save(string $component, string $term, ?DatabaseInterface $database = null): void
    {
        (new SearchRepository())->setDbo($database ?? $this->database)->setComponent($component)->setTerm($term)->save();
    }

    public function testANewTermIsInsertedThenItsHitsAreCounted(): void
    {
        $this->save('pages', "l'eau");
        $this->assertSame([['pages', "l'eau", 1]], $this->rows());

        $this->save('pages', "l'eau");
        $this->save('pages', "l'eau");
        $this->save('blog', "l'eau");
        $this->save('pages', 'eau');
        $this->assertSame([['blog', "l'eau", 1], ['pages', 'eau', 1], ['pages', "l'eau", 3]], $this->rows());
    }

    /** 1.1.0: the lookup read the component itself, so a component '' or '0' read as "no row" */
    public function testAComponentNamedZeroOrNothingIsCounted(): void
    {
        foreach (['', '0', '', '0'] as $component) {
            $this->save($component, '0');
        }

        $this->assertSame([['', '0', 2], ['0', '0', 2]], $this->rows());
    }

    public static function terms(): array
    {
        return [
            'an empty term' => ['', ''],
            'as long as the column' => [str_repeat("\u{e9}", 255), str_repeat("\u{e9}", 255)],
            'cut to the column, in characters' => [str_repeat("\u{e9}", 300), str_repeat("\u{e9}", 255)],
            'not valid UTF-8' => ["caf\xe9", 'caf?'],
        ];
    }

    /** what a visitor types never makes the log fail */
    #[DataProvider('terms')]
    public function testATermIsMadeToFitTheColumn(string $term, string $stored): void
    {
        $this->save('pages', $term);
        $this->save('pages', $term);

        $this->assertSame([['pages', $stored, 2]], $this->rows());
    }

    /** save() returned false, without saying why */
    public function testAFailureOfTheDatabaseIsLetThrough(): void
    {
        $this->statement('DROP TABLE x_search');

        $this->expectException(DatabaseException::class);
        $this->save('pages', 'foo');
    }

    /** @param list<int> $affected the rows each UPDATE changes */
    private function racingDatabase(array $affected, DatabaseException $insertFailure): DatabaseInterface
    {
        $current = '';
        $database = $this->createStub(DatabaseInterface::class);
        $database->method('setQuery')->willReturnCallback(function ($query) use (&$current) {
            $current = (string) $query;
            return $query;
        });
        $database->method('execute')->willReturnCallback(function () use (&$current, $insertFailure) {
            $this->executed[] = strtok($current, ' ');
            return str_starts_with($current, 'INSERT') ? throw $insertFailure : true;
        });
        $database->method('getAffectedRows')->willReturnCallback(function () use (&$affected) {
            return array_shift($affected);
        });

        return $database;
    }

    public function testATermInsertedByAnotherVisitorMeanwhileIsCounted(): void
    {
        $this->save('pages', 'foo', $this->racingDatabase([0, 1], new ExecutionFailureException('duplicate')));

        $this->assertSame(['UPDATE', 'INSERT', 'UPDATE'], $this->executed);
    }

    public function testAnInsertThatFailsForAnotherReasonIsLetThrough(): void
    {
        $failure = new ExecutionFailureException('read only');

        $this->expectExceptionObject($failure);
        $this->save('pages', 'foo', $this->racingDatabase([0, 0], $failure));
    }

    public static function incomplete(): array
    {
        return [
            'no database' => [['component', 'term']],
            'no component' => [['dbo', 'term']],
            'no term' => [['dbo', 'component']],
        ];
    }

    /** it was an Error: an uninitialized property */
    #[DataProvider('incomplete')]
    public function testSaveWithoutASettingThrows(array $given): void
    {
        $repository = new SearchRepository();
        if (in_array('dbo', $given, true)) {
            $repository->setDbo($this->database);
        }
        if (in_array('component', $given, true)) {
            $repository->setComponent('pages');
        }
        if (in_array('term', $given, true)) {
            $repository->setTerm('foo');
        }

        $this->expectException(SearchException::class);
        $repository->save();
    }
}
