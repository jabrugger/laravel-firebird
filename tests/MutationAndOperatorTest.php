<?php

namespace Benson\LaravelFirebird\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

class MutationAndOperatorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('foo_mut_child');
        Schema::dropIfExists('foo_mut');
        Schema::create('foo_mut', function (Blueprint $table) {
            $table->integer('id');
            $table->integer('flags');
            $table->string('name', 20)->nullable();
        });
        Schema::create('foo_mut_child', function (Blueprint $table) {
            $table->integer('id');
            $table->integer('mut_id');
        });

        DB::table('foo_mut')->insert(array_map(fn ($i) => ['id' => $i, 'flags' => $i, 'name' => "n{$i}"], range(1, 5)));
        DB::table('foo_mut_child')->insert(array_map(fn ($i) => ['id' => $i, 'mut_id' => $i], range(1, 5)));
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('foo_mut_child');
        Schema::dropIfExists('foo_mut');

        parent::tearDown();
    }

    protected function wrapId(): string
    {
        return DB::getQueryGrammar()->wrap('id');
    }

    protected function ids(): array
    {
        return DB::table('foo_mut')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    #[Test]
    public function it_deletes_only_the_limited_rows()
    {
        $this->assertSame(2, DB::table('foo_mut')->orderBy('id')->limit(2)->delete());
        $this->assertSame([3, 4, 5], $this->ids());

        $this->assertSame(1, DB::table('foo_mut')->orderByDesc('id')->limit(1)->delete());
        $this->assertSame([3, 4], $this->ids());

        $this->assertSame(1, DB::table('foo_mut')->where('id', '>', 3)->limit(5)->delete());
        $this->assertSame([3], $this->ids());
    }

    #[Test]
    public function it_deletes_with_an_offset_and_a_limit()
    {
        $this->assertSame(2, DB::table('foo_mut')->orderBy('id')->offset(1)->limit(2)->delete());
        $this->assertSame([1, 4, 5], $this->ids());

        $this->assertSame(2, DB::table('foo_mut')->orderBy('id')->offset(1)->delete());
        $this->assertSame([1], $this->ids());
    }

    #[Test]
    public function it_updates_only_the_limited_rows()
    {
        $this->assertSame(2, DB::table('foo_mut')->orderByDesc('id')->limit(2)->update(['name' => 'x']));
        $this->assertSame([4, 5], DB::table('foo_mut')->where('name', 'x')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all());

        $this->assertSame(1, DB::table('foo_mut')->where('name', '<>', 'x')->orderBy('id')->offset(1)->limit(1)->update(['name' => 'y']));
        $this->assertSame([2], DB::table('foo_mut')->where('name', 'y')->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    #[Test]
    public function it_keeps_order_bindings_in_updates_and_deletes()
    {
        $this->assertSame(1, DB::table('foo_mut')->orderByRaw('case when '.$this->wrapId().' = ? then 0 else 1 end', [4])->limit(1)->update(['name' => 'x']));
        $this->assertSame('x', DB::table('foo_mut')->where('id', 4)->value('name'));

        $this->assertSame(1, DB::table('foo_mut')->orderByRaw('case when '.$this->wrapId().' = ? then 0 else 1 end', [2])->limit(1)->delete());
        $this->assertSame([1, 3, 4, 5], $this->ids());

        // Without a limit the order is harmless and every row is affected.
        $this->assertSame(4, DB::table('foo_mut')->orderByRaw('case when '.$this->wrapId().' = ? then 0 else 1 end', [1])->update(['name' => 'z']));
    }

    #[Test]
    public function it_limits_updates_and_deletes_with_joins()
    {
        $joined = fn () => DB::table('foo_mut')
            ->join('foo_mut_child', 'foo_mut_child.mut_id', '=', 'foo_mut.id')
            ->where('foo_mut_child.id', '>', 1);

        $this->assertSame(2, $joined()->orderBy('foo_mut.id')->limit(2)->update(['name' => 'x']));
        $this->assertSame([2, 3], DB::table('foo_mut')->where('name', 'x')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all());

        $this->assertSame(1, $joined()->orderByDesc('foo_mut.id')->limit(1)->delete());
        $this->assertSame([1, 2, 3, 4], $this->ids());
    }

    #[Test]
    public function it_updates_a_single_row_in_update_or_insert()
    {
        DB::table('foo_mut')->where('id', '>', 3)->update(['name' => 'same']);

        DB::table('foo_mut')->updateOrInsert(['name' => 'same'], ['flags' => 99]);

        $this->assertSame(1, DB::table('foo_mut')->where('flags', 99)->count());
    }

    #[Test]
    public function it_filters_with_bitwise_operators()
    {
        $this->assertSame(2, DB::table('foo_mut')->where('flags', '&', 4)->count());
        $this->assertSame(5, DB::table('foo_mut')->where('flags', '|', 0)->count());
        $this->assertSame(4, DB::table('foo_mut')->where('flags', '^', 1)->count());
        $this->assertSame(5, DB::table('foo_mut')->where('flags', '<<', 1)->count());
        $this->assertSame(2, DB::table('foo_mut')->where('flags', '>>', 2)->count());
        $this->assertSame(4, DB::table('foo_mut')->where('flags', '&~', 1)->count());
        $this->assertSame(3, DB::table('foo_mut')->where('flags', '&', 4)->orWhere('id', 1)->count());
    }

    #[Test]
    public function it_filters_havings_with_bitwise_operators()
    {
        $groups = DB::table('foo_mut')->select('flags')->groupBy('flags')->having('flags', '&', 1)->get();

        $this->assertCount(3, $groups);
    }

    #[Test]
    public function it_compares_row_values_for_equality()
    {
        $this->assertSame(1, DB::table('foo_mut')->whereRowValues(['id', 'flags'], '=', [2, 2])->count());
        $this->assertSame(0, DB::table('foo_mut')->whereRowValues(['id', 'flags'], '=', [2, 3])->count());
        $this->assertSame(4, DB::table('foo_mut')->whereRowValues(['id', 'flags'], '<>', [2, 2])->count());
        $this->assertSame(5, DB::table('foo_mut')->whereRowValues(['id', 'name'], '!=', [2, 'other'])->count());
    }

    #[Test]
    public function it_rejects_ordering_row_value_comparisons()
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('row value comparisons');

        DB::table('foo_mut')->whereRowValues(['id', 'flags'], '>', [2, 2])->toSql();
    }

    #[Test]
    public function it_keeps_an_alias_that_is_already_quoted()
    {
        if ((string) DB::connection()->getConfig('dialect') === '1') {
            $this->markTestSkipped('Dialect 1 has no quoted identifiers.');
        }

        $row = (array) DB::table('foo_mut')->select('name as "DisplayName"')->where('id', 1)->first();

        $this->assertSame(['DisplayName' => 'n1'], $row);
    }

    #[Test]
    public function it_checks_exists_with_an_offset_and_an_order_on_a_select_alias()
    {
        $query = fn () => DB::table('foo_mut')->selectRaw('id + 1 as next_id')->orderBy('next_id');

        $this->assertTrue($query()->offset(4)->exists());
        $this->assertFalse($query()->offset(5)->exists());
        $this->assertTrue(DB::table('foo_mut')->orderByRaw('case when '.$this->wrapId().' = ? then 0 else 1 end', [3])->offset(1)->limit(1)->exists());
        $this->assertTrue(DB::table('foo_mut')->distinct()->select('flags')->orderBy('flags')->offset(4)->exists());
        $this->assertFalse(DB::table('foo_mut')->select('id')->union(DB::table('foo_mut_child')->select('id'))->offset(5)->exists());
    }

    #[Test]
    public function it_inserts_or_ignores_rows_with_different_expressions()
    {
        DB::table('foo_mut')->delete();

        DB::table('foo_mut')->insertOrIgnore([
            ['id' => 1, 'flags' => DB::raw('10'), 'name' => 'a'],
            ['id' => 2, 'flags' => DB::raw('20'), 'name' => 'b'],
            ['id' => 3, 'flags' => 30, 'name' => 'c'],
        ]);

        $this->assertSame([10, 20, 30], DB::table('foo_mut')->orderBy('id')->pluck('flags')->map(fn ($f) => (int) $f)->all());
    }
}
