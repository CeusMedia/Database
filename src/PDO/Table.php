<?php /** @noinspection PhpMultipleClassDeclarationsInspection */
/** @noinspection PhpUnused */

/**
 *	Abstract database table.
 *
 *	Copyright (c) 2007-2026 Christian Würker (ceusmedia.de)
 *
 *	This program is free software: you can redistribute it and/or modify
 *	it under the terms of the GNU General Public License as published by
 *	the Free Software Foundation, either version 3 of the License, or
 *	(at your option) any later version.
 *
 *	This program is distributed in the hope that it will be useful,
 *	but WITHOUT ANY WARRANTY; without even the implied warranty of
 *	MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *	GNU General Public License for more details.
 *
 *	You should have received a copy of the GNU General Public License
 *	along with this program.  If not, see <https://www.gnu.org/licenses/>.
 *
 *	@category		Library
 *	@package		CeusMedia_Database_PDO
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2007-2026 Christian Würker
 *	@license		https://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/Database
 */
namespace CeusMedia\Database\PDO;

use CeusMedia\Cache\Adapter\Noop as NoopCache;
use CeusMedia\Common\Alg\Obj\Factory as ObjectFactory;
use CeusMedia\Database\PDO\Table\Reader as TableReader;
use CeusMedia\Database\PDO\Table\Writer as TableWriter;
use Psr\SimpleCache\CacheInterface as SimpleCacheInterface;

use DomainException;
use InvalidArgumentException;
use PDO;
use Psr\SimpleCache\InvalidArgumentException as SimpleCacheInvalidArgumentException;
use RangeException;
use ReflectionException;
use ReflectionObject;
use RuntimeException;
use stdClass;

/**
 *	Abstract database table.
 *	@category		Library
 *	@package		CeusMedia_Database_PDO
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2007-2026 Christian Würker
 *	@license		https://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/Database
 */
abstract class Table
{
	/**	@var	Connection|PDO|NULL								$dbc			PDO database connection object */
	protected Connection|PDO|NULL $dbc;

	/**	@var	string										$name			Name of Database Table without Prefix */
	protected string $name									= '';

	/**	@var	array										$columns		List of Database Table Columns */
	protected array $columns								= [];

	/**	@var	array										$indices		List of foreign Keys of Database Table */
	protected array $indices								= [];

	/**	@var	array										$generated		List of generated columns Keys of Database Table */
	protected array $generated								= [];

	/**	@var	string										$primaryKey		Primary Key of Database Table */
	protected string $primaryKey							= '';

	/**	@var	bool										$autoincrememtPrimaryKey */
	protected bool $autoIncrementPrimaryKey					= TRUE;

	/**	@var	TableReader									$reader			Database Table Reader Object for reading from Database Table */
	protected TableReader $reader;

	/**	@var	TableWriter									$writer			Database Table Writer Object for writing to Database Table */
	protected TableWriter $writer;

	/**	@var	string										$prefix			Database Table Prefix */
	protected string $prefix								= '';

	/**	@var	SimpleCacheInterface						$cache			Model data cache */
	protected SimpleCacheInterface $cache;

	/**	@var	SimpleCacheInterface|null					$cacheInstance	Cache adapter instance to use as cache by default */
	public static ?SimpleCacheInterface $cacheInstance		= NULL;

	/**	@var	string										$cacheClass		Name of default cache adapter class */
	public static string $cacheClass						= NoopCache::class;

	/**	@var	mixed										$cacheResource	Resource to connect to by cache adapter */
	public static mixed $cacheResource						= NULL;

	/**	@var	string										$cacheKey		Prefix of cache key */
	protected string $cacheKey								= '';

	/**	@var	integer										$fetchMode		PDO fetch mode, default: PDO::FETCH_OBJ */
	protected int $fetchMode								= PDO::FETCH_OBJ;

	/**	@var	string|NULL									$fetchEntityClass	Entity class name for PDO fetch mode FETCH_CLASS */
	protected ?string $fetchEntityClass						= NULL;

	/**	@var	object|NULL									$fetchEntityObject	Entity object for PDO fetch mode FETCH_INTO */
	protected ?object $fetchEntityObject					= NULL;

	/**	@var	string[]									$jsonColumns	List of columns to be JSON-(de|en)coded */
	protected array $jsonColumns							= [];

	/**	@var	string[]									$dateTimeColumns	List of columns to be (de|en)coded as DateTime */
	protected array $dateTimeColumns						= [];

	/**
	 *	Constructor.
	 *	@access		public
	 *	@param		Connection|PDO		$dbc		PDO database connection object
	 *	@param		?string				$prefix		Table name prefix
	 *	@param		int|string|NULL		$id			ID to focus on
	 *	@return		void
	 *	@throws		ReflectionException	if cache setup fails to create cache backend by set cache adapter class
	 */
	public function __construct( Connection|PDO $dbc, ?string $prefix = NULL, int|string|null $id = NULL )
	{
		$this->checkTableSetup();
		$this->setDatabase( $dbc, $prefix, $id );
		$this->setupCache();
	}

	/**
	 *	Adds an entry and returns its ID.
	 *	Values of NULL are left out, so the column gets its default value - unlike on edit, where NULL is written.
	 *	@access		public
	 *	@param		array|object	$data			Map of data (array | anonymous object | dictionary | traversable | iterator | entity object) to store
	 *	@param		boolean			$stripTags		Flag: strip HTML Tags from values
	 *	@return		integer
	 */
	public function add( array|object $data, bool $stripTags = TRUE ): int
	{
		try{
			$id	= $this->writer->insert( $data, $stripTags );
			$this->cache->set( $this->cacheKey.$id, serialize( $this->get( $id ) ) );
		}
		catch( SimpleCacheInvalidArgumentException ){}
		return $id;
	}

	/**
	 *	Returns number of entries at all or for given conditions.
	 *	@access		public
	 *	@param		array			$conditions		Map of conditions
	 *	@return		integer			Number of entries
	 */
	public function count( array $conditions = [] ): int
	{
		return $this->reader->count( $conditions );
	}

