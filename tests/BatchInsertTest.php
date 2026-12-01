<?php

namespace Benson\LaravelFirebird\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;

class BatchInsertTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('foo_batch');
        Schema::create('foo_batch', function (Blueprint $table) {
            $table->integer('id');
            $table->string('nota', 10)->nullable();
            $table->date('fecha')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('foo_batch');

        parent::tearDown();
    }

    #[Test]
    public function it_compiles_each_row_with_its_own_expressions()
    {
        // Rows share their keys, but each Expression is embedded in the SQL:
        // reusing the first row's statement used to store 'A' in every row.
        DB::table('foo_batch')->insert([
            ['id' => 1, 'nota' => DB::raw("'A'")],
            ['id' => 2, 'nota' => DB::raw("'B'")],
            ['id' => 3, 'nota' => 'C'],
            ['id' => 4, 'nota' => DB::raw("'D'")],
        ]);

        $this->assertSame(['A', 'B', 'C', 'D'], DB::table('foo_batch')->orderBy('id')->pluck('nota')->all());
    }

    #[Test]
    public function it_compiles_each_row_with_its_own_parameter_types()
    {
        // A NULL date compiles to a plain placeholder and a date object to a
        // typed one; the second row must not reuse the first row's SQL.
        DB::table('foo_batch')->insert([
            ['id' => 1, 'fecha' => null],
            ['id' => 2, 'fecha' => Carbon::parse('2026-11-16 15:45:10')],
        ]);

        $this->assertNull(DB::table('foo_batch')->where('id', 1)->value('fecha'));
        $this->assertStringStartsWith('2026-11-16', (string) DB::table('foo_batch')->where('id', 2)->value('fecha'));
    }
}
