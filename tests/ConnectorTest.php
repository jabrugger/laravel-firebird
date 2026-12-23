<?php

namespace Benson\LaravelFirebird\Tests;

use Benson\LaravelFirebird\FirebirdConnector;
use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;

class ConnectorTest extends TestCase
{
    #[Test]
    public function it_builds_a_local_database_dsn()
    {
        $dsn = $this->dsn([
            'database' => 'C:\Data\db\sofia.fdb',
        ]);

        $this->assertSame('firebird:dbname=C:\Data\db\sofia.fdb;charset=UTF8', $dsn);
    }

    #[Test]
    public function it_builds_a_remote_database_dsn_with_optional_segments()
    {
        $dsn = $this->dsn([
            'host' => '127.0.0.1',
            'port' => '3050',
            'database' => '/var/lib/firebird/data/database.fdb',
            'charset' => 'WIN1252',
            'role' => 'RDB$ADMIN',
            'dialect' => '3',
        ]);

        $this->assertSame(
            'firebird:dbname=127.0.0.1/3050:/var/lib/firebird/data/database.fdb;charset=WIN1252;role=RDB$ADMIN;dialect=3',
            $dsn
        );
    }

    #[Test]
    public function it_requires_a_database_path()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Firebird connection requires a database path.');

        $this->dsn([]);
    }

    #[Test]
    public function it_rejects_dsn_options_that_would_inject_extra_parameters()
    {
        foreach (['database', 'host', 'port', 'charset', 'role', 'dialect'] as $option) {
            try {
                $this->dsn(['database' => 'database.fdb', $option => "x;role=RDB\$ADMIN"]);
                $this->fail("The [{$option}] option accepted a ';'.");
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString("[{$option}]", $exception->getMessage());
            }
        }

        $this->expectException(InvalidArgumentException::class);

        $this->dsn(['database' => "database.fdb\nrole=RDB\$ADMIN"]);
    }

    #[Test]
    public function it_keeps_natural_result_column_case_by_default()
    {
        $this->assertSame(PDO::CASE_NATURAL, $this->columnCaseFor([]));
    }

    #[Test]
    public function it_applies_the_configured_result_column_case()
    {
        $this->assertSame(PDO::CASE_NATURAL, $this->columnCaseFor(['column_case' => 'natural']));
        $this->assertSame(PDO::CASE_LOWER, $this->columnCaseFor(['column_case' => 'lower']));
        $this->assertSame(PDO::CASE_UPPER, $this->columnCaseFor(['column_case' => 'upper']));
    }

    #[Test]
    public function it_falls_back_to_natural_case_for_unknown_values()
    {
        $this->assertSame(PDO::CASE_NATURAL, $this->columnCaseFor(['column_case' => 'unknown']));
    }

    #[Test]
    public function it_binds_int128_to_varchar_on_firebird_4_and_later()
    {
        $this->assertSame(
            ['set bind of int128 to varchar(50)'],
            $this->connectWith([], 'WI-V5.0.3.1683 Firebird 5.0')->statements
        );
        $this->assertSame(
            ['set bind of int128 to varchar(50)'],
            $this->connectWith([], 'LI-V4.0.5.3140 Firebird 4.0')->statements
        );
    }

    #[Test]
    public function it_does_not_bind_int128_on_firebird_3_or_in_dialect_1()
    {
        $this->assertSame([], $this->connectWith([], 'WI-V3.0.12.33787 Firebird 3.0')->statements);
        $this->assertSame([], $this->connectWith(['dialect' => '1'], 'WI-V5.0.3.1683 Firebird 5.0')->statements);
    }

    #[Test]
    public function it_binds_int128_using_the_configured_server_version_without_asking_the_server()
    {
        $fake = $this->connectWith(['server_version' => '5.0.3'], 'unreadable');

        $this->assertSame(['set bind of int128 to varchar(50)'], $fake->statements);
        $this->assertSame(0, $fake->versionReads);
    }

    #[Test]
    public function it_lets_bind_int128_be_disabled_or_changed()
    {
        foreach ([false, 'false', 'off', ''] as $value) {
            $this->assertSame([], $this->connectWith(['bind_int128' => $value], 'WI-V5.0.3.1683 Firebird 5.0')->statements);
        }

        $this->assertSame(
            ['set bind of int128 to double precision'],
            $this->connectWith(['bind_int128' => 'Double Precision'], 'WI-V5.0.3.1683 Firebird 5.0')->statements
        );
        $this->assertSame(
            ['set bind of int128 to legacy'],
            $this->connectWith(['bind_int128' => 'legacy'], 'WI-V5.0.3.1683 Firebird 5.0')->statements
        );
    }

    #[Test]
    public function it_rejects_an_unsupported_bind_int128_value()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('[bind_int128]');

        $this->connectWith(['bind_int128' => 'varchar(5); drop table x'], 'WI-V5.0.3.1683 Firebird 5.0');
    }

    #[Test]
    public function it_keeps_connecting_when_the_server_rejects_the_int128_bind()
    {
        $fake = $this->connectWith([], 'WI-V5.0.3.1683 Firebird 5.0', failing: true);

        $this->assertSame(['set bind of int128 to varchar(50)'], $fake->statements);
    }

    private function columnCaseFor(array $config): int
    {
        return $this->connectWith($config, '')->attributes[PDO::ATTR_CASE];
    }

    private function connectWith(array $config, string $serverVersion, bool $failing = false): object
    {
        $connection = new class($serverVersion, $failing)
        {
            public array $attributes = [];

            public array $statements = [];

            public int $versionReads = 0;

            public function __construct(private string $serverVersion, private bool $failing)
            {
            }

            public function setAttribute($attribute, $value)
            {
                $this->attributes[$attribute] = $value;
            }

            public function getAttribute($attribute)
            {
                $this->versionReads++;

                return $this->serverVersion;
            }

            public function exec($statement)
            {
                $this->statements[] = $statement;

                if ($this->failing) {
                    throw new \PDOException('rejected');
                }

                return 0;
            }
        };

        $connector = new class($connection) extends FirebirdConnector
        {
            public function __construct(private object $connection)
            {
            }

            public function createConnection($dsn, array $config, array $options)
            {
                return $this->connection;
            }
        };

        $connector->connect(['database' => 'database.fdb'] + $config);

        return $connection;
    }

    private function dsn(array $config): string
    {
        $method = new ReflectionMethod(FirebirdConnector::class, 'getDsn');
        $method->setAccessible(true);

        return $method->invoke(new FirebirdConnector(), $config);
    }
}
