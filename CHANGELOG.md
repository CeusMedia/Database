## Version 0.8.0
- Breaking changes:
	- Require PHP ^8.5.
	- PDO: Add validated public `DataSourceName` properties while preserving the existing getters and fluent
	  setters; the `driver` property is read-only.
- PHP:
	- Use PHP 8.4 property hooks and asymmetric visibility, plus PHP 8.5 `array_first()` and `#[NoDiscard]`.
- PDO:
	- Fix logging errors when SQL or PDO error codes are integers.
- General:
	- Update dependencies, including `ceus-media/common` 1.2 and `ceus-media/cache` 0.8.
	- Update tests for PHPUnit 13 and PHP 8.5 compatibility.

## Version 0.7.3
- Breaking changes:
	- PDO: Remove `BetterTable` (a concept only, never used in production) - use `Table`, which has all its methods.
	- PDO: Merge `Connection\Base` and `Connection\Php81` into `Connection`, which extends `PDO` directly, and remove `Connection\Factory` - use `new Connection()` and `Connection::LOG_LEVEL_*`.
	- PDO: Conditions with unknown keys raise a `DomainException` instead of being ignored - a mistyped column removed a filter silently, so too many entries were found, counted, changed or deleted.
	- PDO: Fetch mode `FETCH_INTO` fills a clone of the entity object per entry - the entity object stays untouched as template.
	- PDO: `Table\Writer::updateByConditions()` strips HTML tags by default, like all other write methods.
	- OSQL: Rebuilt (not used in production before) - see below.
- Security:
	- PDO: Fix SQL injection by fields, groupings and having of `Table::getAll()` and related methods. Fields, groupings and having keys may only be readable columns, aliases of selected fields or whitelisted aggregate functions (`AVG`, `COUNT`, `MAX`, `MIN`, `SUM`); having is given as condition map now, eg. `['COUNT(*)' => '> 5']` (simple strings like `'COUNT(*) > 5'` are still converted).
	- OSQL: Fix SQL injection by identifiers (tables, columns, aliases, joins, orders, groupings), which are validated and quoted now.
- PDO:
	- Fix `Table::editByIndices()` and `truncate()` not removing entries from cache.
	- Fix `FETCH_INTO` delivering the same object for every entry of a list and crashing PHP in some cases.
	- Add `Connection::transaction()`, running a callback in a nestable transaction: commit on return, roll back and rethrow on exception.
	- Note a transaction left open in the error log on destruction of `Connection` (PDO rolls it back silently).
	- `Connection` accepts a `DataSourceName` object (with credentials) besides a DSN string.
	- `Connection::$lastQuery` and `Table::getLastQuery()` are set by `prepare()` and `exec()` too, so they reflect all table methods.
	- `Table::getDistinct()` has optional conditions, like all other read methods.
	- Document that inserts leave out `NULL` values (column gets its default), while updates write `NULL`.
- OSQL:
	- Fix condition groups being rendered without brackets (wrong results). Conditions combine from left to right, nested groups are bracketed.
	- Fix lists of values, qualified columns on update, joins being ignored on update and delete, `offset( 0 )` and offset without limit.
	- Update and delete without conditions fail, unless `allRows()` is called.
	- Add operators `IN`, `NOT IN`, `BETWEEN`, `NOT BETWEEN`, `NOT LIKE`, `IS NULL`, `IS NOT NULL`, condition factories (eg. `Condition::in()`), short conditions (eg. `where( 'total', 100, '>' )`) and nestable groups (`Group::and()`/`Group::or()`).
	- Add select methods `all()`, `first()`, `value()`, `column()`, `count()`, `exists()`, `fields()`, `distinct()`, `having()`, `page()`, `fetchMode()`, `fetchAs()`, and `Insert::addRow()`, `onDuplicateKeyUpdate()`, `setAll()`, `Client::transaction()`.
	- Remove `OSQL\Connection`, `Table::join()`, static `create()` methods and `Select::countRows()` (use `count()`); rename `Select::get()` to `fields()` and `Update::in()` to `table()`.