	/**
	 *	Returns number of entries within an index.
	 *	@access		public
	 *	@param		string					$key			Index Key
	 *	@param		float|array|int|string	$value			Value(s) of Index
	 *	@return		integer					Number of entries within this index
	 */
	public function countByIndex( string $key, float|array|int|string $value ): int
	{
		return $this->reader->count( [$key => $value] );
	}

	/**
	 *	Returns number of entries selected by map of indices.
	 *	@access		public
	 *	@param		array			$indices		Map of index conditions
	 *	@return		integer			Number of entries within this index
	 */
	public function countByIndices( array $indices ): int
	{
		return $this->count( $indices );
	}

	/**
	 *	Returns number of entries of a large table by map of conditions.
	 *	Attention: The returned number may be inaccurate, but this is much faster.
	 *	@access		public
	 *	@param		array			$conditions		Map of conditions
	 *	@return		integer			Number of entries
	 */
	public function countFast( array $conditions ): int
	{
		return $this->reader->countFast( $conditions );
	}

	/**
	 *	Modifies data of single row by ID.
	 *	@access		public
	 *	@param		integer|string	$id				ID to focus on
	 *	@param		array|object	$data			Data to edit
	 *	@param		boolean			$stripTags		Flag: strip HTML Tags from values
	 *	@return		integer			Number of changed rows
	 */
	public function edit( int|string $id, array|object $data, bool $stripTags = TRUE ): int
	{
		$this->writer->focusPrimary( $id );
		$this->reader->focusPrimary( $id );
		$result	= 0;
		if( $this->reader->has() )
			$result	= $this->writer->update( $data, $stripTags );
		$this->writer->defocus();
		$this->reader->defocus();
		try{
			$this->cache->delete( $this->cacheKey.$id );
		}
		catch( SimpleCacheInvalidArgumentException ){}
		return $result;
	}

	/**
	 *	Modifies data of several rows by indices.
	 *	Removes changed entries from cache, if caching is enabled.
	 *	@access		public
	 *	@param		array			$indices		Map of Index Keys and Values
	 *	@param		array			$data			Data to edit
	 *	@param		boolean			$stripTags		Flag: strip HTML Tags from values
	 *	@return		integer			Number of changed rows
	 */
	public function editByIndices( array $indices, array $data, bool $stripTags = TRUE ): int
	{
		$this->checkIndices( $indices, TRUE, TRUE, TRUE );
		//  read IDs before update, since the update may change the indices themselves
		$ids	= $this->isCaching() ? $this->reader->getDistinctColumnValues( $this->primaryKey, $indices ) : [];
		$number	= $this->writer->updateByConditions( $data, $indices, $stripTags );
		$this->removeFromCache( $ids );
		return $number;
	}

	/**
	 *	Returns Data of single Line by ID.
	 *	@access		public
	 *	@param		integer|string	$id				ID to focus on
	 *	@param		string			$field			Single Field to return
	 *	@return		object|array|string|int|float|bool|NULL
	 */
	public function get( int|string $id, string $field = '' ): float|object|array|bool|int|string|null
	{
		/** @var string $field */
		$field		= $this->checkField( $field );
		try{
			$cacheData	= $this->cache->get( $this->cacheKey.$id );
		}
		catch( SimpleCacheInvalidArgumentException ){
			$cacheData	= NULL;
		}
		if( is_string( $cacheData ) )
			/** @var object|array $data */
			$data = unserialize( $cacheData );
		else{
			$this->reader->focusPrimary( $id );
			/** @var object|array|NULL $data */
			$data	= $this->reader->get();
			$this->reader->defocus();
			//  cache found entries only, otherwise has() would report a missing entry as existing
			if( NULL !== $data ){
				try{
					$this->cache->set( $this->cacheKey.$id, serialize( $data ) );
				}
				catch( SimpleCacheInvalidArgumentException ){}
			}
		}
		if( NULL !== $field && 0 !== strlen( trim( $field ) ) )
			return $this->getFieldFromResult( $data, $field );
		return $data;
	}

	/**
	 *	Returns Data of all Lines.
	 *	@access		public
	 *	@param		array			$conditions		Map of Conditions to include in SQL Query
	 *	@param		array			$orders			Map of Orders to include in SQL Query
	 *	@param		array			$limits			Map of Limits to include in SQL Query
	 *	@param		array			$fields			List of columns, aliased columns or functions (eg. "COUNT(*) AS number") to select
	 *	@param		array			$groupings		List of columns or aliases of selected fields to group by
	 *	@param		array			$having			Map of conditions to apply after grouping, keys: functions (eg. COUNT(*)), columns or aliases
	 *	@param		boolean			$strict			Flag: throw exception if result is empty and fields are selected (default: FALSE)
	 *	@return		array
	 */
	public function getAll( array $conditions = [], array $orders = [], array $limits = [], array $fields = [], array $groupings = [], array $having = [], bool $strict = FALSE ): array
	{
		$data	= $this->reader->find( $fields, $conditions, $orders, $limits, $groupings, $having );
		if( 0 !== count( $fields ) ){
			foreach( $data as $nr => $set ){
				if( 1 === count( $fields ) )
					$data[$nr]	= $this->getFieldFromResult( $set, $fields[0], $strict );
				else
					$data[$nr]	= $this->getFieldsFromResult( $set, $fields, $strict );
			}
		}
		return $data;
	}

	/**
	 *	Returns Data of all Lines selected by Index.
	 *	@access		public
	 *	@param		string						$key		Key of Index
	 *	@param		float|array|bool|int|string	$value		Value(s) of Index
	 *	@param		array						$orders		Map of Orders to include in SQL Query
	 *	@param		array						$limits		List of Limits to include in SQL Query
	 *	@param		array						$fields		List of fields or one field to return from result
	 *	@param		boolean						$strict		Flag: throw exception if result is empty and fields are selected (default: FALSE)
	 *	@return		array
	 */
	public function getAllByIndex( string $key, float|array|bool|int|string $value, array $orders = [], array $limits = [], array $fields = [], bool $strict = FALSE ): array
	{
		if( !in_array( $key, $this->reader->getIndices(), TRUE ) && $key !== $this->reader->getPrimaryKey() )
			throw new DomainException( 'Requested column "'.$key.'" is not an index' );
		$conditions	= [$key => $value];
		return $this->getAll( $conditions, $orders, $limits, $fields, [], [], $strict );
	}

