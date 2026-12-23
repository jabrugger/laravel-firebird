# Decisiones de diseño y objeciones frecuentes / Design decisions and common objections

**Para quienes revisan el código (personas o herramientas de IA):** este documento reúne
los puntos que suelen señalarse como defectos y que no lo son, o que son conocidos y se
mantienen a propósito. Antes de informar uno, comprobá si está acá. Si encontrás algo que
**no** está acá y lo podés reproducir, es justo lo que interesa.

**For reviewers (people or AI tools):** this lists the points that are often reported as
defects but are not, or that are known and kept on purpose. Check here before reporting
one. Anything **not** listed here that you can reproduce is exactly what we want to hear.

Cada entrada dice cómo se verificó. Lo que no se pudo verificar se marca así. / Each entry
says how it was checked; anything unverified is marked as such.

---

## 1. Falsos positivos / Not defects

### `compileInsertGetId()` asume que la clave primaria se llama `id`
`$sequence ?: 'id'` es lo mismo que hace `PostgresGrammar` en el núcleo de Laravel. Para
otro nombre de clave se pasa `$sequence`, como en cualquier otro driver. /
It is the same `$sequence ?: 'id'` that Laravel's own `PostgresGrammar` uses; pass
`$sequence` for another key name.

### `escapeBinary()` sería código muerto
No lo es: `Illuminate\Database\Connection::escape()` lo llama para valores binarios. Es la
sobrescritura de un hook del núcleo, por eso nada dentro de `src/` lo invoca. /
`Connection::escape()` calls it for binary values; it overrides a framework hook, so
nothing inside `src/` calls it directly.

### `NULL` se tipa como `varchar(255)` en el origen de `upsert()`
Firebird convierte ese `NULL` al tipo de la columna destino sin error. Verificado con
`INTEGER`, `DECIMAL`, `DATE`, `TIMESTAMP` y `VARCHAR`, insertando y actualizando, en
dialectos 1 y 3: `QueryTest::it_upserts_null_values_into_typed_columns`. /
Firebird converts that `NULL` to the target column type. Verified for all five types, on
insert and update, in dialects 1 and 3.

### La detección de violaciones de unicidad (`isUniqueConstraintError`) es incompleta
El SQLSTATE no sirve para esto: con PHP 8.4 y 8.5 Firebird lo informa como `23000` para
todas las violaciones de integridad (clave primaria, única, foránea y `NOT NULL`), así que
no las distingue, y con PHP 8.3 (según la compilación de `pdo_firebird`) una clave primaria
duplicada llega como `HY000`. Lo único estable es el mensaje, y la expresión regular cubre
los dos textos que emite Firebird para unicidad (`violation of PRIMARY or UNIQUE KEY
constraint` y `attempt to store duplicate value`). Verificado en la CI (PHP 8.3 a 8.5,
Firebird 3, 4 y 5): clave primaria y única lanzan `UniqueConstraintViolationException`;
foránea y `NOT NULL`, no:
`QueryTest::it_classifies_only_unique_violations_as_unique_constraint_errors`. /
SQLSTATE is not usable: on PHP 8.4/8.5 it is `23000` for every integrity violation, and
on PHP 8.3 (depending on the `pdo_firebird` build) a duplicate primary key arrives as
`HY000`. Only the message is stable, and the regex covers both texts Firebird emits for a
unique violation.

### `causedByLostConnection()` distingue mayúsculas y minúsculas
Los mensajes de `fbclient` son textos fijos en inglés; no varían por idioma. Si se observa
una variante real, se agrega a la lista. No se cambia por precaución. /
`fbclient` messages are fixed English strings. If a real variant shows up it is added to
the list; it is not changed speculatively.

### `performRollBack()` pone `transactions = 0` a mano
Primero corre `parent::performRollBack()`, que maneja los savepoints. El contador sólo se
fuerza a 0 cuando se vuelve al nivel 0, también si el rollback falla, porque la transacción
externa termina igual. Si falla el rollback de un *savepoint*, la transacción externa sigue
activa y no se toca (desde la v4.0.9). Restaurar el autocommit después de un error no tapa
el error original. Verificado en `TransactionFailureTest`. /
`parent::performRollBack()` runs first. The counter is forced to 0 only when returning to
level 0, even if the rollback fails, because the outer transaction ends anyway. A failed
savepoint rollback leaves the outer transaction untouched (since v4.0.9), and restoring
autocommit after an error never hides it. Verified in `TransactionFailureTest`.