- Utilities:
	- Fix `MySQL\Export::exportToFileWithPrefix()` and `MySQL\Import::importFileWithPrefix()` always failing at the end of the file, and the import ignoring an own prefix placeholder.
	- Add `setVerbose()` to `MySQL\Export` and `MySQL\Import` to disable progress messages.
- General:
	- Add documentation built by MkDocs (`composer dev:docs`): guides, recipes and API reference of the PDO and OSQL modules and utilities.
	- Add tests: PDO table and connection features, OSQL (71 tests), utilities.


## Version 0.7.2
- all new features and fixes from 0.6.8, but for PHP ^8.3
- PDO:
	- Add methods from `BetterTable` to `Table`, to read single columns with a fixed return type instead of using the `$fields` parameters: `getField()`, `getFirstFieldByIndex()`, `getFirstFieldByIndices()`, `getFirstFieldsByIndex()`, `getFirstFieldsByIndices()`, `getColumnOfAllByConditions()` and `getColumnsOfAllByConditions()`. They accept real table columns only, return `NULL` if nothing found (or throw in strict mode) and reduced entries stay rows, even for a single column.
	- Fix `Table::get()`'s cache lookup not being guarded against a cache's `SimpleCacheInvalidArgumentException`, unlike every other cache call in the class; an invalid cache key is now treated as a cache miss like everywhere else.
	- Fix `Table::get()` caching missing entries, so `has()` reported them as existing afterward and an entry inserted later (bypassing the table) was not found.
	- Fix `Table::setupCache()` ignoring cache defaults (`$cacheClass`, `$cacheResource`, `$cacheInstance`) redeclared in a table subclass (`self::` instead of `static::`).
	- Fix `Table` not passing its generated columns to its table writer (`setDatabase()`), so a generated column also listed in `$columns` was written on `add()`/`edit()`/`editByIndices()`, which the database rejects (eg. MySQL error 1906).
	- Fix `Table::removeByIndex()`/`removeByIndices()` failing with an `Error` in `FETCH_INTO` mode and with fetch mode bit masks (eg. `FETCH_CLASS | FETCH_PROPS_LATE`), since IDs for cache invalidation were read depending on fetch mode; they are read independent of fetch mode now.
	- Fix reading a single field of a JSON or DateTime column (eg. `Table::get( $id, 'column' )`) failing with a `TypeError`, since `Table::getFieldFromResult()` only allowed scalar return values.
	- Fix `Table::getFieldFromResult()`/`getFieldsFromResult()` throwing a `RangeException` ("not a column of result set") for a column with value `NULL` in array fetch mode (`isset()`), and `getFieldsFromResult()` ignoring `$strict` for a single field.
	- Fix function conditions (eg. `['MAX(id)' => [1, 2]]`) given a list of values causing an uncaught `TypeError` in `Table\Abstraction::getConditionQuery()`; like column conditions, a list of values is now combined by OR. Condition values of unsupported type (eg. bool or object) now raise an `InvalidArgumentException` instead of a `TypeError`.
	- Fix `Table\Reader::find()`/`get()` with a column list in `FETCH_INTO` mode failing with an uncaught `Error`, since `Table\Abstraction::validateColumns()` treated `FETCH_INTO` as `FETCH_CLASS` (whose bits are a subset of `FETCH_INTO`'s) and looked up mandatory fields of a not set entity class.
	- Fix `Table\Reader::has()` and `Table\Writer::has()` reporting an entry as existing if the database delivered the count as string `"0"` (depending on driver and `ATTR_STRINGIFY_FETCHES`); counts are checked to be numeric now.
	- Fix `Table\Writer::updateByConditions()` silently ignoring `NULL` values (`isset()`); like `update()`, they now set the column to `NULL`.
	- Fix `Table\Writer::deleteByConditions()` and `updateByConditions()` sending a query with empty WHERE clause (and failing with an SQL syntax error) if no or only unknown condition columns were given; they now throw an `InvalidArgumentException`.
	- Fix `Entity::jsonSerialize()` returning an already JSON-encoded string, so `json_encode()` on an entity encoded twice and produced a JSON string instead of a JSON object; it now returns the data array.
	- Deprecate `BetterTable`, which will be removed in version 0.8: use `Table`, which has all its methods now.
	- Remove `Connection\Php80` and `Connection\Factory::STRATEGY_PHP80`: the class could not even be loaded on PHP ^8.3 (its `query()` signature is incompatible with `PDO::query()`, a fatal error).
	- Remove the unreachable and broken manual fetch fallback `Table\Reader::applyFetchModeClassOnResultSetManually()` (and the `$manuallyOnFail` parameters leading to it): it re-read an already consumed statement and silently returned an empty list.
- DAO:
	- Deprecate `DAO\Table` and `DAO\AccessObject`, which will be removed in version 0.8: they are unmaintained, untested and partly broken (eg. `AccessObject::updateField()` calls a not existing method); use `PDO\Table` instead.
- General:
	- Raise PDO unit test coverage from 71% to 99%: add tests for `BetterTable` (not tested before), `Entity`, the condition syntax (operators, BETWEEN, bitwise, LIKE, function conditions, orders, limits), field methods, generated columns, nested transactions, log levels and `getTables()`.
	- Make the test for a not loaded PDO driver independent of the drivers installed.
	- Reach PHPStan level 9+strict again with PHPStan 2.3, which knows exact return types of `PDOStatement::fetch()`.
	- Add composer script `dev:phpunit-coverage`, showing code coverage on the console.
	- Update dependencies and readme files.

## Version 0.7.1
- all new features and fixes from 0.6.7, but for PHP ^8.3
- Split README.md into a root index plus a dedicated README per module (src/PDO, src/OSQL), and document previously unmentioned features (transactions, logging, connection pool/factory, other DSN drivers, caching, the condition-value operator syntax, save(), truncate(), getDistinct(), countFast()).

## Version 0.6.8
- PDO:
	- Add JSON column support: array/object values are JSON-encoded transparently on write, for any column, without configuration; reading them back decoded is opt-in per column via `Table::setJsonColumns()`/`getJsonColumns()`, matching the shape of the surrounding row (array or `stdClass`) and also applying to `getDistinct()`. A too-narrow `FETCH_CLASS` entity property type raises a clear `RuntimeException` naming the offending class and property instead of a raw `TypeError`.
	- Add DateTime column support, analogous to JSON columns: `DateTime`/`DateTimeImmutable` values are encoded transparently on write (always including microseconds; the database silently truncates them if the column does not support fractional seconds), and opt-in per column on read via `Table::setDateTimeColumns()`/`getDateTimeColumns()` - no separate "has microtime" configuration is needed, PHP's `DateTime` constructor detects it automatically. Decoded values are mutable `DateTime` instances, so an entity's date can be changed in place and saved back directly.
	- Fix `Table\Abstraction::applyFetchModeOnStatement()` and `Table\Reader::applyFetchModeOnResultSet()` dispatching `FETCH_INTO` as `FETCH_CLASS` whenever both `fetchEntityClass` and `fetchEntityObject` were set on the same reader, since `PDO::FETCH_INTO`'s bits are a superset of `PDO::FETCH_CLASS`'s.
	- Fix `Table::getFieldFromResult()` validating a `"column AS alias"` field against the column whitelist before parsing out the alias, so an aliased field could never actually resolve; alias parsing now happens first, matching `getFieldsFromResult()`'s already-correct order.
	- Fix numeric strings being written unquoted (`Table\Abstraction::secureValue()`), so the database stored them as numbers and dropped leading zeros (eg. phone number "0301234" became "301234"); only `int` and `float` values stay unquoted now. Also applies to conditions; comparing quoted numbers with numeric columns works as before.
	- Fix conditions with value `NULL` being silently ignored (`isset()` in `Table\Abstraction::getConditionQuery()`); they now become `IS NULL`. Note: code relying on `NULL` meaning "no condition" now gets filtered results.
	- Substantially raise unit test coverage of `Table`, `Table\Reader`, `Pool` and `DataSourceName` (the latter two now at 100% line coverage); document the few remaining uncovered lines as unreachable/dead code rather than papering over them with contrived tests.

## Version 0.6.7
- PDO:
	- Add log levels ("none", "error", "statement") and a one-time log level override for the next statement or query.
	- Fix SQL errors being silently swallowed by Connection::exec()/query() whenever no error log file was configured; a failed statement now always throws instead of quietly reporting 0 affected rows or FALSE.
	- Fix SQL injection via unvalidated ORDER BY column and direction in Table\Abstraction::getOrderCondition(); column and direction are now checked against the table's columns and a fixed ASC/DESC whitelist.
	- Fix SQL injection via unvalidated "function condition" keys (eg. "COUNT(*)") in Table\Abstraction::getConditionQuery(); function name and column are now checked against a whitelist instead of a permissive regex.
	- Fix SQL injection via unescaped table name prefix in Connection\Base::getTables().
	- Fix Pool::get() recursing into itself indefinitely instead of returning the requested connection, which made the class unusable.
	- Fix Pool::$default being an uninitialized typed property, causing a raw Error instead of the intended RuntimeException on first use.
	- Fix Connection\Factory::create() destroying PDO driver option keys via array_merge() (which reindexes integer keys) instead of array union; a passed-in ATTR_ERRMODE or similar option was silently lost.
	- Fix Connection\Php81::query() executing a given statement twice when a fetch mode was passed.
	- Fix Connection\Base::commit() silently returning FALSE on a failed nested transaction instead of surfacing the failure; it now throws a RuntimeException.
	- Fix Entity::has()/offsetExists() throwing an uncaught Error for a declared but not-yet-initialized typed property, instead of reporting FALSE.
	- Fix Table\Writer::insert()/update()/updateByConditions() calling strip_tags() on non-string column values (eg. arrays or objects), causing an uncaught TypeError.
	- Harden DataSourceName: reject NUL bytes in any DSN part (relevant eg. for SQLite file paths), and safely quote or reject values containing DSN delimiters instead of silently corrupting the resulting DSN string.
- General:
	- Update dependencies and unit tests.
	- Clean up a stale PHPStan baseline entry that no longer matched any real error.

## Version 0.6.6
- PDO:
	- Make table fetch mode a bit mask.
	- Support MySQL generated columns.
- General:
	- Update dependencies.

## Version 0.6.5
- PDO:
	- Fix performance bug at Reader::get.
	- Fix bug in table condition query part for BETWEEN operation.
	- Table: Allow pure PDO connection.
	- Table Reader: Add second fetch strategy.
	- Table Writer insert: Clear given primary key value if new flag autoIncrementPrimaryKey
	- Table: On checkIndices calls, use primary key as index, too.
	- Table: Catch cache related exceptions.
	- Add tests for reader with fetched entities.
	- Move auto increment handling to table writer.
	- Move fetch handling to table reader.
	- Fig migration bug.
- General:
	- Fix bug in composer file.
	- Reach PHPStan (v2) level 9+strict.
	- Test code coverage: 41%
	- Update readme file.

## Version 0.6.2
- General:
	- Import SQLSTATE from CeusMedia::Common.
- PDO:
	- Support data and entity objects.
	- Add connection factory.
	- Use entity class in cli demo.
- OSQL:
	- Update to reach PHPStan level max + strict.

## Version 0.6.1

- Add new LIKE support in condition query.
- Add entity support on fetching.
- Split PDO connection into several class files.
- Unfinalize PDO connection constructor and disable static constructor.
- Code Style: Short Array Syntax.
- Provide unit test config file as dist.
- Reach max PHPStan level.
- Update OSQL.
- Update copyright year.
- Add composer lock file.
- Add badges.

## Version 0.6.0
- Use PHP 8.1.
- Drop support for PHP 7.4. See branch 0.5.x.
- Set PHPStan to PHP 8.1.
- Use PHPUnit 10.1.
- Fix bugs.

## Version 0.5.1
- Support CeusMedia/Common 1.0.x.
- Short array syntax.
- Allow array of values for PDO:::Table::*ByIndex.

## Version 0.5.0
- Fully typed (class members and method arguments).
- Reach PHPStan level 9 (max!) PLUS extra strict rules (for PDO).
- Add composer scripts.
- Short array syntax.
- Constants visibility.
- Refactored, updated unit tests.

## Version 0.4.4
- General: Support PHP 8.

## Version 0.4.3
- PDO: Improve code quality.

## Version 0.4.2
- General:
	- Update PHPUnit to version 9 and migrate configuration.
	- Include PHPStan.
	- Include PHP-CS-Fixer.
- PDO:
	- Apply PHPStan and improve code strictness.
	- Add connection pool.

## Version 0.4.1
- General:
	- Relax needed version of CeusMedia/Common.
	- Improve error handling in CLI demo.
- PDO
	- Support functions and operations as fields.
	- Allow functions as operations as result fields.
	- Extend table reader by method to list distinct column values.
	- Add static constructors.

## Version 0.4.0
- General:
	- Remove cache from composer file.
	- Include PHPUnit and update tests.
	- Set method return types and adjust tests.
	- Migrate to PHP 7.2.
	- Update composer file to require atleast PHP 7.2.
	- Change EOL from CRLF to LF end remove closing PHP tags.
	- Update copyright year in code doc.
	- Move trailing line comments to inline comments.
	- Update make file to use PHPUnit from vendor folder.
	- Extend README by short OSQL manual.
	- Update test code syntax.
- OSQL
	- Refactor abstract query and query interface.
	- Query building:
		- Add condition group for structured AND and OR conditions.
		- Extend select by orders.
		- Extend select by left join.
		- Improve join handling.
		- Add condition operation constants.
	- Query Execution:
		- Save rendered query parts as object.
		- Save bound statement parameters.
		- Save resulting information of query execution.
	- Fix bug.
	- Update code style.
	- Add browser demo.
	- Add CLI demo.
- PDO
	- Support bitwise operators in table reader.
	- Migrate to PHP 7.2.
	- Set method return types and adjust tests.
	- Update  browser demo.
	- Add  CLI demo.
- DAO
	- Update code syntax.

## Version 0.3.3
- General:
	- Set copyright year in code doc.
	- Update make and doc files.
	- Improve API doc generation.
- PDO
	- Extend get methods by unused underlaying features.
	- Improve namespace and code doc.
	- Fix bug in error handling.
	- Extend connection to list tables.
	- Improve exceptions.
	- Improve tests.

## Version 0.3.2
- General: Update copyright year.
- OSQL: Refactor query interface and abstract class.
- PDO: Fix bug.

## Version 0.3.1
- General: Improve readme and extend by first instructions.
- PDO: Improve table by changes in model of CeusMedia/HydrogenFramework.
- PDO: Improve editByIndices by parameter to strip HTML tags or not.

## Version 0.3.0
- General:
	- Updated composer file.
	- Update versions in composer file.
	- Update license in composer file.
	- Add make file.
	- Add XML file for PHPUnit.
	- Add config file for DocCreator.
- PDO
	- Cast return value of count methods to integer.
	- Fix bug in remove.
	- Add browser demo prototype.
	- Add unit tests.
	- Update classes by changes in CeusMedia/Common.
	- Improve column enumeration in table reader and writer.
- OSQL:
	- Updated classes.