	/**
	 *	Returns Data of all Lines selected by Indices.
	 *	@access		public
	 *	@param		array			$indices		Map of Index Keys and Values
	 *	@param		array			$orders			Map of Orders to include in SQL Query
	 *	@param		array			$limits			List of Limits to include in SQL Query
	 *	@param		array			$fields			List of fields or one field to return from result
	 *	@param		boolean			$strict			Flag: throw exception if result is empty and fields are selected (default: FALSE)
	 *	@return		array
	 */
	public function getAllByIndices( array $indices = [], array $orders = [], array $limits = [], array $fields = [], bool $strict = FALSE ): array
	{
		$this->checkIndices( $indices, TRUE, TRUE, TRUE );
		foreach( $indices as $key => $value )
			$this->reader->focusIndex( $key, $value );
		/** @var array $data */
		$data	= $this->reader->get( FALSE, $orders, $limits );
		$this->reader->defocus();
		if( 0 !== count( $fields ) )
			foreach( $data as $nr => $set ){
				if( 1 === count( $fields ) )
					$data[$nr]	= $this->getFieldFromResult( $set, current( $fields ), $strict );
				else
					$data[$nr]	= $this->getFieldsFromResult( $set, $fields, $strict );
			}
		return $data;
	}

	/**
	 *	Returns data of first entry selected by index.
	 *	@access		public
	 *	@param		string					$key			Key of Index
	 *	@param		float|array|int|string	$value			Value(s) of Index
	 *	@param		array					$orders			Map of Orders to include in SQL Query
	 *	@param		array|string			$fields			List of fields or one field to return from result
	 *	@param		boolean					$strict			Flag: throw exception if result is empty (default: FALSE)
	 *	@return		object|array|string|int|float|bool|NULL	Structure depending on fetch type, string if field selected, NULL if field selected and no entries
	 *	@todo		change argument order: move fields to end
	 */
	public function getByIndex( string $key, float|array|int|string $value, array $orders = [], array|string $fields = [], bool $strict = FALSE ): float|object|array|bool|int|string|null
	{
		if( is_string( $fields ) )
			$fields	= 0 !== strlen( trim( $fields ) ) ? [trim( $fields )] : [];
		foreach( $fields as $field )
			$this->checkField( $field );
		$this->reader->focusIndex( $key, $value );
		/** @var object|array $data */
		$data	= $this->reader->get( TRUE, $orders );
		$this->reader->defocus();
		if( 1 === count( $fields ) )
			return $this->getFieldFromResult( $data, current( $fields ), $strict );
		return $this->getFieldsFromResult( $data, $fields, $strict );
	}

	/**
	 *	Returns data of single line selected by indices.
	 *	@access		public
	 *	@param		array				$indices		Map of Index Keys and Values
	 *	@param		array				$orders			Map of Orders to include in SQL Query
	 *	@param		array|string		$fields			List of fields or one field to return from result
	 *	@param		boolean				$strict			Flag: throw exception if result is empty (default: FALSE)
	 *	@return		object|array|string|int|float|bool|NULL	Structure depending on fetch type, string if field selected, NULL if field selected and no entries
	 *	@throws		InvalidArgumentException		If given fields list is neither a list nor a string
	 *	@todo  		change default value of argument 'strict' to TRUE
	 */
	public function getByIndices( array $indices, array $orders = [], array|string $fields = [], bool $strict = FALSE ): float|object|array|bool|int|string|null
	{
		if( is_string( $fields ) )
			$fields	= 0 !== strlen( trim( $fields ) ) ? [trim( $fields )] : [];
		foreach( $fields as $nr => $field )
			$fields[$nr]	= (string) $this->checkField( $field );
		$this->checkIndices( $indices, TRUE, TRUE, TRUE );
		foreach( $indices as $key => $value )
			$this->reader->focusIndex( $key, $value );
		/** @var object|array $result */
		$result	= $this->reader->get( TRUE, $orders );
		$this->reader->defocus();
		if( 1 === count( $fields ) )
			return $this->getFieldFromResult( $result, current( $fields ), $strict );
		return $this->getFieldsFromResult( $result, $fields, $strict );
	}

	/**
	 *	Returns list of table columns.
	 *	@access		public
	 *	@return		array
	 */
	public function getColumns(): array
	{
		return $this->reader->getColumns();
	}

	/**
	 *	Returns values of one column of all rows found by conditions.
	 *	@access		public
	 *	@param		string			$column			Column to return values of
	 *	@param		array			$conditions		Map of conditions to include in SQL query
	 *	@param		array			$orders			Map of orders to include in SQL query
	 *	@param		array			$limits			List of offset and limit
	 *	@param		array			$groupings		List of columns or aliases of selected fields to group by
	 *	@param		array			$having			Map of conditions to apply after grouping, keys: functions (eg. COUNT(*)), columns or aliases
	 *	@return		array<int,string|int|float|bool|array|object|NULL>	List of column values
	 *	@throws		RangeException					If column is empty
	 *	@throws		DomainException					If column is not a table column
	 */
	public function getColumnOfAllByConditions( string $column, array $conditions = [], array $orders = [], array $limits = [], array $groupings = [], array $having = [] ): array
	{
		/** @var string $column */
		$column	= $this->checkField( $column, TRUE );
		$list	= [];
		foreach( $this->reader->find( [$column], $conditions, $orders, $limits, $groupings, $having ) as $row )
			$list[]	= $this->getFieldFromResult( $row, $column, FALSE );
		return $list;
	}