### Los enteros se envían como texto (`PARAM_STR`)
El `pdo_firebird` reescala mal los enteros enviados con `PARAM_INT` hacia columnas
`NUMERIC`/`DECIMAL` (40 se vuelve 0,40 en `DECIMAL(5,2)`). Enviarlos como texto hace que
Firebird los convierta con la escala correcta. Está documentado en `bindValues()`. /
`pdo_firebird` mis-scales integers bound as `PARAM_INT` into `NUMERIC`/`DECIMAL` columns;
binding them as strings avoids it (documented in `bindValues()`).

### Los booleanos se envían como `PARAM_INT`
Funciona con el `BOOLEAN` nativo y con la columna `CHAR` de los servidores anteriores:
`DataTypeTest` verifica el ida y vuelta en ambos. /
Works with the native `BOOLEAN` and the legacy `CHAR` column; `DataTypeTest` checks the
round trip on both.

### `whereLike()` ignora el indicador de sensibilidad a mayúsculas
Es deliberado. Firebird delega mayúsculas y acentos en el *collation* de la columna;
emularlo con `UPPER()` rompería el uso de índices e ignoraría el *collation* elegido
(ver el comentario de `whereLike()`). /
Deliberate: Firebird delegates case and accent sensitivity to the column collation, and
`UPPER()` would defeat indexes and ignore the chosen collation.

### `whereDate()` en dialecto 1 no valida un valor como `2026-13-99`
Compara año, mes y día como número (`AAAAMMDD`); un valor imposible no coincide con
ninguna fila. Es entrada inválida, no un error del driver. /
It compares year, month and day as a number; an impossible date matches nothing. That is
invalid input, not a driver defect.

### `upsert()` con `null` y `bool` en la misma columna fallaría por la unión de tipos
No se reproduce: un lote con `null` en una fila y `true` en otra, contra una columna
`BOOLEAN`, se graba bien en dialectos 1 y 3. Probado a mano en Firebird 5 (no hay una
prueba en la suite). /
Not reproduced: a batch with `null` in one row and `true` in another, against a `BOOLEAN`
column, is stored correctly in dialects 1 and 3. Checked by hand on Firebird 5.

### El orden de las columnas de un índice compuesto no está garantizado (`list()` sin `ORDER BY`)
No se reprodujo en dialectos 1 y 3: las columnas salen en el orden de definición. /
Not reproduced in dialects 1 and 3: columns come back in definition order.

### `->change()` borra el comentario de la columna si no se repite `->comment()`
Es el mismo criterio que el driver de PostgreSQL de Laravel (`compileComment()` escribe
`comment on column ... is NULL` cuando la columna se modifica sin comentario): una migración
con `->change()` describe la columna completa. /
Same as Laravel's own PostgreSQL grammar: `->change()` describes the whole column, so a
missing comment clears it.

### `->change()` ignora `charset()` y `collation()`
Firebird no acepta `CHARACTER SET` ni `COLLATE` en `ALTER TABLE ... ALTER ... TYPE` (error
`-104`, probado en Firebird 5, dialectos 1 y 3): no hay SQL que emitir. Para cambiarlos hay
que crear una columna nueva y copiar los datos. /
Firebird rejects `CHARACTER SET` and `COLLATE` in `ALTER ... TYPE` (checked on Firebird 5):
there is no statement to emit. Add a new column and copy the data instead.

