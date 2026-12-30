# Historial de cambios / Changelog

## Sin publicar / Unreleased

### Cambios / Changed

- **Generador y trigger legados con prefijo de tabla**: en el camino legado (Firebird 2.5 o dialecto 1), el generador y el trigger de autoincremento ahora se nombran con la tabla prefijada (`app1_users_id_gen` y `app1_users_id_bi`), así dos prefijos en una misma base ya no comparten el generador ni chocan al crear el trigger. Las tablas nuevas con prefijo cambian el nombre de su generador: el SQL crudo que use `gen_id(users_id_gen, 1)` debe pasar al nombre prefijado. Sin prefijo, los nombres no cambian. / **Legacy generator and trigger include the table prefix**: on the legacy path (Firebird 2.5 or dialect 1), the auto-increment generator and trigger are now named after the prefixed table (`app1_users_id_gen` and `app1_users_id_bi`), so two prefixes in one database no longer share the generator or collide creating the trigger. New prefixed tables get a renamed generator: raw SQL using `gen_id(users_id_gen, 1)` must switch to the prefixed name. Without a prefix, names are unchanged.

## v4.0.12 — 2026-12-23

### Correcciones / Fixes

- **`sum()` sobre `BIGINT` o `DECIMAL`/`NUMERIC` de 10 dígitos o más** fallaba con `-204 Data type unknown` en Firebird 4 y 5 (dialecto 3): el servidor devuelve la suma como `INT128` y `pdo_firebird` no la lee. Ahora, al conectar, se ejecuta `SET BIND OF INT128 TO VARCHAR(50)`, que entrega el valor exacto como texto (`'4.50'`, `'7'`). Esas consultas fallaban siempre, así que no cambia nada de lo que andaba; la opción nueva `bind_int128` permite elegir otro destino (`legacy`, `native`, `bigint`, `double precision`) o desactivarlo con `false`. No se ejecuta en Firebird 3 ni en dialecto 1. / **`sum()` over a `BIGINT` or a `DECIMAL`/`NUMERIC` of 10 digits or more** failed with `-204 Data type unknown` on Firebird 4 and 5 (dialect 3): the server returns the sum as `INT128`, which `pdo_firebird` cannot read. On connect the driver now runs `SET BIND OF INT128 TO VARCHAR(50)`, which delivers the exact value as text (`'4.50'`, `'7'`). Those queries always failed, so nothing that worked changes; the new `bind_int128` option picks another target (`legacy`, `native`, `bigint`, `double precision`) or turns it off with `false`. It is not run on Firebird 3 or in dialect 1.

### Documentación / Documentation

- Limitaciones documentadas tras un barrido de los métodos que el driver hereda de Laravel: `avg()` en dialecto 1 devuelve el promedio truncado, `->first()`/`->after()` y `useIndex()` se ignoran sin avisar. Los dos primeros quedan para la 4.1 porque cambian resultados o el orden de las columnas. / Limitations documented after a sweep of the methods the driver inherits from Laravel: `avg()` in dialect 1 returns a truncated average, and `->first()`/`->after()` and `useIndex()` are silently ignored. The first two wait for 4.1 because fixing them changes results or column order.

### Pruebas / Validation

- Pruebas nuevas: `Int128SumTest` (en vivo, Firebird 4+ dialecto 3) y seis en `ConnectorTest` para la opción `bind_int128`. / New tests: `Int128SumTest` (live, Firebird 4+ dialect 3) and six in `ConnectorTest` for the `bind_int128` option.

## v4.0.11 — 2026-12-10

Correcciones surgidas de una revisión externa del código; cada una se reprodujo contra Firebird 5 (dialectos 1 y 3) antes de corregirla y tiene su prueba de regresión. / Fixes from an external code review; each was reproduced against Firebird 5 (dialects 1 and 3) before being fixed and has a regression test.

### Correcciones / Fixes