	/**
	 *	Returns some columns of all rows found by conditions.
	 *	Each row is reduced to the given columns, as array or object, depending on fetch mode.
	 *	Rows of entity fetch modes are reduced to anonymous objects.
	 *	@access		public
	 *	@param		string[]		$columns		List of columns to return, at least one, "*" for all
	 *	@param		array			$conditions		Map of conditions to include in SQL query
	 *	@param		array			$orders			Map of orders to include in SQL query
	 *	@param		array			$limits			List of offset and limit
	 *	@param		array			$groupings		List of columns or aliases of selected fields to group by
	 *	@param		array			$having			Map of conditions to apply after grouping, keys: functions (eg. COUNT(*)), columns or aliases
	 *	@return		array<int,array|object>			List of reduced rows
	 *	@throws		RangeException					If no column is given or a column is empty
	 *	@throws		DomainException					If a column is not a table column
	 */
	public function getColumnsOfAllByConditions( array $columns, array $conditions = [], array $orders = [], array $limits = [], array $groupings = [], array $having = [] ): array
	{
		$columns	= $this->checkFields( $columns );
		$list		= [];
		foreach( $this->reader->find( $columns, $conditions, $orders, $limits, $groupings, $having ) as $row )
			$list[]	= $this->getPartialRowFromResult( $row, $columns );
		return $list;
	}

	/**
	 *	Returns list of distinct column values.
	 *	@access		public
	 *	@param		string			$column			Column to get distinct values for
	 *	@param		array			$conditions		Map of Conditions to include in SQL Query, default: none
	 *	@param		array			$orders			Map of Orders to include in SQL Query
	 *	@param		array			$limits			List of Limits to include in SQL Query
	 *	@return		array			List of distinct column values
	 */
	public function getDistinct( string $column, array $conditions = [], array $orders = [], array $limits = [] ): array
	{
		return $this->reader->getDistinctColumnValues( $column, $conditions, $orders, $limits );
	}

	/**
	 *	Returns set fetch mode.
	 *	@return		int
	 */
	public function getFetchMode(): int
	{
		return $this->reader->getFetchMode();
	}

	/**
	 *	Returns value of a single column of a row by ID.
	 *	Uses cache, like get().
	 *	@access		public
	 *	@param		int|string		$id				ID to focus on
	 *	@param		string			$field			Column to return value of
	 *	@return		string|int|float|bool|array|object|NULL		Column value, NULL if not found
	 *	@throws		RangeException					If field is empty
	 *	@throws		DomainException					If field is not a table column
	 */
	public function getField( int|string $id, string $field ): string|int|float|bool|array|object|NULL
	{
		/** @var string $field */
		$field	= $this->checkField( $field, TRUE );
		/** @var object|array|NULL $data */
		$data	= $this->get( $id );
		return $this->getFieldFromResult( $data, $field, FALSE );
	}

	/**
	 *	Returns value of a single column of first row selected by index.
	 *	@access		public
	 *	@param		string					$field			Column to return value of
	 *	@param		string					$key			Index key
	 *	@param		float|array|int|string	$value			Value(s) of index
	 *	@param		array					$orders			Map of orders to include in SQL query
	 *	@param		boolean					$strict			Flag: throw exception if nothing found (default: FALSE)
	 *	@return		string|int|float|bool|array|object|NULL		Column value, NULL if not found
	 *	@throws		RangeException			If field is empty
	 *	@throws		DomainException			If field is not a table column
	 *	@throws		DomainException			If key is neither an index nor the primary key
	 *	@throws		RangeException			In strict mode, if nothing found
	 */
	public function getFirstFieldByIndex( string $field, string $key, float|array|int|string $value, array $orders = [], bool $strict = FALSE ): string|int|float|bool|array|object|NULL
	{
		return $this->getFirstFieldByIndices( $field, [$key => $value], $orders, $strict );
	}

	/**
	 *	Returns value of a single column of first row selected by indices.
	 *	@access		public
	 *	@param		string			$field			Column to return value of
	 *	@param		array			$indices		Map of index keys and values
	 *	@param		array			$orders			Map of orders to include in SQL query
	 *	@param		boolean			$strict			Flag: throw exception if nothing found (default: FALSE)
	 *	@return		string|int|float|bool|array|object|NULL		Column value, NULL if not found
	 *	@throws		RangeException			If field is empty
	 *	@throws		DomainException			If field is not a table column
	 *	@throws		RangeException			If index map is empty
	 *	@throws		DomainException			If a key is neither an index nor the primary key
	 *	@throws		RangeException			In strict mode, if nothing found
	 */
	public function getFirstFieldByIndices( string $field, array $indices, array $orders = [], bool $strict = FALSE ): string|int|float|bool|array|object|NULL
	{
		/** @var string $field */
		$field	= $this->checkField( $field, TRUE );
		$row	= $this->getFirstRowByIndices( $indices, $orders, [$field] );
		return $this->getFieldFromResult( $row, $field, $strict );
	}

	/**
	 *	Returns some columns of first row selected by index.
	 *	The row is reduced to the given columns, as array or object, depending on fetch mode.
	 *	@access		public
	 *	@param		string[]				$fields			List of columns to return, at least one, "*" for all
	 *	@param		string					$key			Index key
	 *	@param		float|array|int|string	$value			Value(s) of index
	 *	@param		array					$orders			Map of orders to include in SQL query
	 *	@param		boolean					$strict			Flag: throw exception if nothing found (default: FALSE)
	 *	@return		array|object|NULL		Reduced row, NULL if not found
	 *	@throws		RangeException			If no field is given or a field is empty
	 *	@throws		DomainException			If a field is not a table column
	 *	@throws		DomainException			If key is neither an index nor the primary key
	 *	@throws		RangeException			In strict mode, if nothing found
	 */
	public function getFirstFieldsByIndex( array $fields, string $key, float|array|int|string $value, array $orders = [], bool $strict = FALSE ): array|object|NULL
	{
		return $this->getFirstFieldsByIndices( $fields, [$key => $value], $orders, $strict );
	}