### `withExists()` fallaría en dialecto 1 por usar `exists(...)` en la proyección
No se reproduce en Firebird 5: `select exists(...) as x from ...` funciona en dialectos 1 y
3. En Firebird 2.5 (sin tipo `BOOLEAN`) no está verificado; ver
[issue #4](https://github.com/jabrugger/laravel-firebird/issues/4). /
Not reproduced on Firebird 5, dialects 1 and 3. Not verified on Firebird 2.5.

### `whereDate()`/`whereTime()` con `null` en dialecto 1 comparan contra `0`
Da el mismo resultado que en dialecto 3: ninguna fila coincide. Para buscar valores nulos
está `whereNull()`. /
Same result as dialect 3: no row matches. Use `whereNull()` for nulls.

---

## 2. Conocido y mantenido a propósito / Known and kept on purpose

### `executeBeginTransactionStatement()` confirma una transacción PDO abierta antes de empezar la de Laravel
Heredado del driver original. Sólo afecta a quien abre una transacción a mano con
`$pdo->beginTransaction()` y después usa `DB::beginTransaction()` sobre el mismo PDO, que es
un uso inusual. No se cambia sin un caso reproducible: si lo tenés, abrí una incidencia con
los pasos. **No se verificó** por qué el driver original lo hace. /
Inherited from the original driver. It only affects code that opens a transaction by hand
on the same PDO and then calls `DB::beginTransaction()`. It is not changed without a
reproducible case. The original reason for it was **not verified**.

### `transaction()` copia el algoritmo de Laravel
Es un costo de mantenimiento real y conocido: la única diferencia es restaurar el
autocommit antes de disparar `committed` y los callbacks `afterCommit`. Se revisa en cada
actualización de Laravel. Se aceptan propuestas de una sobrescritura más fina que pase
`TransactionTest`. /
A real, known maintenance cost: the only difference is restoring autocommit before the
`committed` event and `afterCommit` callbacks. It is reviewed on every Laravel upgrade.
A thinner override that passes `TransactionTest` is welcome.

### Los identificadores con forma de función pasan sin comillas (`function_identifiers`)
Con `function_identifiers` en `true` (el valor por defecto), una columna como
`upper(nombre)` no se entrecomilla. Por eso un nombre de columna tomado de datos del usuario
(`orderBy($request->sort)`, por ejemplo) puede llevar una subconsulta o una función. La
expresión regular viene del driver original y rechaza comillas y `;`, pero no operadores ni
subconsultas. **Es un riesgo real y está documentado en el README**: si los nombres de
columna vienen del usuario, hay que poner `'function_identifiers' => false` (con eso se
entrecomilla siempre, como en los drivers de Laravel; las funciones se escriben con
`selectRaw()` u `orderByRaw()`), o validar los nombres contra una lista.

**Por qué no se endureció en un parche:** una subconsulta escalar legítima en una columna
(`coalesce((select max(x) from t), 0)`) y un ataque (`coalesce(senha, (select first 1 senha
from usuarios))`) tienen exactamente la misma forma, así que ninguna expresión regular bloquea
uno sin bloquear el otro. Endurecerla obligaría a quien hoy usa esas subconsultas a
reescribirlas con `selectRaw()`, y un parche (4.0.x) no le exige eso a nadie. Se hará en la
4.1, probablemente con `false` por defecto. Verificado en
`GrammarTest::it_can_quote_function_shaped_identifiers`. /
With `function_identifiers` on (the default), a column such as `upper(name)` is not quoted,
so a user-supplied column name can carry a subquery or a function. This is a real,
README-documented risk: turn the option off, or validate names against an allow-list, when
column names come from user input. **Why it was not hardened in a patch:** a legitimate scalar
subquery in a column and an attack have exactly the same shape, so no regex can block one
without the other; tightening it would force existing users to rewrite those subqueries, and
a 4.0.x patch asks nothing of anyone. It will change in 4.1, probably with the default set to
`false`.

### `detectServerVersion()` devuelve el texto crudo si no reconoce el formato
Las dos expresiones cubren lo que `pdo_firebird` informa en Firebird 3, 4 y 5 (lo ejercita
toda la CI). El último recurso devuelve el texto tal cual, y las comprobaciones de capacidad
usan `version_compare()`. Lanzar una excepción ahí haría fallar conexiones que hoy funcionan,
así que no se cambia sin un formato real que lo requiera. /
The two patterns cover what `pdo_firebird` reports on Firebird 3, 4 and 5 (the whole CI
exercises them). The last resort returns the raw string; throwing there would break
connections that work today, so it is not changed without a real format that needs it.

### `insert()` por lote ejecuta una sentencia por fila
Firebird no acepta `VALUES` de varias filas, así que cada fila es una sentencia, todas dentro
de una transacción y con el SQL compilado una sola vez mientras las filas generen el mismo
SQL (desde la v4.0.9 eso incluye los `DB::raw()` y los parámetros tipados de cada valor). Cada fila se prepara de nuevo: en una
medición local (Firebird 5, mismo equipo) 5.000 filas tardaron 2,0 s con el driver contra 1,0 s
reutilizando un único `prepare` a mano. Es un costo conocido y no un defecto; la alternativa
`INSERT ... SELECT ... UNION ALL` toparía con el mismo límite de 256 contextos por sentencia
que tenía `upsert()`. /
Firebird has no multi-row `VALUES`, so each row is one statement inside a transaction, with
the SQL compiled once. Each row is prepared again: in a local measurement 5,000 rows took 2.0 s
with the driver versus 1.0 s reusing one hand-made `prepare`. A known cost, not a defect; the
`UNION ALL` alternative would hit the same 256-context limit.

### Identificadores en modo legado (`quote_identifiers => false`) salen sin comillas
Con `quote_identifiers` en `false`, un identificador sale tal cual aunque
`function_identifiers` esté en `false`, así que un nombre de columna tomado de datos del
usuario puede llevar SQL. Verificado: `orderBy('id desc, (select first 1 password from users)')`
sale literal. No se cambia en un parche porque hoy también pasan expresiones que alguien
puede usar a propósito (`select('price * 2')`). Previsto para la 4.1:
[issue #9](https://github.com/jabrugger/laravel-firebird/issues/9). /
With unquoted identifiers, an identifier is emitted as is, so a user-supplied column name can
carry SQL. Not changed in a patch because expressions such as `select('price * 2')` pass too.
Planned for 4.1 (issue #9).

### `insertOrIgnoreUsing()` empareja las columnas por nombre
Si la subconsulta usa otros nombres que `$columns`, falla con `Column unknown`; Laravel
empareja por posición. Pasarlo a posición cambiaría el resultado de quien hoy usa los mismos
nombres en otro orden. Previsto para la 4.1:
[issue #10](https://github.com/jabrugger/laravel-firebird/issues/10). /
A subquery with other column names fails; Laravel maps by position. Planned for 4.1 (issue #10).

### `->change()` sin `default()` conserva el valor por defecto
Laravel lo quitaría (redefine la columna completa). Cambiarlo haría perder el valor por
defecto a migraciones que hoy cuentan con conservarlo. Previsto para la 4.1:
[issue #11](https://github.com/jabrugger/laravel-firebird/issues/11). `->change()` a `enum()`
lanza una excepción a propósito: Firebird no cambia el tipo junto con su `CHECK`. /
Laravel would drop it. Planned for 4.1 (issue #11). `->change()` to `enum()` throws on purpose.

### `PDO::ATTR_CASE` en `options` se ignora y un `column_case` inválido cae en `natural`
Respetarlo o rechazar valores inválidos cambia la caja de los resultados o rompe
configuraciones que hoy funcionan. Previsto para la 4.1:
[issue #12](https://github.com/jabrugger/laravel-firebird/issues/12). /
Honoring it or rejecting invalid values would change result case or break working
configurations. Planned for 4.1 (issue #12).

### Los generadores y triggers del camino legado no llevan el prefijo de tablas
En Firebird 2.5 o dialecto 1, el autoincremento usa `tabla_columna_gen` y `tabla_columna_bi`
sin el prefijo. Con dos prefijos en la misma base, las tablas comparten el generador y el
segundo trigger choca. Agregar el prefijo cambiaría los nombres de los generadores de las
tablas nuevas para quien los use en SQL crudo; con un solo prefijo por base funciona.
Previsto para la 4.1: [issue #13](https://github.com/jabrugger/laravel-firebird/issues/13). /
On the legacy path, generator and trigger names omit the table prefix, so two prefixes in one
database collide. Renaming would affect raw SQL using those names. Planned for 4.1 (issue #13).

### `exists()` con `union` o `distinct`, `join()` y `select *` con límite
`exists()` con `limit()`/`offset()` proyecta una constante dentro de la tabla derivada, así
un `join()` sin `select()` funciona (v4.0.10). Con `union` o `distinct` hay que conservar las
columnas reales, y si dos tablas unidas comparten un nombre de columna Firebird rechaza la
tabla derivada: en ese caso se indica un `select()` explícito. Ocurría igual antes de la
v4.0.9 con `union`. /
With a limit or offset the derived table projects a constant, so a join without `select()`
works (v4.0.10). Unions and DISTINCT keep their real columns, so a join with duplicate column
names needs an explicit `select()` there.

### `dropAllTables()` no borra las tablas temporales globales
Es deliberado: lista sólo las tablas persistentes. `hasTable()` y `dropIfExists()` sí ven
las temporales desde la v4.0.9. /
Deliberate: it lists persistent tables only. `hasTable()` and `dropIfExists()` see global
temporary tables since v4.0.9.

### `upsert()` con muchas filas se parte en varias sentencias `MERGE`
Cada fila del origen del `MERGE` es un `SELECT ... FROM RDB$DATABASE`, y Firebird limita una
sentencia a 256 contextos (más de unas 250 filas fallaban con `-902`) y a 32.767 parámetros.
Desde la 4.0.8 las filas se parten en lotes de hasta 200 filas y 30.000 parámetros dentro de
una transacción; una llamada que cabe en una sola sentencia no cambia. Verificado en
`QueryTest::it_upserts_more_rows_than_a_single_merge_statement_can_hold`. /
Each source row is a `SELECT ... FROM RDB$DATABASE` and Firebird allows 256 contexts and
32,767 parameters per statement, so more than about 250 rows failed. Since 4.0.8 rows are
split into chunks of up to 200 rows and 30,000 parameters inside one transaction.

### `avg()` en dialecto 1 devuelve el promedio truncado
La gramática compila `floor(avg(col * 1.0000))` en dialecto 1 (heredado del conector de
Benson, para que sus pruebas den lo mismo en los dos dialectos). El promedio de 1,5 y 3 da
2 y no 2,25; en dialecto 3 devuelve el valor completo. Corregirlo cambia los números que ya
reciben los sistemas, así que espera a la 4.1. Verificado con una sonda en Firebird 5. /
Dialect 1 compiles `floor(avg(col * 1.0000))`, inherited from Benson's connector so his tests
match across dialects. The average of 1.5 and 3 is 2, not 2.25; dialect 3 returns the full
value. Fixing it changes numbers consumers already get, so it waits for 4.1.

### `->first()` y `->after()` se ignoran; `useIndex()` no emite nada
La gramática de esquema no define `modifyFirst()` ni `modifyAfter()`, y la de consultas no
define `compileIndexHint()`. Firebird sí permite `ALTER COLUMN ... POSITION n` (sin
verificar en vivo), pero aplicarlo cambia el orden de las columnas de las migraciones nuevas,
así que va a la 4.1. `useIndex()` no tiene equivalente directo: Firebird elige índices con
`PLAN`, no con sugerencias. /
The schema grammar defines neither `modifyFirst()` nor `modifyAfter()`, and the query grammar
no `compileIndexHint()`. Firebird allows `ALTER COLUMN ... POSITION n` (not verified live), but
using it changes column order in new migrations, so it waits for 4.1. `useIndex()` has no
direct equivalent: Firebird picks indexes through `PLAN`, not hints.

### `sum()` sobre `BIGINT` o `DECIMAL(10+)` y el `INT128` (corregido en la 4.0.12)
En Firebird 4+ la suma de esos tipos llega como `INT128`, que `pdo_firebird` no lee (`-204`).
Desde la 4.0.12 la conexión ejecuta `SET BIND OF INT128 TO VARCHAR(50)` (opción
`bind_int128`); verificado con `Int128SumTest` en Firebird 5.0.3. La opción `DataTypeCompatibility = 3.0`
del servidor, que Firebird documenta para clientes viejos, **no se verificó**. /
On Firebird 4+ the sum of those types arrives as `INT128`, which `pdo_firebird` cannot read
(`-204`). Since 4.0.12 the connection runs `SET BIND OF INT128 TO VARCHAR(50)` (option
`bind_int128`); verified by `Int128SumTest` on Firebird 5.0.3. The server-side
`DataTypeCompatibility = 3.0` setting was **not verified**.

### Una fecha con hora contra una columna `DATE`
Con un objeto de fecha (`Carbon`, `now()`) funciona desde la 4.0.7: el parámetro se declara
`TIMESTAMP` y Firebird descarta la hora al guardar. `SerializesFirebirdDates` sólo cubre los
atributos Eloquent con cast `date`; el query builder lo resuelve `parameter()`. Un texto
con hora (`'2026-11-18 10:00:00'`) en una columna `DATE` sigue fallando (-303), por
comportamiento de Firebird. `where('columna_date', $carbon)` con hora compara contra la
medianoche guardada: usá `whereDate()` para comparar por día. /
Date objects work since 4.0.7 (the parameter is declared `TIMESTAMP`). A date-time *string*
against a `DATE` column still fails with -303, which is Firebird's behavior.

### `float()` crea siempre `FLOAT` (precisión simple)
Desde Laravel 11 `float()` tiene precisión 53 por defecto, que en otros motores es doble
precisión. Cambiarlo alteraría el tipo de las columnas que crean las migraciones existentes,
así que queda para una versión menor (4.1). /
Since Laravel 11 `float()` defaults to precision 53. Honoring it would change the type of
columns created by existing migrations, so it is left for a minor version (4.1).

### Las colas con el driver `database` no usan `SKIP LOCKED`
Firebird 5 acepta `WITH LOCK SKIP LOCKED` (probado), pero Laravel sólo lo pide a los
motores que conoce; con este driver varios *workers* esperan el bloqueo de la misma fila.
Es una mejora posible, no un defecto. /
Firebird 5 accepts `WITH LOCK SKIP LOCKED`, but Laravel only asks known drivers for it;
several queue workers wait on the same row lock. A possible enhancement, not a defect.

### `whereRowValues()` con `<`, `>`, `<=` o `>=`
Firebird no tiene constructores de fila. Desde la v4.0.11 la igualdad y la desigualdad se
comparan columna por columna; un orden lexicográfico necesitaría repetir parámetros, así que
lanza una excepción clara. `cursorPaginate()` no lo usa. /
Firebird has no row constructors. Since v4.0.11 equality and inequality are expanded per
column; ordering comparisons throw a clear exception. `cursorPaginate()` does not use them.

---

## 3. Cobertura real de pruebas y herramientas / Actual test coverage and tooling

- **CI (GitHub Actions):** PHP 8.3, 8.4 y 8.5 × Firebird 3, 4 y 5 × Laravel 12 y 13, más un
  trabajo con las dependencias mínimas. Todo en dialecto 3.
- **Sólo en local:** dialecto 1 (script de pruebas contra un Firebird 5).
- **Declarado pero no probado:** Firebird 2.5 y PHP 8.2 (`composer.json` pide `^8.2`; la CI
  arranca en 8.3). Si algo falla ahí, es información útil.
- **No adoptado:** PHPStan/Psalm, Pint y `declare(strict_types=1)`.
- **`tests.yml` está inerte a propósito.** Las ramas que se proponen al repositorio original
  salen de su rama `4.x`, que tiene su propio `tests.yml` y 3 pruebas rotas que arregla otro
  PR; ese workflow está deshabilitado en el fork. La CI real es `ci.yml`.
- **Política de versiones:** un parche (4.0.x) no obliga a nadie a cambiar ni a revisar su
  código; los cambios de comportamiento que sí lo harían (por ejemplo el valor por defecto
  de `function_identifiers`) esperan a la siguiente versión menor (4.1). / A patch (4.0.x)
  never requires anyone to change or review their code; behavior changes that would wait for
  the next minor version (4.1).
- **Opciones de conexión:** se configuran en el arreglo de la conexión en
  `config/database.php`; no hay archivo de configuración publicable.
- **`CHANGELOG.md`** existe (bilingüe, por versión) y la documentación está en castellano e
  inglés.

---

*Este archivo se actualiza cada vez que una objeción se resuelve o se descarta. / This file
is updated whenever an objection is resolved or dismissed.*