- **`delete()` y `update()` con `limit()`**: el driver descartaba `orderBy()`, `limit()` y `offset()`, así que `orderBy('id')->limit(100)->delete()` borraba **todas** las filas que cumplían el `where`. Ahora se emite `ORDER BY ... ROWS n` (también con `join()`). Afecta a `updateOrInsert()`, que Laravel implementa con `limit(1)->update()`: si varias filas coinciden, ahora se actualiza una sola, como en los demás motores. / **`delete()` and `update()` with `limit()`**: the driver dropped `orderBy()`, `limit()` and `offset()`, so `orderBy('id')->limit(100)->delete()` deleted **every** matching row. It now emits `ORDER BY ... ROWS n` (with `join()` too). This also affects `updateOrInsert()`, which Laravel builds on `limit(1)->update()`: when several rows match, only one is updated, as on other databases.
- **Operadores bit a bit** (`where('flags', '&', 4)`, `having()` con `&`, `|`, `^`, `<<`, `>>`, `&~`): fallaban por sintaxis; ahora usan `BIN_AND`, `BIN_OR`, `BIN_XOR`, `BIN_SHL` y `BIN_SHR`. / **Bitwise operators** failed with a syntax error; they now use Firebird's `BIN_*` functions.
- **`whereRowValues()`** con `=` o `<>`: fallaba por sintaxis (Firebird no tiene constructores de fila); ahora se compara columna por columna. Con `<`, `>`, `<=` o `>=` lanza una excepción clara. / **`whereRowValues()`** with `=` or `<>` is expanded column by column; ordering operators throw a clear exception.
- **Alias ya entrecomillado** en dialecto 3 (`select('name as "DisplayName"')`): la columna se llamaba `"DisplayName"`, con las comillas incluidas. / **An already quoted alias** in dialect 3 was quoted again.
- **`exists()` con `offset()` y `orderBy()` sobre un alias del `select`** fallaba con `-206` (regresión de la v4.0.10): el orden ya no se lleva a la tabla derivada, porque no cambia el resultado. / **`exists()` with `offset()` and an `orderBy()` on a select alias** failed with `-206` (regression in v4.0.10).
- **`truncate()`**: un procedimiento almacenado con el mismo nombre que el trigger de la tabla hacía que un generador compartido con ese procedimiento se reiniciara. / **`truncate()`**: a stored procedure sharing the table trigger's name made a generator it shares be rewound.

### Mejoras menores / Minor improvements

- `insertOrIgnore()` por lote compila el SQL una vez por forma de fila, como `insert()`. / Batch `insertOrIgnore()` compiles its SQL once per row shape.
- Las consultas al catálogo de generadores y columnas de identidad comparan sin `trim()`. / Catalog lookups no longer wrap the column in `trim()`.
- `composer.json` sugiere `ext-pdo_firebird`; el paquete distribuido ya no incluye `tests/`, `.github/`, `docker-compose.yml` ni `phpunit.xml.dist`. / `ext-pdo_firebird` is suggested; tests and CI files are left out of the distributed package.

### Pruebas / Validation

- Pruebas nuevas: `MutationAndOperatorTest` y `TruncateSharedGeneratorTest`. / New test classes listed above.
- PHP 8.5.0, Laravel 13.42.0, Firebird 5.0.3: dialecto 3, 314 pruebas y 836 aserciones aprobadas (4 omitidas); dialecto 1, 314 pruebas, 822 aserciones y 8 omitidas, sin fallas. / Dialect 3: 314 tests and 836 assertions passing (4 skipped); dialect 1: 314 tests, 822 assertions and 8 skipped, with no failures.

## v4.0.10 — 2026-12-02

### Correcciones / Fixes