	/**
	 *	Returns some columns of first row selected by indices.
	 *	The row is reduced to the given columns, as array or object, depending on fetch mode.
	 *	@access		public
	 *	@param		string[]		$fields			List of columns to return, at least one, "*" for all
	 *	@param		array			$indices		Map of index keys and values
	 *	@param		array			$orders			Map of orders to include in SQL query
	 *	@param		boolean			$strict			Flag: throw exception if nothing found (default: FALSE)
	 *	@return		array|object|NULL		Reduced row, NULL if not found
	 *	@throws		RangeException			If no field is given or a field is empty
	 *	@throws		DomainException			If a field is not a table column
	 *	@throws		RangeException			If index map is empty
	 *	@throws		DomainException			If a key is neither an index nor the primary key
	 *	@throws		RangeException			In strict mode, if nothing found
	 */
	public function getFirstFieldsByIndices( array $fields, array $indices, array $orders = [], bool $strict = FALSE ): array|object|NULL
	{
		$fields	= $this->checkFields( $fields );
		$row	= $this->getFirstRowByIndices( $indices, $orders, $fields );
		if( NULL === $row ){
			if( $strict )
				throw new RangeException( 'Result is empty' );
			return NULL;
		}
		return $this->getPartialRowFromResult( $row, $fields );
	}

	/**
	 *	Returns list of columns to be JSON-decoded on fetch.
	 *	@access		public
	 *	@return		string[]
	 */
	public function getJsonColumns(): array
	{
		return $this->reader->getJsonColumns();
	}

	/**
	 *	Returns list of columns to be decoded into DateTime objects on fetch.
	 *	@access		public
	 *	@return		string[]
	 */
	public function getDateTimeColumns(): array
	{
		return $this->reader->getDateTimeColumns();
	}

	/**
	 *	Returns list of table index columns.
	 *	@access		public
	 *	@return		array
	 */
	public function getIndices(): array
	{
		return $this->reader->getIndices();
	}

	/**
	 *	Returns last statement.
	 *	@access		public
	 *	@return		?string
	 */
	public function getLastQuery(): ?string
	{
		return $this->reader->getLastQuery();
	}

	/**
	 *	Returns table name with or without index.
	 *	@access		public
	 *	@param		boolean			$prefixed		Flag: return table name with prefix
	 *	@return		string			Table name with or without prefix
	 */
	public function getName( bool $prefixed = TRUE ): string
	{
		if( $prefixed )
			return $this->prefix.$this->name;
		return $this->name;
	}

	/**
	 *	Returns primary key columns name of table.
	 *	@access		public
	 *	@return		string			Primary key column name
	 */
	public function getPrimaryKey(): string
	{
		return $this->reader->getPrimaryKey();
	}

	/**
	 *	Indicates whether a table row is existing by ID.
	 *	@param		int|string		$id				ID to focus on
	 *	@return		boolean
	 */
	public function has( int|string $id ): bool
	{
		try{
			if( $this->cache->has( $this->cacheKey.$id ) )
				return TRUE;
		}
		catch( SimpleCacheInvalidArgumentException ){}

		$this->reader->focusPrimary( $id );
		$result	= $this->reader->has();
		$this->reader->defocus();
		return $result;
	}

	/**
	 *	Indicates whether a table row is existing by index.
	 *	@access		public
	 *	@param		string					$key			Key of Index
	 *	@param		float|array|int|string	$value			Value(s) of Index
	 *	@return		boolean
	 */
	public function hasByIndex( string $key, float|array|int|string $value ): bool
	{
		return (bool) $this->getByIndex( $key, $value );
	}

	/**
	 *	Indicates whether a Table Row is existing by a Map of Indices.
	 *	@access		public
	 *	@param		array			$indices		Map of Index Keys and Values
	 *	@return		boolean
	 */
	public function hasByIndices( array $indices ): bool
	{
		return (bool) $this->getByIndices( $indices );
	}

	/**
	 *	Returns Data of single Line by ID.
	 *	@access		public
	 *	@param		int|string		$id				ID to focus on
	 *	@return		boolean
	 */
	public function remove( int|string $id ): bool
	{
		$this->reader->focusPrimary( $id );
		$this->writer->focusPrimary( $id );
		$result	= FALSE;
		/** @var array $found */
		$found	= $this->reader->get( FALSE );
		if( 1 === count( $found ) ){
			$this->writer->delete();
			$result	= TRUE;
		}
		$this->reader->defocus();
		$this->writer->defocus();
		try{
			$this->cache->delete( $this->cacheKey.$id );
		}
		catch( SimpleCacheInvalidArgumentException ){}

		return $result;
	}

	/**
	 *	Removes entries selected by index.
	 *	@access		public
	 *	@param		string					$key			Key of Index
	 *	@param		float|array|int|string	$value			Value(s) of Index
	 *	@return		integer
	 *	@throws		DomainException			if given column is not a defined column
	 */
	public function removeByIndex( string $key, float|array|int|string $value ): int
	{
		return $this->removeByFocusedIndices( [$key => $value] );
	}

	/**
	 *	Removes entries selected by index.
	 *	@access		public
	 *	@param		array			$indices		Map of Index Keys and Values
	 *	@return		integer			Number of removed entries
	 *	@throws		DomainException	if a given column is not a defined column
	 */
	public function removeByIndices( array $indices ): int
	{
		$this->checkIndices( $indices, TRUE, TRUE, TRUE );
		return $this->removeByFocusedIndices( $indices );
	}

	/**
	 *	Save entity object
	 *	@param		object		$entity
	 *	@param		bool		$stripTags
	 *	@return		bool
	 *	@throws		ReflectionException
	 */
	public function save( object $entity, bool $stripTags = TRUE ): bool
	{
		$entityClass	= get_class( $entity );
		if( NULL !== $this->fetchEntityClass && $entityClass !== $this->fetchEntityClass )
			throw new InvalidArgumentException( vsprintf( 'Entity class (%s) mismatching table defined entity class (%s)', [
				$entityClass,
				$this->fetchEntityClass,
			] ) );
		if( NULL !== $this->fetchEntityObject && $entityClass !== get_class( $this->fetchEntityObject ) )
			throw new InvalidArgumentException( vsprintf( 'Entity class (%s) mismatching table defined entity class (%s)', [
				$entityClass,
				get_class( $this->fetchEntityObject ),
			] ) );
		$reflection	= new ReflectionObject( $entity );
		$property	= $reflection->getProperty( $this->primaryKey );
		/** @var int|string $id */
		$id			= $property->getValue( $entity );
		return 0 !== $this->edit( $id, $entity, $stripTags );
	}

