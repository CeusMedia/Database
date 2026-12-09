<?php /** @noinspection ALL */
/** @noinspection SqlResolve */
/** @noinspection SqlNoDataSourceInspection */

/**
 *	TestUnit of PDO Table Reader.
 *	@package		Tests.database.pdo
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */

namespace CeusMedia\DatabaseTest\PDO\Table;

use CeusMedia\Common\ADT\Collection\Dictionary;
use CeusMedia\Database\PDO\Connection as PdoConnection;
use CeusMedia\Database\PDO\Table\Reader as PdoTableReader;
use CeusMedia\DatabaseTest\PDO\AdvancedTransactionEntity;
use CeusMedia\DatabaseTest\PDO\MandatoryFieldsEntity;
use CeusMedia\DatabaseTest\PDO\NarrowIntoEntity;
use CeusMedia\DatabaseTest\PDO\OnFetchTrackingEntity;
use CeusMedia\DatabaseTest\PDO\ThrowingConstructorEntity;
use CeusMedia\DatabaseTest\PDO\TransactionEntity;
use CeusMedia\DatabaseTest\PDO\TestCase;
use mysqli;


/**
 *	TestUnit of PDO Table Reader.
 *	@package		Tests.database.pdo
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
class ReaderTest extends TestCase
{
	protected array $columns;
	protected string $tableName;
	protected array $indices;
	protected string $primaryKey;
	protected PdoTableReader $reader;

	/**
	 *	Tests Method '__construct'.
	 *	@access		public
	 *	@return		void
	 */
	public function testConstruct1()
	{
		$reader		= new PdoTableReader( $this->connection, "table", ['col1', 'col2'], 'col2', 1 );

		$expected	= 'table';
		$actual		= $reader->getTableName();
		self::assertEquals( $expected, $actual );

		$expected	= ['col1', 'col2'];
		$actual		= $reader->getColumns();
		self::assertEquals( $expected, $actual );

		$expected	= 'col2';
		$actual		= $reader->getPrimaryKey();
		self::assertEquals( $expected, $actual );

		$expected	= ['col2' => 1];
		$actual		= $reader->getFocus();
		self::assertEquals( $expected, $actual );
	}

	/**
	 *	Tests Method '__construct'.
	 *	@access		public
	 *	@return		void
	 */
	public function testConstruct2()
	{
		$reader		= new PdoTableReader( $this->connection, $this->tableName, $this->columns, $this->primaryKey, 1 );

		$expected	= ['id' => 1];
		$actual		= array_slice( $reader->get(), 0, 1 );
		self::assertEquals( $expected, $actual );
	}

	/**
	 *	Tests Method 'count'.
	 *	@access		public
	 *	@return		void
	 */
	public function testCount()
	{
		self::assertEquals( 1, $this->reader->count() );

		$this->connection->query( "INSERT INTO transactions (topic, label) VALUES ('test', 'countTest');" );

		self::assertEquals( 2, $this->reader->count() );

		$actual		= $this->reader->count( ['label' => 'countTest'] );
		self::assertEquals( 1, $actual );

		$actual		= $this->reader->count( ['label' => 'not_existing'] );
		self::assertEquals( 0, $actual );
	}

	/**
	 *	Tests Method 'countFast'. Unlike count(), this is based on EXPLAIN's
	 *	estimated row count, which is only reliable without a WHERE condition
	 *	(hence no assertion against a filtered condition here, see the method's
	 *	own "may be inaccurate" caveat).
	 *	@access		public
	 *	@return		void
	 */
	public function testCountFast()
	{
		self::assertEquals( 1, $this->reader->countFast() );

		$this->connection->query( "INSERT INTO transactions (topic, label) VALUES ('test', 'countFastTest');" );

		self::assertEquals( 2, $this->reader->countFast() );
	}

	/**
	 *	'count' and 'countFast' return 0 if their query fails to execute -
	 *	only reachable with a connection not configured for
	 *	PDO::ERRMODE_EXCEPTION, see testFindFamilyThrowsRuntimeExceptionOnExecutionFailure().
	 *	@access		public
	 *	@return		void
	 */
	public function testCountAndCountFastReturnZeroOnExecutionFailure(): void
	{
		$dbc	= new PdoConnection( $this->dsn, $this->username, $this->password, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_SILENT] );
		$reader	= new PdoTableReader( $dbc, 'does_not_exist_table_xyz', $this->columns, $this->primaryKey );
		$reader->setIndices( $this->indices );

		self::assertEquals( 0, $reader->count() );
		self::assertEquals( 0, $reader->countFast() );
	}

	/**
	 *	Tests Method 'defocus'.
	 *	@access		public
	 *	@return		void
	 */
	public function testDefocus()
	{
		$this->reader->focusPrimary( 2 );
		$this->reader->focusIndex( 'topic', 'test' );
		$this->reader->defocus( TRUE );

		$expected	= ['topic' => 'test'];
		$actual		= $this->reader->getFocus();
		self::assertEquals( $expected, $actual );

		$this->reader->defocus();

		$expected	= [];
		$actual		= $this->reader->getFocus();
		self::assertEquals( $expected, $actual );
	}

	/**
	 *	Tests Method 'find'.
	 *	@access		public
	 *	@return		void
	 */
	public function testFind1()
	{
		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('test','findTest');" );

		$result		= $this->reader->find();
		self::assertCount( 2, $result );
		self::assertCount( 4, $result[0] );
	}

	/**
	 *	Tests Method 'find'.
	 *	@access		public
	 *	@return		void
	 */
	public function testFind2()
	{
		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('test','findTest');" );

		$result		= $this->reader->find( ["*"] );
		self::assertCount( 2, $result );
		self::assertCount( 4, $result[0] );
	}

	/**
	 *	Tests Method 'find'.
	 *	@access		public->fetchMode
	 *	@return		void
	 */
	public function testFind3()
	{
		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('test','findTest');" );

		$result		= $this->reader->find( "*" );
		self::assertCount( 2, $result );
		self::assertCount( 4, $result[0] );
	}

	/**
	 *	Tests Method 'find'.
	 *	@access		public
	 *	@return		void
	 */
	public function testFind4()
	{
		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('test','findTest');" );

		$result		= $this->reader->find( ["id"] );
		self::assertCount( 2, $result );
		self::assertCount( 1, $result[0] );
		self::assertEquals( ['id'], array_keys( $result[0] ) );
	}

	/**
	 *	Tests Method 'find'.
	 *	@access		public
	 *	@return		void
	 */
	public function testFind5()
	{
		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('test','findTest');" );

		$result		= $this->reader->find( "id" );
		self::assertCount( 2, $result );
		self::assertCount( 1, $result[0] );
		self::assertEquals( ['id'], array_keys( $result[0] ) );
	}

	/**
	 *	Tests Method 'find'.
	 *	@access		public
	 *	@return		void
	 */
	public function testFindWithOrder()
	{
		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('test','findTest');" );

		$result		= $this->reader->find( ['id'], [], ['id' => 'ASC'] );

		self::assertCount( 2, $result );
		self::assertCount( 1, $result[0] );

		$expected	= [
			['id' => 1],
			['id' => 2],
		];
		$actual		= $result;
		self::assertEquals( $expected, $actual );
	}

	/**
	 *	Tests Method 'find'.
	 *	@access		public
	 *	@return		void
	 */
	public function testFindWithLimit()
	{
		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('test','findTest');" );

		$result		= $this->reader->find( ['id'], [], ['id' => 'DESC'], [0, 1] );
		self::assertCount( 1, $result );
		self::assertCount( 1, $result[0] );
		self::assertEquals( [['id' => 2]], $result );
	}

	/**
	 *	Tests Method 'find'.
	 *	@access		public
	 *	@return		void
	 */
	public function testFindWithFocus1()
	{
		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('test','findTest');" );
		//  will be ignored
		$this->reader->focusIndex( 'topic', 'start' );
		$result		= $this->reader->find( ['id'] );
		self::assertCount( 2, $result );
		self::assertCount( 1, $result[0] );
		self::assertEquals( 1, $result[0]['id'] );
	}

	/**
	 *	Tests Method 'find'.
	 *	@access		public
	 *	@return		void
	 */
	public function testFindWithFocus2()
	{
		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('test','findTest');" );
		//  will be ignored
		$this->reader->focusPrimary( 1 );
		$result		= $this->reader->find( ['id'] );
		self::assertCount( 2, $result );
		self::assertCount( 1, $result[0] );
		self::assertEquals( 1, $result[0]['id'] );
	}

	/**
	 *	Tests Method 'find'.
	 *	@access		public
	 *	@return		void
	 */
	public function testFindWithFocus3()
	{
		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('test','findTest');" );

		//  will be ignored
		$this->reader->focusIndex( 'topic', 'test' );
		//  will be ignored
		$this->reader->focusPrimary( 1, FALSE );
		$result		= $this->reader->find( ['id'] );
		self::assertCount( 2, $result );
	}

	/**
	 *	Tests Method 'findWhereIn'.
	 *	@access		public
	 *	@return		void
	 */
	public function testFindWhereIn()
	{
		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('test','findWhereInTest');" );

		$result		= $this->reader->findWhereIn( ['id'], "topic", ['start', 'test'], ['id' => 'ASC'] );

		self::assertCount( 2, $result );
		self::assertCount( 1, $result[0] );
		self::assertEquals( 1, $result[0]['id'] );

		$result		= $this->reader->findWhereIn( ['id'], "topic", ['test'] );
		self::assertCount( 1, $result );
		self::assertCount( 1, $result[0] );
		self::assertEquals( 2, $result[0]['id'] );
	}

	/**
	 *	Tests Method 'findWhereIn'.
	 *	@access		public
	 *	@return		void
	 */
	public function testFindWhereInWithLimit()
	{
		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('test','findWhereInTest');" );

		$result		= $this->reader->findWhereIn( ['id'], "topic", ['start', 'test'], ['id' => "DESC"], [0, 1] );

		self::assertCount( 1, $result );
		self::assertCount( 1, $result[0] );
		self::assertEquals( 2, $result[0]['id'] );
	}

	/**
	 *	Tests Exception of Method 'findWhereInAnd'.
	 *	@access		public
	 *	@return		void
	 */
	public function testFindWhereInException1()
	{
		$this->expectException( 'TypeError' );
		$this->reader->findWhereIn( ['not_valid'], "id", 1 );
	}

	/**
	 *	Tests Exception of Method 'findWhereInAnd'.
	 *	@access		public
	 *	@return		void
	 */
	public function testFindWhereInException2()
	{
		$this->expectException( 'TypeError' );
		/** @noinspection PhpParamsInspection */
		$this->reader->findWhereIn( "*", "not_valid", 1 );
	}

	/**
	 *	A NULL condition value means "IS NULL", it must not be ignored.
	 *	@access		public
	 *	@return		void
	 */
	public function testConditionWithNullValue(): void
	{
		self::assertSame( 1, $this->reader->count() );
		self::assertSame( 0, $this->reader->count( ['label' => NULL] ), 'IS NULL, not ignored' );
		self::assertSame( 0, count( $this->reader->find( [], ['label' => NULL] ) ) );
		self::assertSame( 1, $this->reader->count( ['label' => 'IS NOT NULL'] ) );
		self::assertSame( 1, $this->reader->count( ['id' => 1, 'topic' => 'start'] ) );
	}

	/**
	 *	A list of condition values is combined by OR - for columns as well as for function conditions.
	 *	@access		public
	 *	@return		void
	 */
	public function testConditionWithListOfValues(): void
	{
		$method	= new \ReflectionMethod( $this->reader, 'getConditionQuery' );

		$actual	= $method->invoke( $this->reader, ['id' => [1, 2]], FALSE, FALSE );
		self::assertSame( "(`id` = 1 OR `id` = 2)", $actual );

		$actual	= $method->invoke( $this->reader, ['MAX(id)' => [1, '> 5']], FALSE, FALSE, TRUE );
		self::assertSame( "(MAX(`id`) = 1 OR MAX(`id`)  >  '5')", $actual );

		$actual	= $method->invoke( $this->reader, ['MAX(id)' => 1], FALSE, FALSE, TRUE );
		self::assertSame( "MAX(`id`) = 1", $actual );

		$this->connection->query( "INSERT INTO transactions (topic, label) VALUES ('test', 'listOfValuesTest');" );
		self::assertSame( 2, $this->reader->count( ['id' => [1, 2, 3]] ) );
		self::assertSame( 1, $this->reader->count( ['label' => ['listOfValuesTest', 'not_existing']] ) );
	}

	/**
	 *	Condition values which are neither string, integer, float, NULL nor a list of those are rejected.
	 *	@access		public
	 *	@return		void
	 */
	public function testConditionWithInvalidValueTypeException(): void
	{
		$this->expectException( \InvalidArgumentException::class );
		$this->reader->count( ['MAX(id)' => [TRUE]] );
	}

	/**
	 *	NULL columns must fall back to an empty list (ie. all columns), just
	 *	like an empty array would.
	 *	@access		public
	 *	@return		void
	 */
	public function testFindWhereInWithNullColumns(): void
	{
		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('test','findWhereInNullColumnsTest');" );

		$result	= $this->reader->findWhereIn( NULL, "topic", ['test'] );
		self::assertCount( 1, $result );
		self::assertCount( 4, $result[0] );
	}

	/**
	 *	Tests Exception of Method 'findWhereIn'.
	 *	@access		public
	 *	@return		void
	 */
	public function testFindWhereInExceptionInvalidIndex(): void
	{
		$this->expectException( \DomainException::class );
		$this->reader->findWhereIn( ['id'], "timestamp", ['2026-08-30 00:00:00'] );
	}

	/**
	 *	Tests Method 'findWhereInAnd'.
	 *	@access		public
	 *	@return		void
	 */
	public function testFindWhereInAnd()
	{
		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('test','findWhereInAndTest');" );
		$result		= $this->reader->findWhereInAnd( ['id'], "topic", ['test'], ["label" => "findWhereInAndTest"] );

		self::assertCount( 1, $result );
		self::assertCount( 1, $result[0] );
		self::assertEquals( 2, $result[0]['id'] );

		$result		= $this->reader->findWhereInAnd( ['id'], "topic", ['start'], ["label" => "findWhereInAndTest"] );
		self::assertCount( 0, $result );
	}

	/**
	 *	Tests Method 'findWhereIn'.
	 *	@access		public
	 *	@return		void
	 */
	public function testFindWhereInAndWithFocus()
	{
		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('test','findWhereInAndTest');" );

		//  will be ignored
		$this->reader->focusIndex( 'topic', 'test' );
		$result		= $this->reader->findWhereInAnd( ['id'], "topic", ['start', 'test'], ["label" => "findWhereInAndTest"], ['id' => 'ASC'] );
		self::assertCount( 1, $result );
		self::assertCount( 1, $result[0] );
		self::assertEquals( 2, $result[0]['id'] );

		$result		= $this->reader->findWhereInAnd( ['id'], "topic", ['start', 'test'] );
		self::assertCount( 2, $result );

		$result		= $this->reader->findWhereInAnd( ['id'], "topic", ['start', 'test'], ["label" => "findWhereInAndTest"], ['id' => 'ASC'] );
		self::assertCount( 1, $result );

		$result		= $this->reader->findWhereInAnd( ['id'], "topic", ['test'], ["label" => "findWhereInAndTest"], ['id' => 'ASC'] );
		self::assertCount( 1, $result );

		$result		= $this->reader->findWhereInAnd( ['id'], "topic", ['start'], ["label" => "findWhereInAndTest"], ['id' => 'ASC'] );
		self::assertCount( 0, $result );
	}

	/**
	 *	NULL columns must fall back to an empty list (ie. all columns), just
	 *	like an empty array would.
	 *	@access		public
	 *	@return		void
	 */
	public function testFindWhereInAndWithNullColumns(): void
	{
		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('test','findWhereInAndNullColumnsTest');" );

		$result	= $this->reader->findWhereInAnd( NULL, "topic", ['test'], ["label" => "findWhereInAndNullColumnsTest"] );
		self::assertCount( 1, $result );
		self::assertCount( 4, $result[0] );
	}

	/**
	 *	Tests Exception of Method 'findWhereInAnd'.
	 *	@access		public
	 *	@return		void
	 */
	public function testFindWhereInAndExceptionInvalidIndex(): void
	{
		$this->expectException( \RangeException::class );
		$this->reader->findWhereInAnd( ['id'], "timestamp", ['2026-08-30 00:00:00'] );
	}

	/**
	 *	'find', 'findWhereIn' and 'findWhereInAnd' throw a RuntimeException if
	 *	executing the built statement fails. Under the connection's default
	 *	PDO::ERRMODE_EXCEPTION this never happens (PDO itself throws first), so
	 *	this is only reachable with a connection configured for
	 *	PDO::ERRMODE_SILENT or PDO::ERRMODE_WARNING - reproduced here via a
	 *	non-existing table name, which fails only at execute(), not at prepare().
	 *	@access		public
	 *	@return		void
	 */
	public function testFindFamilyThrowsRuntimeExceptionOnExecutionFailure(): void
	{
		$dbc	= new PdoConnection( $this->dsn, $this->username, $this->password, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_SILENT] );
		$reader	= new PdoTableReader( $dbc, 'does_not_exist_table_xyz', $this->columns, $this->primaryKey );
		$reader->setIndices( $this->indices );

		try{
			$reader->find();
			self::fail( 'Expected RuntimeException was not thrown' );
		}
		catch( \RuntimeException $e ){
			self::assertEquals( 'Executing failed', $e->getMessage() );
		}

		try{
			$reader->findWhereIn( ['id'], 'topic', ['test'] );
			self::fail( 'Expected RuntimeException was not thrown' );
		}
		catch( \RuntimeException $e ){
			self::assertEquals( 'Executing failed', $e->getMessage() );
		}

		try{
			$reader->findWhereInAnd( ['id'], 'topic', ['test'] );
			self::fail( 'Expected RuntimeException was not thrown' );
		}
		catch( \RuntimeException $e ){
			self::assertEquals( 'Executing failed', $e->getMessage() );
		}
	}

	/**
	 *	decodeJsonColumns()/decodeDateTimeColumns() must also handle array rows
	 *	(eg. FETCH_ASSOC), not just object rows/entities - which is what every
	 *	other JSON/DateTime test in this codebase exercises (FETCH_OBJ/FETCH_CLASS).
	 *	@access		public
	 *	@return		void
	 */
	public function testFindWithArrayFetchModeDecodesConfiguredColumns(): void
	{
		$this->reader->setFetchMode( \PDO::FETCH_ASSOC );
		$this->reader->setJsonColumns( ['label', 'topic'] );
		$this->reader->setDateTimeColumns( ['timestamp'] );

		$this->connection->query( "INSERT INTO transactions (topic, label) VALUES ('test', '{\"a\":1}');" );

		$result	= $this->reader->findWhereIn( ['topic', 'label', 'timestamp'], 'topic', ['test'] );
		self::assertEquals( ['a' => 1], $result[0]['label'] );
		self::assertSame( 'test', $result[0]['topic'], 'a plain non-JSON string must be returned unchanged' );
		self::assertInstanceOf( \DateTime::class, $result[0]['timestamp'] );
	}

	/**
	 *	Tests Method 'focusIndex'.
	 *	@access		public
	 *	@return		void
	 */
	public function testFocusIndex()
	{
		$this->reader->focusIndex( 'topic', 'test' );
		$expected	= ['topic' => 'test'];
		self::assertEquals( $expected, $this->reader->getFocus() );

		$this->reader->focusIndex( 'label', 'text' );
		$expected	= ['topic' => 'test', 'label'	=> 'text'];
		self::assertEquals( $expected, $this->reader->getFocus() );

		$this->reader->focusIndex( 'id', 1 );
		$expected	= ['topic' => 'test', 'label'	=> 'text', 'id'	=> 1];
		self::assertEquals( $expected, $this->reader->getFocus() );
	}

	/**
	 *	Tests Exception of Method 'focusIndex'.
	 *	@access		public
	 *	@return		void
	 */
	public function testFocusIndexException()
	{
		$this->expectException( 'DomainException' );
		$this->reader->focusIndex( 'not_an_index', 'not_relevant' );
	}

	/**
	 *	Tests Method 'focusPrimary'.
	 *	@access		public
	 *	@return		void
	 */
	public function testFocusPrimary()
	{
		$this->reader->focusPrimary( 2 );
		$expected	= ['id' => 2];
		$actual		= $this->reader->getFocus();
		self::assertEquals( $expected, $actual );

		$this->reader->focusPrimary( 1 );
		$expected	= ['id' => 1];
		$actual		= $this->reader->getFocus();
		self::assertEquals( $expected, $actual );
	}

	/**
	 *	Tests Method 'get'.
	 *	@access		public
	 *	@return		void
	 */
	public function testGetWithPrimary1()
	{
		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('test','findWhereInAndTest');" );
		$this->reader->focusPrimary( 1 );

		/** @var array $result */
		$result		= $this->reader->get( FALSE );
		self::assertCount( 1, $result );
		self::assertCount( 4, $result[0] );
		self::assertEquals( 1, $result[0]['id'] );

		$this->reader->focusPrimary( 2 );
		/** @var array $result */
		$result		= $this->reader->get();
		self::assertCount( 4, $result );
		self::assertEquals( 2, $result['id'] );
	}

	/**
	 *	Tests Method 'get'.
	 *	@access		public
	 *	@return		void
	 */
	public function testGetWithPrimary2()
	{
		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('test','findWhereInAndTest');" );
		$this->reader->focusIndex( $this->primaryKey, 1 );

		/** @var array $result */
		$result		= $this->reader->get( FALSE );
		self::assertCount( 1, $result );
		self::assertCount( 4, $result[0] );
		self::assertEquals( 1, $result[0]['id'] );

		$this->reader->focusPrimary( 2 );
		$result		= $this->reader->get();
		self::assertCount( 4, $result );
		self::assertEquals( 2, $result['id'] );
	}

	/**
	 *	Tests Method 'get'.
	 *	@access		public
	 *	@return		void
	 */
	public function testGetWithIndex()
	{
		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('start','getWithIndexTest');" );
		$this->reader->focusIndex( 'topic', 'start' );

		/** @var int $result */
		$result		= $this->reader->get();
		self::assertCount( 4, $result );

		/** @var array $result */
		$result		= $this->reader->get( FALSE );
		self::assertCount( 2, $result );
		self::assertCount( 4, $result[0] );

		$this->reader->focusIndex( 'label', 'getWithIndexTest' );
		/** @var array $result */
		$result		= $this->reader->get( FALSE );
		self::assertCount( 1, $result );
		self::assertCount( 4, $result[0] );
	}

	/**
	 *	Tests Method 'get' using fetch mode "class" to use advanced entity class.
	 *	@access		public
	 *	@return		void
	 */
	public function testGetWithIndex_withAdvancedEntity()
	{
		$this->reader->setFetchMode( \PDO::FETCH_CLASS );
		$this->reader->setFetchEntityClass( AdvancedTransactionEntity::class );

		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('start','getWithIndexTest');" );
		$this->reader->focusIndex( 'topic', 'start' );

		/** @var AdvancedTransactionEntity $result */
		$result		= $this->reader->get();
		self::assertInstanceOf( AdvancedTransactionEntity::class, $result );
		self::assertCount( 4, $result );

		/** @var AdvancedTransactionEntity $result */
		$result		= $this->reader->get();
		self::assertCount( 4, $result );

		self::assertEquals( get_object_vars( $result ), $result->toArray() );
		self::assertEquals( new Dictionary( get_object_vars( $result ) ), $result->toDictionary() );

		/** @var array $result */
		$result		= $this->reader->get( FALSE );
		self::assertCount( 2, $result );
		self::assertInstanceOf( AdvancedTransactionEntity::class, $result[0] );
		self::assertCount( 4, $result[0] );

		$this->reader->focusIndex( 'label', 'getWithIndexTest' );
		/** @var array $result */
		$result		= $this->reader->get( FALSE );
		self::assertCount( 1, $result );
		self::assertInstanceOf( AdvancedTransactionEntity::class, $result[0] );
		self::assertCount( 4, $result[0] );
	}

	/**
	 *	Tests Method 'get' using fetch mode "class" to use pure entity class.
	 *	@access		public
	 *	@return		void
	 */
	public function testGetWithIndex_withPureEntity()
	{
		$this->reader->setFetchMode( \PDO::FETCH_CLASS );
		$this->reader->setFetchEntityClass( TransactionEntity::class );

		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('start','getWithIndexTest');" );
		$this->reader->focusIndex( 'topic', 'start' );

		/** @var TransactionEntity $result */
		$result		= $this->reader->get();
		self::assertInstanceOf( TransactionEntity::class, $result );
		self::assertCount( 4, get_object_vars( $result ) );

		/** @var int $result */
		$result		= $this->reader->get();
		self::assertCount( 4, get_object_vars( $result ) );

		/** @var array $result */
		$result		= $this->reader->get( FALSE );
		self::assertCount( 2, $result );
		self::assertInstanceOf( TransactionEntity::class, $result[0] );
		self::assertCount( 4, get_object_vars( $result[0] ) );

		$this->reader->focusIndex( 'label', 'getWithIndexTest' );
		/** @var array $result */
		$result		= $this->reader->get( FALSE );
		self::assertCount( 1, $result );
		self::assertInstanceOf( TransactionEntity::class, $result[0] );
		self::assertCount( 4, get_object_vars( $result[0] ) );
	}

	/**
	 *	FETCH_INTO must be dispatched even if fetchEntityClass is also still set
	 *	(and vice versa): PDO::FETCH_INTO (9) has all the bits of PDO::FETCH_CLASS
	 *	(8) plus one, so a naive "fetchMode & PDO::FETCH_CLASS" check is also true
	 *	when the mode is actually FETCH_INTO. Sets both sibling properties at
	 *	once to prove the dispatch in Abstraction::applyFetchModeOnStatement() and
	 *	Reader::applyFetchModeOnResultSet() picks the right style from fetchMode
	 *	alone, not just because one of the two properties happens to be NULL.
	 *	@access		public
	 *	@return		void
	 */
	public function testGetFetchModeDispatchIsCorrectEvenWithStaleSiblingState(): void
	{
		$this->reader->focusPrimary( 1 );

		//  entity object of another class than the entity class, to tell both fetch styles apart
		$entityObject	= new TransactionEntity();
		$this->reader->setFetchEntityClass( AdvancedTransactionEntity::class );
		$this->reader->setFetchEntityObject( $entityObject );

		$this->reader->setFetchMode( \PDO::FETCH_INTO );
		$intoResult		= $this->reader->get();
		self::assertInstanceOf( TransactionEntity::class, $intoResult, 'FETCH_INTO must fetch into (a clone of) the bound object, not create a class instance' );

		$this->reader->setFetchMode( \PDO::FETCH_CLASS );
		$classResult	= $this->reader->get();
		self::assertNotSame( $entityObject, $classResult, 'FETCH_CLASS must create a fresh instance, not reuse the bound object' );
		self::assertInstanceOf( AdvancedTransactionEntity::class, $classResult );
	}

	/**
	 *	Reader::applyFetchModeClassOnResultSet() must wrap any failure while
	 *	creating entity instances (here: a constructor that always throws)
	 *	into a clear RuntimeException naming the entity class.
	 *	@access		public
	 *	@return		void
	 */
	public function testGetWithClassFetchModeThrowsRuntimeExceptionOnConstructorFailure(): void
	{
		$this->reader->setFetchMode( \PDO::FETCH_CLASS );
		$this->reader->setFetchEntityClass( ThrowingConstructorEntity::class );
		$this->reader->focusPrimary( 1 );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessageMatches( '/Could not create entity of class .*ThrowingConstructorEntity/' );
		$this->reader->get();
	}

	/**
	 *	Reader::applyFetchModeIntoOnResultSet() must wrap any failure while
	 *	fetching into the bound object (here: a property type PDO itself
	 *	cannot assign to) into a clear RuntimeException naming the entity class.
	 *	@access		public
	 *	@return		void
	 */
	public function testGetWithIntoFetchModeThrowsRuntimeExceptionOnTypeMismatch(): void
	{
		$this->reader->setFetchMode( \PDO::FETCH_INTO );
		$this->reader->setFetchEntityObject( new NarrowIntoEntity() );
		$this->reader->focusPrimary( 1 );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessageMatches( '/Could not extend entity object of class .*NarrowIntoEntity/' );
		$this->reader->get();
	}

	/**
	 *	Both applyFetchModeClassOnResultSet() and applyFetchModeIntoOnResultSet()
	 *	must call an entity's optional "onFetch" hook, if present.
	 *	@access		public
	 *	@return		void
	 */
	public function testGetCallsOnFetchHookOnBothClassAndIntoFetchMode(): void
	{
		$this->reader->focusPrimary( 1 );

		$this->reader->setFetchMode( \PDO::FETCH_CLASS );
		$this->reader->setFetchEntityClass( OnFetchTrackingEntity::class );
		/** @var OnFetchTrackingEntity $classResult */
		$classResult	= $this->reader->get();
		self::assertTrue( $classResult->onFetchCalled );

		$entityObject	= new OnFetchTrackingEntity();
		$this->reader->setFetchMode( \PDO::FETCH_INTO );
		$this->reader->setFetchEntityObject( $entityObject );
		/** @var OnFetchTrackingEntity $intoResult */
		$intoResult		= $this->reader->get();
		self::assertTrue( $intoResult->onFetchCalled );
		self::assertFalse( $entityObject->onFetchCalled, 'hook is called on the fetched clone, not on the template' );
	}

	/**
	 *	Tests Method 'get'.
	 *	@access		public
	 *	@return		void
	 */
	public function testGetWithOrders()
	{
		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('start','getWithOrderTest');" );
		$this->reader->focusIndex( 'topic', 'start' );

		/** @var array $result */
		$result		= $this->reader->get( FALSE, ['id' => "ASC"] );
		self::assertCount( 2, $result );
		self::assertCount( 4, $result[0] );
		self::assertEquals( 1, $result[0]['id'] );
		self::assertEquals( 2, $result[1]['id'] );

		/** @var array $result */
		$result		= $this->reader->get( FALSE, ['id' => "DESC"] );
		self::assertCount( 2, $result );
		self::assertCount( 4, $result[0] );
		self::assertEquals( 2, $result[0]['id'] );
		self::assertEquals( 1, $result[1]['id'] );
	}

	/**
	 *	Tests Method 'get'.
	 *	@access		public
	 *	@return		void
	 */
	public function testGetWithLimit()
	{
		$this->connection->query( "INSERT INTO transactions (topic,label) VALUES ('start','getWithLimitTest');" );
		$this->reader->focusIndex( 'topic', 'start' );

		/** @var array $result */
		$result		= $this->reader->get( FALSE, ['id' => "ASC"], [0, 1] );
		self::assertCount( 1, $result );
		self::assertEquals( 1, $result[0]['id'] );

		/** @var array $result */
		$result		= $this->reader->get( FALSE, ['id' => "ASC"], [1, 1] );
		self::assertCount( 1, $result );
		self::assertEquals( 2, $result[0]['id'] );
	}

	/**
	 *	Tests Exception of Method 'get'.
	 *	@access		public
	 *	@return		void
	 */
	public function testGetWithNoFocusException()
	{
		$this->expectException( 'RuntimeException' );
		$this->reader->get();
	}

	/**
	 *	Unlike 'find'/'findWhereIn'/'findWhereInAnd', 'get' does not throw on a
	 *	failed execution, it just returns an empty result - same situation as
	 *	testFindFamilyThrowsRuntimeExceptionOnExecutionFailure(), only reachable
	 *	with a connection not configured for PDO::ERRMODE_EXCEPTION.
	 *	@access		public
	 *	@return		void
	 */
	public function testGetReturnsEmptyResultOnExecutionFailure(): void
	{
		$dbc	= new PdoConnection( $this->dsn, $this->username, $this->password, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_SILENT] );
		$reader	= new PdoTableReader( $dbc, 'does_not_exist_table_xyz', $this->columns, $this->primaryKey );
		$reader->setIndices( $this->indices );
		$reader->focusPrimary( 1 );

		self::assertNull( $reader->get() );
		self::assertEquals( [], $reader->get( FALSE ) );
	}

	/**
	 *	Tests Method 'getColumns'.
	 *	@access		public
	 *	@return		void
	 */
	public function testGetColumns()
	{
		$expected	= $this->columns;
		$actual		= $this->reader->getColumns();
		self::assertEquals( $expected, $actual );
	}

	/**
	 *	Tests Method 'getDBConnection'.
	 *	@access		public
	 *	@return		void
	 */
	public function testGetDBConnection()
	{
		$expected	= $this->connection;
		$actual		= $this->reader->getDBConnection();
		self::assertEquals( $expected, $actual );
	}

	/**
	 *	Tests Method 'getFocus'.
	 *	@access		public
	 *	@return		void
	 */
	public function testGetFocus()
	{
		$this->reader->focusPrimary( 1 );
		$expected	= ['id' => 1];
		$actual		= $this->reader->getFocus();
		self::assertEquals( $expected, $actual );

		$this->reader->focusIndex( 'topic', 'start' );
		$expected	= [
			'id'	=> 1,
			'topic' => 'start'
		];
		$actual		= $this->reader->getFocus();
		self::assertEquals( $expected, $actual );

		$this->reader->focusPrimary( 2, FALSE );
		$expected	= [
			'topic' => 'start',
			'id' => 2
		];
		$actual		= $this->reader->getFocus();
		self::assertEquals( $expected, $actual );

		$this->reader->focusPrimary( 2, TRUE );
		$expected	= [
			'id' => 2
		];
		$actual		= $this->reader->getFocus();
		self::assertEquals( $expected, $actual );
	}

	/**
	 *	Tests Method 'getIndices'.
	 *	@access		public
	 *	@return		void
	 */
	public function testGetIndices()
	{
		$indices	= ['topic', 'timestamp'];
		$this->reader->setIndices( $indices );

		$expected	= $indices;
		$actual		= $this->reader->getIndices();
		self::assertEquals( $expected, $actual );

		$indices	= ['topic'];
		$this->reader->setIndices( $indices );

		$expected	= $indices;
		$actual		= $this->reader->getIndices();
		self::assertEquals( $expected, $actual );

		$indices	= [];
		$this->reader->setIndices( $indices );

		$expected	= $indices;
		$actual		= $this->reader->getIndices();
		self::assertEquals( $expected, $actual );
	}

	/**
	 *	Tests Method 'getPrimaryKey'.
	 *	@access		public
	 *	@return		void
	 */
	public function testGetPrimaryKey()
	{
		$expected	= 'id';
		$actual		= $this->reader->getPrimaryKey();
		self::assertEquals( $expected, $actual );

		$this->reader->setPrimaryKey( 'timestamp' );
		$expected	= 'timestamp';
		$actual		= $this->reader->getPrimaryKey();
		self::assertEquals( $expected, $actual );
	}

	/**
	 *	Tests Method 'getTableName'.
	 *	@access		public
	 *	@return		void
	 */
	public function testGetTableName()
	{
		$expected	= "transactions";
		$actual		= $this->reader->getTableName();
		self::assertEquals( $expected, $actual );

		$this->reader->setTableName( "other_table" );

		$expected	= "other_table";
		$actual		= $this->reader->getTableName();
		self::assertEquals( $expected, $actual );
	}

	/**
	 *	Tests Method 'isFocused'.
	 *	@access		public
	 *	@return		void
	 */
	public function testIsFocused()
	{
		self::assertFalse( $this->reader->isFocused() );

		$this->reader->focusPrimary( 2 );
		self::assertTrue( $this->reader->isFocused() );

		$this->reader->focusIndex( 'topic', 'start' );
		self::assertTrue( $this->reader->isFocused() );

		$this->reader->focusPrimary( 1, FALSE );
		self::assertTrue( $this->reader->isFocused() );

		$this->reader->focusPrimary( 1 );
		self::assertTrue( $this->reader->isFocused() );
	}

	/**
	 *	Tests Method 'setColumns'.
	 *	@access		public
	 *	@return		void
	 */
	public function testSetColumns()
	{
		$columns	= ['col1', 'col2', 'col3'];

		$this->reader->setColumns( $columns );

		$expected	= $columns;
		$actual		= $this->reader->getColumns();
		self::assertEquals( $expected, $actual );
	}

	/**
	 *	@return		void
	 */
	public function testGetSetFetchEntityClass(): void
	{
		$className	= 'TestA';
		$this->reader->setFetchEntityClass( $className );
		self::assertEquals( $className, $this->reader->getFetchEntityClass() );
	}

	/**
	 *	@return		void
	 */
	public function testGetSetFetchEntityObject(): void
	{
		$object	= new class(){ public $content	= 'testA'; };
		$this->reader->setFetchEntityObject( $object );
		self::assertEquals( $object, $this->reader->getFetchEntityObject() );
	}

	/**
	 *	Tests Exception of Method 'setJsonColumns'.
	 *	@access		public
	 *	@return		void
	 */
	public function testSetJsonColumnsException(): void
	{
		$this->expectException( \DomainException::class );
		$this->reader->setJsonColumns( ['not_existing'] );
	}

	/**
	 *	Tests Exception of Method 'setDateTimeColumns'.
	 *	@access		public
	 *	@return		void
	 */
	public function testSetDateTimeColumnsException(): void
	{
		$this->expectException( \DomainException::class );
		$this->reader->setDateTimeColumns( ['not_existing'] );
	}

	/**
	 *	Tests Exception of Method 'setColumns'.
	 *	@access		public
	 *	@return		void
	 */
	public function testSetColumnsException1()
	{
		$this->expectException( 'RangeException' );
		$this->reader->setColumns( [] );
	}

	/**
	 *	Tests Method 'setDbConnection'.
	 *	@access		public
	 *	@return		void
	 */
	public function testSetDbConnection()
	{
		$dbc		= new PdoConnection( $this->dsn, $this->username, $this->password );
		$this->reader->setDBConnection( $dbc );

		$expected	= $dbc;
		$actual		= $this->reader->getDBConnection();
		self::assertEquals( $expected, $actual );
	}

	/**
	 *	Tests Method 'setIndices'.
	 *	@access		public
	 *	@return		void
	 */
	public function testSetIndices()
	{
		$indices	= ['topic', 'timestamp'];
		$this->reader->setIndices( $indices );

		$expected	= $indices;
		$actual		= $this->reader->getIndices();
		self::assertEquals( $expected, $actual );

		$indices	= ['topic'];
		$this->reader->setIndices( $indices );

		$expected	= $indices;
		$actual		= $this->reader->getIndices();
		self::assertEquals( $expected, $actual );

		$indices	= [];
		$this->reader->setIndices( $indices );

		$expected	= $indices;
		$actual		= $this->reader->getIndices();
		self::assertEquals( $expected, $actual );
	}

	/**
	 *	Tests Exception of Method 'setIndices'.
	 *	@access		public
	 *	@return		void
	 */
	public function testSetIndicesException1()
	{
		$this->expectException( 'DomainException' );
		$this->reader->setIndices( ['not_existing'] );
	}

	/**
	 *	Tests Exception of Method 'setIndices'.
	 *	@access		public
	 *	@return		void
	 */
	public function testSetIndicesException2()
	{
		$this->expectException( 'DomainException' );
		$this->reader->setIndices( ['id'] );
	}

	/**
	 *	Tests Method 'setPrimaryKey'.
	 *	@access		public
	 *	@return		void
	 */
	public function testSetPrimaryKey()
	{
		$this->reader->setPrimaryKey( 'topic' );

		$expected	= 'topic';
		$actual		= $this->reader->getPrimaryKey();
		self::assertEquals( $expected, $actual );
	}

	/**
	 *	Tests Exception of Method 'setPrimaryKey'.
	 *	@access		public
	 *	@return		void
	 */
	public function testSetPrimaryKeyException()
	{
		$this->expectException( 'DomainException' );
		$this->reader->setPrimaryKey( 'not_existing' );
	}

	/**
	 *	Tests Method 'setTableName'.
	 *	@access		public
	 *	@return		void
	 */
	public function testSetTableName()
	{
		$tableName	= "other_table";
		$this->reader->setTableName( $tableName );

		$expected	= $tableName;
		$actual		= $this->reader->getTableName();
		self::assertEquals( $expected, $actual );
	}

	//  --  PROTECTED  --  //

	/**
	 *	defocus() reports whether there was anything to defocus.
	 *	@access		public
	 *	@return		void
	 */
	public function testDefocusReturnValue(): void
	{
		self::assertFalse( $this->reader->defocus(), 'nothing focused' );

		$this->reader->focusIndex( 'topic', 'test' );
		self::assertFalse( $this->reader->defocus( TRUE ), 'primary key not focused' );
		self::assertSame( ['topic' => 'test'], $this->reader->getFocus() );
		self::assertTrue( $this->reader->defocus() );
	}

	public function testGetLastQueryWithPurePdoConnection(): void
	{
		$pdo	= new \PDO( $this->dsn, $this->username, $this->password );
		$reader	= new PdoTableReader( $pdo, $this->tableName, $this->columns, $this->primaryKey );
		self::assertSame( 1, $reader->count() );
		self::assertNull( $reader->getLastQuery() );
	}

	public function testSetPrimaryKeyExceptionOnEmptyColumn(): void
	{
		$this->expectException( \RangeException::class );
		$this->reader->setPrimaryKey( ' ' );
	}

	public function testSetTableNameExceptionOnEmptyName(): void
	{
		$this->expectException( \InvalidArgumentException::class );
		$this->reader->setTableName( ' ' );
	}

	public function testSetAutoIncrementPrimaryKeyIsFluent(): void
	{
		self::assertSame( $this->reader, $this->reader->setAutoIncrementPrimaryKey( FALSE ) );
	}

	public function testFindWithAliasedColumn(): void
	{
		$result	= $this->reader->find( ['id', 'label AS title'] );
		self::assertSame( [['id' => 1, 'title' => '1210847252']], $result );
	}

	public function testFindExceptionOnEmptyColumnString(): void
	{
		$this->expectException( \InvalidArgumentException::class );
		$this->reader->find( ' ' );
	}

	public function testFindExceptionOnInvalidColumn(): void
	{
		$this->expectException( \DomainException::class );
		$this->reader->find( ['id', 'not_a_column'] );
	}

	/**
	 *	On fetching into entity class, mandatory fields of the entity are always selected.
	 *	@access		public
	 *	@return		void
	 */
	public function testFindAddsMandatoryFieldsOfEntityClass(): void
	{
		$this->reader->setFetchMode( \PDO::FETCH_CLASS );
		$this->reader->setFetchEntityClass( MandatoryFieldsEntity::class );
		$result	= $this->reader->find( ['label'] );
		self::assertCount( 1, $result );
		self::assertInstanceOf( MandatoryFieldsEntity::class, $result[0] );
		self::assertEquals( 1, $result[0]->id );
		self::assertSame( 'start', $result[0]->topic );
		self::assertSame( '1210847252', $result[0]->label );
	}

	/**
	 *	Selecting a column list in FETCH_INTO mode must not be treated as FETCH_CLASS,
	 *	since FETCH_INTO's bits are a superset of FETCH_CLASS's (no entity class is set).
	 *	@access		public
	 *	@return		void
	 */
	public function testFindWithColumnsInFetchIntoMode(): void
	{
		$entity	= new TransactionEntity();
		$this->reader->setFetchMode( \PDO::FETCH_INTO );
		$this->reader->setFetchEntityObject( $entity );
		$result	= $this->reader->find( ['id', 'topic'] );
		self::assertCount( 1, $result );
		self::assertInstanceOf( TransactionEntity::class, $result[0] );
		self::assertSame( 'start', $result[0]->topic );
	}

	public function testValidateFocusInNonStrictMode(): void
	{
		$method	= new \ReflectionMethod( $this->reader, 'validateFocus' );
		self::assertFalse( $method->invoke( $this->reader, FALSE ) );
		$this->reader->focusPrimary( 1 );
		self::assertTrue( $method->invoke( $this->reader, FALSE ) );
	}

	public function testApplyFetchModeClassOnResultSetExceptionWithoutEntityClass(): void
	{
		$method		= new \ReflectionMethod( $this->reader, 'applyFetchModeClassOnResultSet' );
		$statement	= $this->connection->query( 'SELECT * FROM transactions' );
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessageIsOrContains( 'No entity class set' );
		$method->invoke( $this->reader, $statement, FALSE );
	}

	/**
	 *	Setup for every Test.
	 *	@access		protected
	 *	@return		void
	 */
	protected function setUp(): void
	{
		parent::setUp();

		$this->tableName	= "transactions";
		$this->columns		= [
			'id',
			'topic',
			'label',
			'timestamp',
		];
		$this->primaryKey	= $this->columns[0];
		$this->indices		= [
			'topic',
			'label'
		];

		$this->createTransactionsTableFromFileOnDirectConnection();

		$this->reader	= new PdoTableReader( $this->connection, $this->tableName, $this->columns, $this->primaryKey );
		$this->reader->setIndices( $this->indices );
	}

	/**
	 *	Cleanup after every Test.
	 *	@access		protected
	 *	@return		void
	 */
	protected function tearDown(): void
	{
		parent::tearDown();
	}
}