- **`exists()` con `join()` y `limit()`/`offset()`** (regresión de la v4.0.9): sin un `select()` explícito fallaba con `column id was specified multiple times for derived table`. Dentro de la tabla derivada ahora se proyecta una constante, conservando el límite, el desplazamiento y el orden, y no se envían los parámetros de la proyección. / **`exists()` with `join()` and `limit()`/`offset()`** (regression in v4.0.9): without an explicit `select()` it failed with a duplicate-column error in the derived table; the derived table now projects a constant. [Upstream PR #22](https://github.com/bensonsbc/laravel-firebird/pull/22).
- **`->change()` sobre columnas `text`**: volverla *nullable* (o cualquier cambio sin cambio de tipo) fallaba con `-607 Changing datatype is not supported for BLOB`, porque la introspección informa `blob` y la gramática escribe `BLOB SUB_TYPE TEXT`. La comparación de tipos ahora trata esos nombres (y `double` / `DOUBLE PRECISION`) como el mismo tipo. / **`->change()` on `text` columns** failed with `-607` because `blob` and `BLOB SUB_TYPE TEXT` were compared as different types. [Upstream PR #21](https://github.com/bensonsbc/laravel-firebird/pull/21).
- **`whereTime()` en dialecto 1** acepta valores ISO 8601 con zona horaria (`2026-11-16T10:30:45Z`, `...+03:00`). / **Dialect 1 `whereTime()`** accepts ISO 8601 values with a zone suffix. [Upstream PR #21](https://github.com/bensonsbc/laravel-firebird/pull/21).
- **Conflictos de concurrencia**: también se reintenta `read conflicts with concurrent update`. / **Concurrency conflicts**: `read conflicts with concurrent update` is retried too. [Upstream PR #23](https://github.com/bensonsbc/laravel-firebird/pull/23).

### Pruebas / Validation

- Pruebas nuevas en `ExistsLimitTest` (join sin `select()`, parámetros de la proyección), `SchemaEdgeCasesTest` (`change()` de columnas `text` y `double`), `DialectOneDateTimeTest` (ISO 8601) y `TransactionFailureTest`. / New tests for each fix.
- PHP 8.5.0, Laravel 13.42.0, Firebird 5.0.3: dialecto 3, 300 pruebas y 788 aserciones aprobadas (4 omitidas); dialecto 1, 300 pruebas, 775 aserciones y 7 omitidas, sin fallas. / Dialect 3: 300 tests and 788 assertions passing (4 skipped); dialect 1: 300 tests, 775 assertions and 7 skipped, with no failures.

## v4.0.9 — 2026-12-01

Correcciones surgidas de una revisión externa del código; cada una se reprodujo contra un Firebird real antes de corregirla y tiene su prueba de regresión. Ninguna obliga a cambiar código que hoy funciona. / Fixes from an external code review; each was reproduced against a real Firebird server before being fixed and has a regression test. None of them requires changing code that works today.

### Correcciones / Fixes

- **`insert()` por lote**: una fila ya no reutiliza la sentencia de otra cuando sus valores necesitan otro SQL. Con `DB::raw("'A'")` y `DB::raw("'B'")` en el mismo lote se grababa `'A'` en todas las filas, sin error. / **Batch `insert()`**: a row no longer reuses another row's statement when its values need different SQL; mixed `DB::raw()` values were silently stored as the first row's value. [Upstream PR #19](https://github.com/bensonsbc/laravel-firebird/pull/19).
- **Prefijo de tablas (`prefix`)**: `upsert()`, `insertOrIgnoreUsing()`, `dropIfExists()`, `truncate()`, `dropAllTables()`/`dropAllViews()` y el cambio de nulabilidad en servidores anteriores a Firebird 3 aplican el prefijo una sola vez. / **Table prefix**: these operations now apply the prefix exactly once. [Upstream PR #20](https://github.com/bensonsbc/laravel-firebird/pull/20).
- **Esquema / Schema** ([Upstream PR #21](https://github.com/bensonsbc/laravel-firebird/pull/21)):
  - con `quote_identifiers => false` y sin `uppercase_identifiers`, las búsquedas en el catálogo van en mayúsculas (antes `hasTable()` nunca encontraba la tabla); / with unquoted identifiers, catalog lookups are uppercased;
  - `hasTable()` y `dropIfExists()` ven las tablas temporales globales (`temporary()`); `hasTable()` ya no usa `select exists(...)`, que Firebird 2.5 no acepta; / `hasTable()` and `dropIfExists()` see global temporary tables, and `hasTable()` no longer needs a boolean select;
  - `->change()` a `timestamp()->useCurrent()` funciona; a `enum()` lanza una excepción clara en lugar de SQL inválido; / `->change()` to `useCurrent()` works; to `enum()` it throws a clear exception instead of invalid SQL;
  - `Schema::getColumns()` informa como `decimal`/`numeric` los `DECIMAL(10,0)` y los que Firebird 4+ guarda como INT128, y como no nulas las columnas de un dominio `NOT NULL`. / `getColumns()` reports zero-scale and INT128-backed decimals as such, and columns of a `NOT NULL` domain as not nullable.
- **Dialecto 1 / Dialect 1** ([Upstream PR #21](https://github.com/bensonsbc/laravel-firebird/pull/21)): sin tipos `WITH TIME ZONE`; alias de agregados sin comillas; `whereTime()` con un texto de fecha y hora; segundos truncados en vez de redondeados; `whereDate()`/`whereTime()` con `DB::raw()`. / no time-zone types; unquoted aggregate alias; `whereTime()` with a date-time string; truncated seconds; expressions in `whereDate()`/`whereTime()`.
- **`exists()`** respeta `limit()` y `offset()` (`offset(10)->exists()` sobre tres filas devolvía `true`). / **`exists()`** honors `limit()` and `offset()`. [Upstream PR #22](https://github.com/bensonsbc/laravel-firebird/pull/22).
- **Transacciones / Transactions** ([Upstream PR #23](https://github.com/bensonsbc/laravel-firebird/pull/23)): si falla el rollback de un *savepoint*, la transacción externa sigue activa; una conexión perdida en el rollback pasa por el manejo de Laravel; restaurar el autocommit tras un error ya no tapa el error original; si falla el inicio de una transacción, el autocommit vuelve; los conflictos de actualización y de bloqueo de Firebird cuentan como errores de concurrencia y `DB::transaction($fn, $intentos)` los reintenta aunque llegue `SQLSTATE[HY000]`. / a failed savepoint rollback keeps the outer transaction; lost connections go through Laravel's handling; restoring autocommit never hides the original error; a failed begin restores autocommit; Firebird update conflicts and lock errors are retried by `DB::transaction($fn, $attempts)`.

### Para la 4.1 / For 4.1

Lo que la misma revisión encontró y cambiaría código que hoy funciona quedó registrado en el [hito 4.1](https://github.com/jabrugger/laravel-firebird/milestone/1) ([#9](https://github.com/jabrugger/laravel-firebird/issues/9) identificadores en modo legado, [#10](https://github.com/jabrugger/laravel-firebird/issues/10) `insertOrIgnoreUsing()` por posición, [#11](https://github.com/jabrugger/laravel-firebird/issues/11) `change()` sin `default`, [#12](https://github.com/jabrugger/laravel-firebird/issues/12) `PDO::ATTR_CASE` y `column_case`) y en `docs/decisiones-de-diseno.md`. / Findings that would change working code are tracked in the 4.1 milestone (#9–#12) and the design-decisions document.

### Pruebas / Validation

- Pruebas nuevas: `BatchInsertTest`, `TablePrefixTest`, `SchemaEdgeCasesTest`, `DialectOneDateTimeTest`, `ExistsLimitTest`, `TransactionFailureTest`, `ConcurrencyConflictTest` y una de `dropAllTables()` con prefijo; también se estabilizó `it_can_filter_where_time`, que fallaba cerca del cambio de segundo. / New test classes listed above, plus a prefixed `dropAllTables()` test; `it_can_filter_where_time` was stabilized.
- PHP 8.5.0, Laravel 13.42.0, Firebird 5.0.3: dialecto 3, 297 pruebas y 779 aserciones aprobadas (4 omitidas); dialecto 1, 297 pruebas, 764 aserciones y 7 omitidas, sin fallas. / Dialect 3: 297 tests and 779 assertions passing (4 skipped); dialect 1: 297 tests, 764 assertions and 7 skipped, with no failures.
- CI de GitHub: 19/19 trabajos (PHP 8.3 a 8.5, Firebird 3, 4 y 5, Laravel 12 y 13). / GitHub CI: 19/19 jobs.

## v4.0.8 — 2026-11-20

### Correcciones / Fixes

- `upsert()` con muchas filas ya no falla: el origen del `MERGE` tiene un `SELECT` por fila y Firebird limita una sentencia a 256 contextos, así que desde unas 250 filas fallaba con `-902 Too many Contexts`. Ahora las filas se parten en lotes de hasta 200 filas y 30.000 parámetros, dentro de una transacción; una llamada que cabe en una sola sentencia no cambia. / `upsert()` with many rows no longer fails: the `MERGE` source has one `SELECT` per row and Firebird limits a statement to 256 contexts, so from about 250 rows it failed with `-902 Too many Contexts`. Rows are now split into chunks of up to 200 rows and 30,000 parameters inside one transaction; a call that fits in one statement is unchanged. [Upstream PR #18](https://github.com/bensonsbc/laravel-firebird/pull/18).

### Documentación / Documentation

- Se agregan a `docs/decisiones-de-diseno.md` los riesgos y decisiones de `function_identifiers`, la detección de versión, el costo de `insert()` por lote y el límite de `upsert()`. / `docs/decisiones-de-diseno.md` now covers `function_identifiers`, version detection, the per-row `insert()` cost and the `upsert()` limit.

### Pruebas / Validation

- Una prueba nueva (`it_upserts_more_rows_than_a_single_merge_statement_can_hold`); falla sin la corrección. / One new test; it fails without the fix.
- PHP 8.5.0, Laravel 13.42.0, Firebird 5.0.3: dialecto 3, 269 pruebas y 725 aserciones aprobadas (1 omitida); dialecto 1, 269 pruebas, 708 aserciones y 6 omitidas, sin fallas. / Dialect 3: 269 tests and 725 assertions passing (1 skipped); dialect 1: 269 tests, 708 assertions and 6 skipped, with no failures.

## v4.0.7 — 2026-11-17

### Correcciones / Fixes

- En dialecto 3, `insert()`, `update()`, `where()`, `whereBetween()` y `upsert()` aceptan un `DateTimeInterface` (por ejemplo `now()`) contra una columna `DATE`; antes fallaban con -303 porque Laravel envía la fecha como texto con hora. Ahora el parámetro se declara `TIMESTAMP` y Firebird descarta la hora al guardarlo en la `DATE`. Un `where('columna_date', $carbon)` con hora compara contra la medianoche guardada, así que no coincide; para comparar por día se usa `whereDate()`. Dialecto 1 no cambia. / In dialect 3, `insert()`, `update()`, `where()`, `whereBetween()` and `upsert()` accept a `DateTimeInterface` (for example `now()`) against a `DATE` column; they used to fail with -303 because Laravel sends the date as a string with a time. The parameter is now declared as `TIMESTAMP` and Firebird drops the time when storing it in the `DATE`. A `where('date_column', $carbon)` with a time compares against the stored midnight, so it does not match; use `whereDate()` to compare by day. Dialect 1 is unchanged. [Upstream PR #17](https://github.com/bensonsbc/laravel-firebird/pull/17).

### Pruebas / Validation

- Una prueba nueva (`it_writes_and_compares_datetime_objects_against_a_date_column`); falla sin la corrección. / One new test; it fails without the fix.
- PHP 8.5.0, Laravel 13.42.0, Firebird 5.0.3: dialecto 3, 266 pruebas y 712 aserciones aprobadas (1 omitida); dialecto 1, 266 pruebas, 695 aserciones y 6 omitidas, sin fallas. / Dialect 3: 266 tests and 712 assertions passing (1 skipped); dialect 1: 266 tests, 695 assertions and 6 skipped, with no failures.

## v4.0.6 — 2026-11-16

### Correcciones / Fixes

- En dialecto 1, `avg()` con `distinct()` conserva el `distinct` en lugar de devolver el promedio simple. / In dialect 1, `avg()` with `distinct()` keeps the `distinct` instead of returning the plain average. [Upstream PR #13](https://github.com/bensonsbc/laravel-firebird/pull/13).
- En dialecto 1, `whereDate()` con un texto de fecha y hora (`2026-11-16 10:30:00`) compara sólo la fecha; antes nunca coincidía. / In dialect 1, `whereDate()` with a date-time string compares only the date; it used to never match. [Upstream PR #14](https://github.com/bensonsbc/laravel-firebird/pull/14).
- `Schema::getViews()` lee vistas con definiciones de más de 8.191 caracteres; antes fallaba con -802 por la conversión a `varchar(8191)`. / `Schema::getViews()` reads view definitions longer than 8191 characters; it used to fail with -802 because of the cast to `varchar(8191)`. [Upstream PR #15](https://github.com/bensonsbc/laravel-firebird/pull/15).
- `Schema::getColumns()` informa las columnas `COMPUTED BY` con `generation` virtual y su expresión; antes devolvía siempre `null`. / `Schema::getColumns()` reports `COMPUTED BY` columns with a virtual `generation` and their expression; it used to always return `null`. [Upstream PR #16](https://github.com/bensonsbc/laravel-firebird/pull/16).

### Pruebas / Validation

- Cuatro pruebas nuevas, una por corrección (la de `whereDate()` sólo corre en dialecto 1). / Four new tests, one per fix (the `whereDate()` one only runs in dialect 1).
- PHP 8.5.0, Laravel 13.42.0, Firebird 5.0.3: dialecto 3, 265 pruebas y 709 aserciones aprobadas (1 omitida); dialecto 1, 265 pruebas, 692 aserciones y 6 omitidas, sin fallas. / Dialect 3: 265 tests and 709 assertions passing (1 skipped); dialect 1: 265 tests, 692 assertions and 6 skipped, with no failures.

## v4.0.5 — 2026-11-16

### Correcciones / Fixes

- `dropAllTables()` borra las claves foráneas por su nombre real en el catálogo. Antes generaba `DROP CONSTRAINT "nombre_en_minúsculas"` y Firebird lo rechazaba (-607) con restricciones creadas sin comillas (guardadas en mayúsculas) o con mayúsculas y minúsculas mezcladas. / `dropAllTables()` drops foreign keys by their real catalog name. It used to generate `DROP CONSTRAINT "lowercase_name"`, which Firebird rejected (-607) for constraints created without quotes (stored uppercase) or with mixed case. [Upstream PR #12](https://github.com/bensonsbc/laravel-firebird/pull/12).
- La conexión rechaza con `InvalidArgumentException` los valores de `database`, `host`, `port`, `charset`, `role` y `dialect` que contengan `;` o caracteres de control, porque el DSN no admite escape y un `;` agregaba parámetros en silencio. / The connector rejects `database`, `host`, `port`, `charset`, `role` and `dialect` values containing `;` or control characters with an `InvalidArgumentException`: the DSN has no escaping, so a `;` silently added parameters. [Upstream PR #8](https://github.com/bensonsbc/laravel-firebird/pull/8).

### Pruebas / Validation

- Cuatro pruebas nuevas: dos del error en `commit()`, una del DSN y una de `dropAllTables()` con claves foráneas legacy. / Four new tests: two for a failing `commit()`, one for the DSN and one for `dropAllTables()` with legacy foreign keys.
- PHP 8.5.0, Laravel 13.42.0, Firebird 5.0.3: dialecto 3, 261 pruebas y 701 aserciones aprobadas; dialecto 1, 261 pruebas, 683 aserciones y 6 omitidas, sin fallas. / Dialect 3: 261 passing tests and 701 assertions; dialect 1: 261 tests, 683 assertions and 6 skipped, with no failures.
- La CI del repositorio cubre PHP 8.3 a 8.5, Firebird 3, 4 y 5, y Laravel 12 y 13 (dialecto 3). / CI covers PHP 8.3 to 8.5, Firebird 3, 4 and 5, and Laravel 12 and 13 (dialect 3).

## v4.0.4 — 2026-11-16

### Correcciones / Fixes

- Restaura autocommit antes de ejecutar los callbacks `afterCommit` y los eventos de un commit manual. Conserva los savepoints y permite que un callback abra otra transacción. / Restores autocommit before manual-commit callbacks and events, preserving savepoints and transactions started by callbacks. [Upstream PR #9](https://github.com/bensonsbc/laravel-firebird/pull/9).
- Elimina los bindings de SELECT y ORDER que `exists()` descarta en consultas sin UNION; conserva los parámetros de las unions y la consulta original. / Removes bindings for projection and ordering discarded by non-union `exists()` while retaining union parameters and the original query. [Upstream PR #10](https://github.com/bensonsbc/laravel-firebird/pull/10).
- Admite `Expression` en los valores de origen de `upsert()` sin convertir el objeto a string ni agregar bindings para SQL embebido. / Supports expressions in upsert source values without string-conversion errors or extra bindings. [Upstream PR #11](https://github.com/bensonsbc/laravel-firebird/pull/11).

### Pruebas / Validation

- Seis regresiones offline y tres pruebas de integración nuevas. / Six new offline regressions and three integration tests.
- PHP 8.5.0, Laravel 13.42.0, Firebird 5.0.3: dialecto 3, 257 pruebas y 685 aserciones aprobadas; dialecto 1, 257 pruebas, 667 aserciones y 6 omitidas, sin fallas. / Dialect 3: 257 passing tests and 685 assertions; dialect 1: 257 tests, 667 assertions and 6 skipped, with no failures.
- Firebird 3/4 y Laravel 12 no se validaron localmente para esta entrega. / Firebird 3/4 and Laravel 12 were not validated locally for this release.

### Documentación / Documentation

- Actualiza los créditos y la descripción del paquete para reflejar el mantenimiento del fork, sus correcciones y sus pruebas, conservando el reconocimiento a Benson y a los autores anteriores. / Updates credits and package metadata to describe the maintained fork, its fixes and tests, preserving attribution to Benson and earlier authors.