	/**
	 *	@param		SimpleCacheInterface		$cache
	 *	@return		self
	 */
	public function setCache( SimpleCacheInterface $cache ): self
	{
		$this->cache	= $cache;
		return $this;
	}

	/**
	 *	Sets fetch mode.
	 *	Mode is a mandatory integer representing a PDO fetch mode.
	 *	@access		public
	 *	@param		integer		$mode			PDO fetch mode
	 *	@see		https://php.net/manual/en/pdo.constants.php
	 *	@return		self
	 */
	public function setFetchMode( int $mode ): self
	{
		$this->fetchMode	= $mode;
		$this->reader->setFetchMode( $this->fetchMode );
		return $this;
	}

	/**
	 *	@access		public
	 * 	@param		string|NULL		$className
	 *	@return		self
	 */
	public function setFetchEntityClass( ?string $className ): self
	{
		$this->fetchEntityClass	= $className;
		$this->reader->setFetchEntityClass( $this->fetchEntityClass );
		return $this;
	}

	/**
	 *	@access		public
	 *	@param		object|NULL		$object
	 *	@return		self
	 */
	public function setFetchEntityObject( ?object $object ): self
	{
		$this->fetchEntityObject	= $object;
		$this->reader->setFetchEntityObject( $this->fetchEntityObject );
		return $this;
	}

	/**
	 *	Sets list of columns to be transparently JSON-decoded on fetch.
	 *	Values are JSON-encoded automatically on write for any column given an array
	 *	or object value, no matter this list - it only controls decoding on read.
	 *	@access		public
	 *	@param		string[]		$columns		List of column names
	 *	@return		self
	 *	@throws		DomainException					if a given column is not an existing column
	 */
	public function setJsonColumns( array $columns ): self
	{
		$this->jsonColumns	= $columns;
		$this->reader->setJsonColumns( $this->jsonColumns );
		return $this;
	}

	/**
	 *	Sets list of columns to be transparently decoded into DateTime objects on fetch.
	 *	Values are encoded automatically on write for any column given a DateTimeInterface
	 *	value, no matter this list - it only controls decoding on read.
	 *	@access		public
	 *	@param		string[]		$columns		List of column names
	 *	@return		self
	 *	@throws		DomainException					if a given column is not an existing column
	 */
	public function setDateTimeColumns( array $columns ): self
	{
		$this->dateTimeColumns	= $columns;
		$this->reader->setDateTimeColumns( $this->dateTimeColumns );
		return $this;
	}

/*	public function setUndoStorage( $storage ): self
	{
		$this->table->setUndoStorage( $storage );
		return $this;
	}*/

	/**
	 *	Removes all data and resets incremental counter.
	 *	Removes all entries from cache, if caching is enabled - which needs to read all IDs before.
	 *	Note: This method does not return the number of removed rows.
	 *	@access		public
	 *	@return		static
	 *	@see		https://dev.mysql.com/doc/refman/4.1/en/truncate.html
	 */
	public function truncate(): static
	{
		$ids	= $this->isCaching() ? $this->reader->getDistinctColumnValues( $this->primaryKey ) : [];
		$this->writer->truncate();
		$this->removeFromCache( $ids );
		return $this;
	}

	//  --  PROTECTED  --  //

	/**
	 *	Indicates whether a requested field is a table column.
	 *	Returns trimmed field key if found, otherwise FALSE if not a string or not a table column.
	 *	Returns FALSE if empty and mandatory, otherwise NULL.
	 *	In strict mode exceptions will be thrown if field is not a string, empty but mandatory or not a table column.
	 *	@access		protected
	 *	@param		string			$field			Table Column to check for existence
	 *	@param		boolean			$mandatory		Force a value, otherwise return NULL or throw exception in strict mode
	 *	@param		boolean			$strict			Strict mode (default): throw exception instead of returning FALSE or NULL
	 *	@return		string|NULL|FALSE				Trimmed Field name if found, NULL otherwise or exception in strict mode
	 *	@throws		InvalidArgumentException		in strict mode if field is not a string and strict mode is on
	 *	@throws		RangeException					in strict mode if field is empty but mandatory
	 *	@throws		DomainException					in strict mode if field is not a table column
	 */
	protected function checkField( string $field, bool $mandatory = FALSE, bool $strict = TRUE ): bool|string|null
	{
		$field	= trim( $field );
		if( 0 === strlen( $field ) ){
			if( $mandatory ){
				if( !$strict )
					return FALSE;
				throw new RangeException( 'Field must have a value' );
			}
			return NULL;
		}
		if( !in_array( $field, $this->columns, TRUE ) ){
			if( !$strict )
				return FALSE;
			$message	= 'Field "%s" is not an existing column of table %s';
			throw new DomainException( sprintf( $message, $field, $this->getName() ) );
		}
		return $field;
	}

	/**
	 *	Indicates whether a given map of indices is valid.
	 *	Returns map if valid or FALSE if not an array or empty but mandatory.
	 *	In strict mode exceptions will be thrown if map is not an array or empty but mandatory.
	 *	FYI: The next logical check - if index keys are valid columns and noted indices - is done by used table reader class.
	 *	@access		protected
	 *	@param		array			$indices		Map of Index Keys and Values
	 *	@param		boolean			$mandatory		Force at least one pair, otherwise return FALSE or throw exception in strict mode
	 *	@param		boolean			$strict			Strict mode (default): throw exception instead of returning FALSE
	 *	@param		boolean			$withPrimaryKey	Flag: include table primary key within index list
	 *	@return		array|boolean	Map if valid, FALSE otherwise or exceptions in strict mode
	 *	@throws		InvalidArgumentException		in strict mode if field is not a string
	 *	@throws		RangeException					in strict mode if field is empty but mandatory
	 *	@throws		DomainException					in strict mode if field is not an index
	 */
	protected function checkIndices( array $indices, bool $mandatory = FALSE, bool $strict = TRUE, bool $withPrimaryKey = FALSE ): bool|array
	{
		if( 0 === count( $indices ) ){
			if( $mandatory ){
				if( !$strict )
					return FALSE;
				throw new RangeException( 'Index map must have at least one pair' );
			}
		}

		$list		= [];
		$indexList	= $this->reader->getIndices( $withPrimaryKey );
		foreach( $indices as $index => $value ){
			if( !in_array( $index, $indexList, TRUE ) ){
				if( $strict )
					throw new DomainException( 'Column "'.$index.'" is not an index' );
				return FALSE;
			}
			$list[$index]	= $value;
		}
		return $list;
	}

	/**
	 *	Validates a list of fields to select, which must not be empty.
	 *	Fields must be table columns or "*" for all columns, so they are safe to be used in queries.
	 *	@access		protected
	 *	@param		array		$fields			List of fields to check
	 *	@return		string[]	List of trimmed fields
	 *	@throws		RangeException				If list is empty or a field is empty
	 *	@throws		DomainException				If a field is not a table column
	 */
	protected function checkFields( array $fields ): array
	{
		if( [] === $fields )
			throw new RangeException( 'At least one field must be given' );
		$list	= [];
		foreach( $fields as $field ){
			$field	= is_string( $field ) ? trim( $field ) : '';
			if( '*' !== $field )
				//  strict and mandatory: returns the field or throws
				$field	= (string) $this->checkField( $field, TRUE );
			$list[]	= $field;
		}
		return $list;
	}

	/**
	 *	Returns any fields or one field from a query result.
	 *	@access		protected
	 *	@param		object|array|null			$result			Query result as array or object
	 *	@param		string						$field			Field to return value of
	 *	@param		boolean						$strict			Flag: throw exception if result is empty
	 *	@return		string|int|float|bool|array|object|NULL	Field value, decoded if JSON or DateTime column
	 *	@throws		RangeException				If given result list is empty
	 *	@throws		DomainException				If requested field is not a table column
	 *	@throws		RangeException				If requested field is not within result fields
	 */
	protected function getFieldFromResult( object|array|null $result, string $field, bool $strict = TRUE ): string|int|float|bool|array|object|NULL
	{
		if( is_null( $result ) || is_array( $result ) && 0 === count( $result ) ){
			if( $strict )
				throw new RangeException( 'Result is empty' );
			return NULL;
		}
		if( 1 === preg_match( '/^(.+) AS (.+)$/i', $field, $matches ) ){
			if( in_array( $matches[2], $this->columns, TRUE ) )
				throw new DomainException( 'Field "'.$field.'" is not possible since '.$matches[2].' is a column' );
			$field	= $matches[2];
		}
		else if( !in_array( $field, $this->columns, TRUE ) )
			throw new DomainException( 'Field "'.$field.'" is not an existing column' );

		if( is_object( $result ) ){
			if( !property_exists( $result, $field ) )
				throw new RangeException( 'Field "'.$field.'" is not an column of result set' );
			/** @var array<string,string|int|float|bool|array|object|NULL> $values */
			$values	= get_object_vars( $result );
			return $values[$field];
		}

		//  not isset(), since a column value can be NULL
		if( !array_key_exists( $field, $result ) )
			throw new RangeException( 'Field "'.$field.'" is not an column of result set' );
		/** @var string|int|float|bool|array|object|NULL $value */
		$value	= $result[$field];
		return $value;
	}

	/**
	 *	Returns any fields from a query result.
	 *	@access		protected
	 *	@param		object|array|null			$result			Query result as array or object
	 *	@param		string[]					$fields			List of fields
	 *	@param		boolean						$strict			Flag: throw exception if result is empty
	 *	@return		string|int|float|bool|array|object|NULL	Structure depending on result and field list length
	 *	@throws		InvalidArgumentException		If given fields list is neither a list nor a string
	 *	@throws		RangeException					If given result list is empty
	 *	@throws		DomainException					If requested field is not a table column
	 *	@throws		RangeException					If requested field is not within result fields
	 */
	protected function getFieldsFromResult( object|array|null $result, array $fields = [], bool $strict = TRUE ): float|object|int|bool|array|string|NULL
	{
		if( 0 === count( $fields ) )
			return $result;
		if( 1 === count( $fields ) )
			return $this->getFieldFromResult( $result, current( $fields ), $strict );

		if( is_null( $result ) || is_array( $result ) && 0 === count( $result ) ){
			if( $strict )
				throw new RangeException( 'Result is empty' );
			return [];
		}
		return $this->getPartialRowFromResult( $result, $fields );
	}

	/**
	 *	Reduces a query result row to the given fields, keeping its structure (array or object).
	 *	Fields can be columns, aliased columns ("column AS alias") or "*" for all columns.
	 *	@access		protected
	 *	@param		object|array		$result			Query result row as array or object
	 *	@param		string[]			$fields			List of fields
	 *	@return		array|object		Reduced row, objects are reduced to anonymous objects
	 *	@throws		DomainException		If requested field is not a table column
	 *	@throws		RangeException		If requested field is not within result fields
	 */
	protected function getPartialRowFromResult( object|array $result, array $fields ): array|object
	{
		foreach( $fields as $nr => $field )
			if( $field === '*' )
				array_splice( $fields, $nr, 1, $this->columns );

		foreach( $fields as $nr => $field ){
			if( 1 === preg_match( '/^(.+) AS (.+)$/i', $field, $matches ) ){
				if( in_array( $matches[2], $this->columns, TRUE ) )
					throw new DomainException( 'Field "'.$field.'" is not possible since '.$matches[2].' is a column' );
				$fields[$nr]	= $matches[2];
			}
			else if( !in_array( $field, $this->columns, TRUE ) )
				throw new DomainException( 'Field "'.$field.'" is not an existing column' );
		}

		if( is_object( $result ) ) {
			$map = (object)[];
			foreach( $fields as $field ){
				if( !property_exists( $result, $field ) )
					throw new RangeException( 'Field "'.$field.'" is not an column of result set' );
				$values	= get_object_vars( $result );
				$map->$field	= $values[$field];
			}
			return $map;
		}

		$list	= [];
		foreach( $fields as $field ){
			//  not isset(), since a column value can be NULL
			if( !array_key_exists( $field, $result ) )
				throw new RangeException( 'Field "'.$field.'" is not an column of result set' );
			$list[$field]	= $result[$field];
		}
		return $list;
	}

	/**
	 *	In INSERT on a table with AUTOINCREMENT primary key, entity data must not have primary key value from entity default (0).
	 *	Thus, the primary key pair will be removed, if no sane value is set.
	 *	@param		object|array		$data		Reference to entity object or data array
	 *	@return		void
	 * 	@deprecated not needed anymore, done on insert and update in table writer
	 */
	protected function removePrimaryKeyValueOnInsertIfAutoIncrement( object|array & $data ): void
	{
		if( !$this->autoIncrementPrimaryKey )
			return;
		if( is_object( $data ) ){
			/** @var stdClass $data */
			if( property_exists( $data, $this->primaryKey ) && isset( $data->{$this->primaryKey} ) )
				if( '0' === (string) $data->{$this->primaryKey} )
					unset( $data->{$this->primaryKey} );
		} else {
			if( array_key_exists( $this->primaryKey, $data ) )
				if( '0' === (string) $data[$this->primaryKey] )
					unset( $data[$this->primaryKey] );
		}
	}

	/**
	 *	@access		protected
	 *	@return		self
	 *	@throws		ReflectionException
	 */
	protected function setupCache(): self
	{
		//  static (not self), so subclasses can set their own cache defaults
		if( static::$cacheInstance instanceof SimpleCacheInterface )
			$this->cache	= static::$cacheInstance;
		else{
			$cacheFactory	= new ObjectFactory( [static::$cacheResource] );
			/** @var SimpleCacheInterface $cacheInstance */
			/** @noinspection PhpUnhandledExceptionInspection */
			$cacheInstance	= $cacheFactory->create( static::$cacheClass );
			$this->cache	= $cacheInstance;
		}
		$this->cacheKey	= 'db.'.$this->prefix.$this->name.'.';
		return $this;
	}

	/**
	 *	@access		protected
	 *	@param		Connection|PDO			$dbc		PDO database connection object
	 *	@param		string|NULL			$prefix		Table name prefix
	 *	@param		int|string|NULL		$id			ID to focus on
	 *	@return		self
	 */
	protected function setDatabase( Connection|PDO $dbc, ?string $prefix = NULL, int|string|null $id = NULL ): self
	{
		$this->dbc		= $dbc;
		$this->prefix	= (string) $prefix;
		$this->reader	= new TableReader(
			$dbc,
			$this->prefix . $this->name,
			$this->columns,
			$this->primaryKey,
			$id
		);
		$this->writer	= new TableWriter(
			$dbc,
			$this->prefix . $this->name,
			$this->columns,
			$this->primaryKey,
			$id
		);

		if( 0 !== $this->fetchMode )
			$this->reader->setFetchMode($this->fetchMode);
		if( NULL !== $this->fetchEntityClass )
			$this->reader->setFetchEntityClass( $this->fetchEntityClass );
		if( NULL !== $this->fetchEntityObject )
			$this->reader->setFetchEntityObject( $this->fetchEntityObject );

		$this->reader->setIndices( $this->indices );
		$this->reader->setGeneratedColumns( $this->generated );
		$this->reader->setJsonColumns( $this->jsonColumns );
		$this->reader->setDateTimeColumns( $this->dateTimeColumns );

		$this->writer->setIndices( $this->indices );
		$this->writer->setGeneratedColumns( $this->generated );
		$this->writer->setAutoIncrementPrimaryKey( $this->autoIncrementPrimaryKey );
		return $this;
	}

	//  --  PRIVATE  --  //

	private function checkTableSetup(): void
	{
		if( '' === trim( $this->name ) )
			throw new RuntimeException( 'No table name set' );
		if( [] === $this->columns )
			throw new RuntimeException( 'No table columns set' );
	}

	/**
	 *	Returns first row selected by indices (including primary key), reduced to given fields.
	 *	@param		array		$indices		Map of index keys and values
	 *	@param		array		$orders			Map of orders to include in SQL query
	 *	@param		string[]	$fields			List of validated fields to select
	 *	@return		object|array|NULL
	 *	@throws		RangeException				If index map is empty
	 *	@throws		DomainException				If a key is neither an index nor the primary key
	 */
	private function getFirstRowByIndices( array $indices, array $orders, array $fields ): object|array|NULL
	{
		$this->checkIndices( $indices, TRUE, TRUE, TRUE );
		foreach( $indices as $key => $value )
			$this->reader->focusIndex( $key, $value );
		$fields	= in_array( '*', $fields, TRUE ) ? [] : $fields;
		try{
			return $this->reader->get( TRUE, $orders, [], $fields );
		}
		finally{
			$this->reader->defocus();
		}
	}

	/**
	 *	Removes entries selected by indices (including primary key) and their cache entries.
	 *	IDs are read independent of fetch mode, since rows of entity fetch modes may not reveal them.
	 *	@param		array		$indices		Map of index keys and values
	 *	@return		int			Number of removed entries
	 *	@throws		DomainException				If a key is neither an index nor the primary key
	 */
	private function removeByFocusedIndices( array $indices ): int
	{
		foreach( $indices as $key => $value )
			$this->writer->focusIndex( $key, $value );
		try{
			$ids	= $this->reader->getDistinctColumnValues( $this->primaryKey, $indices );
			if( [] === $ids )
				return 0;
			$number	= $this->writer->delete();
		}
		finally{
			$this->writer->defocus();
		}
		$this->removeFromCache( $ids );
		return $number;
	}

	/**
	 *	Indicates whether entries are cached, ie. the cache is not a no-op adapter.
	 *	@return		bool
	 */
	private function isCaching(): bool
	{
		return !$this->cache instanceof NoopCache;
	}

	/**
	 *	Removes entries from cache by their IDs, treating an invalid cache key as nothing to remove.
	 *	@param		array		$ids			List of primary key values
	 *	@return		void
	 */
	private function removeFromCache( array $ids ): void
	{
		foreach( $ids as $id ){
			try{
				$this->cache->delete( $this->cacheKey.( is_scalar( $id ) ? $id : '' ) );
			}
			catch( SimpleCacheInvalidArgumentException ){}
		}
	}
}
