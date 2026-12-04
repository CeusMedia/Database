<?php /** @noinspection PhpMultipleClassDeclarationsInspection */
/** @noinspection PhpUnused */

declare(strict_types=1);

namespace CeusMedia\Database\PDO\Table;

use CeusMedia\Database\PDO\Connection;
use DateTimeInterface;
use DomainException;
use InvalidArgumentException;
use PDO;
use PDOStatement;
use RangeException;
use RuntimeException;

/**
 *	Base of table reader and writer: columns, indices, focus and rendering of conditions.
 */
abstract class Abstraction
{
	/**	@var	string[]	ALLOWED_CONDITION_FUNCTIONS		Whitelisted SQL functions allowed as function condition keys */
	protected const ALLOWED_CONDITION_FUNCTIONS	= ['COUNT', 'SUM', 'AVG', 'MIN', 'MAX'];

	/**	@var	string		PATTERN_CONDITION_FUNCTION			Pattern of a function condition key, eg. "COUNT(*)" or "SUM(amount)" */
	protected const PATTERN_CONDITION_FUNCTION		= '/^([a-zA-Z]+)\(\s*(\*|[a-zA-Z0-9_]+)\s*\)$/';

	/**	@var	string		PATTERN_FIELD_ALIAS					Pattern of an aliased field, eg. "label AS title" or "COUNT(*) AS number" */
	protected const PATTERN_FIELD_ALIAS				= '/^(.+?)\s+AS\s+(.+)$/i';

	/**	@var	string		PATTERN_ALIAS						Pattern of a valid alias name */
	protected const PATTERN_ALIAS					= '/^[a-zA-Z_][a-zA-Z0-9_]*$/';

	/**	@var	string		PATTERN_HAVING_STRING				Pattern of a having condition given as string, eg. "COUNT(*) > 5" */
	protected const PATTERN_HAVING_STRING			= '/^\s*([a-zA-Z]+\(\s*(?:\*|[a-zA-Z0-9_]+)\s*\)|[a-zA-Z0-9_]+)\s*(<=|>=|!=|<>|=|<|>)\s*(.+?)\s*$/';

	/**	@var	int							$defaultFetchMode	Default fetch mode, can be set statically */
	public static int $defaultFetchMode		= PDO::FETCH_ASSOC;

	/**	@var	Connection|PDO					$dbc				Database connection resource object */
	protected Connection|PDO $dbc;

	/**	@var	array						$columns			List of table columns */
	protected array $columns;

	/**	@var	array						$indices			List of indices of table */
	protected array $indices				= [];

	/** @var	array						$generated			List of generated columns */
	protected array $generated				= [];

	/**	@var	array						$focusedIndices		List of focused indices */
	protected array $focusedIndices			= [];

	/**	@var	string						$primaryKey			Primary key of this table */
	protected string $primaryKey;

	/**	@var	string						$tableName			Name of this table */
	protected string $tableName;

	/**	@var	int							$fetchMode			Name of this table */
	protected int $fetchMode;

	/**	@var	string|NULL					$fetchEntityClass	Entity class name for PDO fetch mode FETCH_CLASS */
	protected ?string $fetchEntityClass		= NULL;

	/**	@var	object|NULL					$fetchEntityObject	Entity object for PDO fetch mode FETCH_INTO */
	protected ?object $fetchEntityObject	= NULL;

	/**	@var	bool						$autoIncrementPrimaryKey */
	protected bool $autoIncrementPrimaryKey	= TRUE;

	/**
	 *	Constructor.
	 *
	 *	@access		public
	 *	@param		Connection|PDO	$dbc			Database connection resource object
	 *	@param		string			$tableName		Table name
	 *	@param		array			$columns		List of table columns
	 *	@param		string			$primaryKey		Name of the primary key of this table
	 *	@param		int|string|NULL	$focus			Focused primary key on start up
	 *	@return		void
	 */
	public function __construct( Connection|PDO $dbc, string $tableName, array $columns, string $primaryKey, int|string|null $focus = NULL )
	{
		$this->setDbConnection( $dbc );
		$this->setTableName( $tableName );
		$this->setColumns( $columns );
		$this->setPrimaryKey( $primaryKey );
		$this->setFetchMode( static::$defaultFetchMode );
		$this->defocus();
		if( NULL !== $focus )
			$this->focusPrimary( $focus );
	}

	/**
	 *	Deleting current focus on indices (including primary key).
	 *	@access		public
	 *	@param		boolean		$primaryOnly		Flag: delete focus on primary key only
	 *	@return		boolean
	 */
	public function defocus( bool $primaryOnly = FALSE ): bool
	{
		if( 0 === count( $this->focusedIndices ) )
			return FALSE;
		if( $primaryOnly ){
			if( !array_key_exists( $this->primaryKey, $this->focusedIndices ) )
				return FALSE;
			unset( $this->focusedIndices[$this->primaryKey] );
			return TRUE;
		}
		$this->focusedIndices = [];
		return TRUE;
	}

	/**
	 *	Setting focus on an index.
	 *	@access		public
	 *	@param		string					$column			Index column name
	 *	@param		string|int|float|array	$value			Index to focus on
	 *	@return		self
	 *	@throws		DomainException				if given column is not a defined indexed column
	 */
	public function focusIndex( string $column, string|int|float|array $value ): self
	{
		//  check column name
		if( !in_array( $column, $this->indices, TRUE ) && $column !== $this->primaryKey )
			throw new DomainException( 'Column "'.$column.'" is neither an index nor primary key and cannot be focused' );
		//  set Focus
		$this->focusedIndices[$column] = $value;
		return $this;
	}

	/**
	 *	Setting focus on a primary key ID.
	 *	@access		public
	 *	@param		int|string	$id				Primary key ID to focus on
	 *	@param		bool		$clearIndices	Flag: clear all previously focuses indices
	 *	@return		static
	 */
	public function focusPrimary( int|string $id, bool $clearIndices = TRUE ): static
	{
		if( $clearIndices )
			$this->focusedIndices	= [];
		$this->focusedIndices[$this->primaryKey] = $id;
		return $this;
	}

	/**
	 *	Returns a list of all table columns.
	 *	@access		public
	 *	@return		array
	 */
	public function getColumns(): array
	{
		return $this->columns;
	}

	/**
	 *	Returns reference the database connection.
	 *	@access		public
	 *	@return		Connection|PDO
	 */
	public function getDBConnection(): Connection|PDO
	{
		return $this->dbc;
	}

	/**
	 *	Returns set fetch mode.
	 *	@access		public
	 *	@return		integer		$fetchMode		Currently set fetch mode
	 */
	public function getFetchMode(): int
	{
		return $this->fetchMode;
	}

	/**
	 *	@return		string|NULL
	 */
	public function getFetchEntityClass(): ?string
	{
		return $this->fetchEntityClass;
	}

	/**
	 *	@return		object|NULL
	 */
	public function getFetchEntityObject(): ?object
	{
		return $this->fetchEntityObject;
	}

	/**
	 *	Returns current primary focus or index focuses.
	 *	@access		public
	 *	@return		array
	 */
	public function getFocus(): array
	{
		return $this->focusedIndices;
	}

	/**
	 *	Returns all Indices of this table.
	 *	By default, only indices meant to be foreign keys are returned.
	 *	Setting parameter "withPrimaryKey" to TRUE will include primary key as well.
	 *	@access		public
	 *	@param		boolean		$withPrimaryKey			Flag: include primary key (default: FALSE)
	 *	@return		array								List of table indices
	 */
	public function getIndices( bool $withPrimaryKey = FALSE ): array
	{
		$indices	= $this->indices;
		if( 0 !== strlen( trim( $this->primaryKey ) ) && $withPrimaryKey )
			array_unshift( $indices, $this->primaryKey );
		return $indices;
	}

	/**
	 *	Returns the latest statement executed, queried or prepared by the connection.
	 *	For statements prepared with placeholders, these are not replaced by bound values.
	 *	@access		public
	 *	@return		?string
	 */
	public function getLastQuery(): ?string
	{
		if( $this->dbc instanceof Connection )
			return $this->dbc->lastQuery;
		return NULL;
	}

	/**
	 *	Returns the name of the primary key column.
	 *	@access		public
	 *	@return		string
	 */
	public function getPrimaryKey(): string
	{
		return $this->primaryKey;
	}

	/**
	 *	Returns the name of the table.
	 *	@access		public
	 *	@return		string
	 */
	public function getTableName(): string
	{
		return $this->tableName;
	}

	/**
	 *	Indicates whether the focus on an index (including primary key) is set.
	 *	@access		public
	 *	@param		?string			$index			...
	 *	@return		boolean
	 */
	public function isFocused( ?string $index = NULL ): bool
	{
		if( 0 === count( $this->focusedIndices ) )
			return FALSE;
		if( !is_null( $index ) && 0 !== strlen( trim( $index ) ) && !array_key_exists( $index, $this->focusedIndices ) )
			return FALSE;
		return TRUE;
	}

	/**
	 *	Mark that primary key values will be created by the database system itself, or not.
	 *	Will remove given primary key values on inserts.
	 *	Enabled by default.
	 *	@param		bool		$switch
	 *	@return		static
	 */
	public function setAutoIncrementPrimaryKey( bool $switch ): static
	{
		$this->autoIncrementPrimaryKey	= $switch;
		return $this;
	}

	/**
	 *	Setting all columns of the table.
	 *	@access		public
	 *	@param		array		$columns		List of table columns
	 *	@return		static
	 *	@throws		RangeException				If given fields list is empty
	 */
	public function setColumns( array $columns ): static
	{
		if( 0 === count( $columns ) )
			throw new RangeException( 'Column array must not be empty' );
		$this->columns = $columns;
		return $this;
	}

	/**
	 *	Setting a reference to a database connection.
	 *	@access		public
	 *	@param		Connection|PDO		$dbc			Database connection resource object
	 *	@return		static
	 */
	public function setDbConnection( Connection|PDO $dbc ): static
	{
		$this->dbc = $dbc;
		return $this;
	}

	/**
	 *	Sets fetch mode.
	 *	Mode is a mandatory integer representing a PDO fetch mode.
	 *	@access		public
	 *	@param		integer		$mode			PDO fetch mode
	 *	@see		https://php.net/manual/en/pdo.constants.php
	 *	@return		static
	 */
	public function setFetchMode( int $mode ): static
	{
		$this->fetchMode	= $mode;
		return $this;
	}

	/**
	 *	@access		public
	 * 	@param		string|NULL		$className
	 *	@return		static
	 */
	public function setFetchEntityClass( ?string $className ): static
	{
		$this->fetchEntityClass	= $className;
		return $this;
	}

	/**
	 *	@access		public
	 *	@param		object|NULL		$object
	 *	@return		static
	 */
	public function setFetchEntityObject( ?object $object ): static
	{
		$this->fetchEntityObject	= $object;
		return $this;
	}

	/**
	 *	Set list of generated columns.
	 *	@param		array			$columns
	 *	@return		static
	 */
	public function setGeneratedColumns( array $columns ): static
	{
		$this->generated	= $columns;
		return $this;
	}

	/**
	 *	Setting all indices of this table.
	 *	@access		public
	 *	@param		array		$indices		List of table indices
	 *	@return		static
	 *	@throws		DomainException				if column in index list is not a column
	 *	@throws		DomainException				if column in index list is already known as primary key
	 */
	public function setIndices( array $indices ): static
	{
		$allColumns	= array_unique( array_merge( $this->columns, $this->generated ) );
		foreach( $indices as $index ){
			if( !in_array( $index, $allColumns, TRUE ) )
				throw new DomainException( 'Column "'.$index.'" is not existing in table "'.$this->tableName.'" and cannot be an index' );
			if( $index === $this->primaryKey )
				throw new DomainException( 'Column "'.$index.'" is already primary key and cannot be an index' );
		}
		$this->indices	= array_unique( $indices );
		return $this;
	}

	/**
	 *	Setting the name of the primary key.
	 *	@access		public
	 *	@param		string		$column		Primary key column of this table
	 *	@throws		RangeException			If given column is empty
	 *	@throws		DomainException			If given column is not a defined column
	 *	@return		static
	 */
	public function setPrimaryKey( string $column ): static
	{
		if( 0 === strlen( trim( $column ) ) )
			throw new RangeException( 'Primary key column cannot be empty' );
		if( !in_array( $column, $this->columns, TRUE ) )
			throw new DomainException( 'Column "'.$column.'" is not existing and can not be primary key' );
		$this->primaryKey = $column;
		return $this;
	}

	/**
	 *	Setting the name of the table.
	 *	@access		public
	 *	@param		string		$tableName		Name of this table
	 *	@throws		RangeException				If given table name is empty
	 *	@return		static
	 */
	public function setTableName( string $tableName ): static
	{
		if( 0 === strlen( trim( $tableName ) ) )
			throw new InvalidArgumentException( 'Table name cannot be empty' );
		$this->tableName = $tableName;
		return $this;
	}

	//  --  PROTECTED  --  //

	/**
	 *	@param		PDOStatement		$statement
	 *	@return		bool
	 */
	protected function applyFetchModeOnStatement( PDOStatement $statement ): bool
	{
		//  FETCH_INTO must be checked before FETCH_CLASS: PDO::FETCH_INTO (9) has
		//  all the bits of PDO::FETCH_CLASS (8) plus one, so "fetchMode & FETCH_CLASS
		//  === FETCH_CLASS" would also be true when the mode is actually FETCH_INTO -
		//  checking FETCH_INTO first and exiting on match avoids ever reaching that
		//  false positive
		if( PDO::FETCH_INTO === ( $this->fetchMode & PDO::FETCH_INTO ) && NULL !== $this->fetchEntityObject )
			return $statement->setFetchMode( $this->fetchMode, $this->fetchEntityObject );
		if( PDO::FETCH_CLASS === ( $this->fetchMode & PDO::FETCH_CLASS ) && NULL !== $this->fetchEntityClass )
			return $statement->setFetchMode( $this->fetchMode, $this->fetchEntityClass );
		return $statement->setFetchMode( $this->fetchMode );
	}

	/**
	 *	Builds and returns WHERE statement component.
	 *	@access		protected
	 *	@param		array		$conditions			Array of conditions
	 *	@param		bool		$usePrimary			Flag: use focused primary key
	 *	@param		bool		$useIndices			Flag: use focused indices
	 *	@param		bool		$allowFunctions		Flag: use focused indices
	 *	@return		string
	 *	@throws		DomainException		if a condition key is neither a readable column nor a function condition
	 *	@throws		DomainException		if a function condition is given but functions are not allowed
	 *	@throws		DomainException		if a function condition key names a function or column that is not whitelisted
	 */
	protected function getConditionQuery( array $conditions = [], bool $usePrimary = TRUE, bool $useIndices = TRUE, bool $allowFunctions = FALSE ): string
	{
		$columnConditions	= [];
		$allReadableColumns	= array_unique( array_merge( $this->columns, $this->generated ) );
		//  iterate all columns
		foreach( $allReadableColumns as $column ){
			//  if condition given (also NULL, which becomes "IS NULL")
			if( array_key_exists( $column, $conditions ) ){
				//  note condition pair
				$columnConditions[$column] = $conditions[$column];
				unset( $conditions[$column] );
			}
		}
		$functionConditions = [];
		//  iterate remaining conditions, which are not readable columns
		foreach( $conditions as $key => $value ){
			//  column key looks like a whitelisted aggregate function call, eg. "COUNT(*)"
			if( 1 === preg_match( self::PATTERN_CONDITION_FUNCTION, (string) $key ) ){
				if( !$allowFunctions )
					throw new DomainException( 'Function condition "'.$key.'" is not allowed here' );
				$functionConditions[$key]	= $value;
				continue;
			}
			//  unknown keys are not ignored, since a mistyped column would remove a filter silently
			throw new DomainException( 'Condition key "'.$key.'" is not a column of table "'.$this->tableName.'"' );
		}

		//  if using primary key & is focused primary
		if( $usePrimary && $this->isFocused( $this->primaryKey ) ){
			//  if primary key is not already in conditions
			if( !array_key_exists( $this->primaryKey, $columnConditions ) )
				//  note primary key pair
				$columnConditions = $this->getFocus();
		}
		//  if using indices
		if( $useIndices && 0 !== count( $this->focusedIndices ) ){
			//  iterate focused indices
			foreach( $this->focusedIndices as $index => $value )
				//  skip primary key
				if( $index !== $this->primaryKey )
					//  if index column is not already in conditions
					if( !array_key_exists( $index, $columnConditions ) )
						//  note index pair
						$columnConditions[$index] = $value;
		}

		//  restart with fresh conditions array
		$conditions = [];

		//  iterate noted column conditions
		foreach( $columnConditions as $column => $value )
			$conditions[]	= $this->realizeConditionQueryParts( $column, $value );

		//  function conditions are allowed: rebuild each as a whitelisted function over a validated column
		if( $allowFunctions )
			//  iterate noted functions
			foreach( $functionConditions as $function => $value ){
				//  extend conditions
				$conditions[]	= $this->realizeConditionQueryParts(
					$this->secureFunctionCondition( $function, $allReadableColumns ),
					$value,
					FALSE
				);
			}

		//  return AND combined conditions
		return implode( ' AND ', $conditions );
	}

	/**
	 *	Returns a list of comma separated and masked columns.
	 *	Columns can be "*", readable columns or aliased columns or whitelisted functions, eg. "COUNT(*) AS number".
	 *	@access		protected
	 *	@param		array		$columns		List of columns to mask and enumerate
	 *	@return		string
	 *	@throws		DomainException			if a column is neither "*", a readable column nor a valid aliased expression
	 */
	protected function getColumnEnumeration( array $columns ): string
	{
		$list	= [];
		foreach( $columns as $column )
			$list[]	= $this->secureField( (string) $column );
		return implode( ', ', $list );
	}

	/**
	 *	Returns aliases defined by aliased fields, eg. "number" of "COUNT(*) AS number".
	 *	@access		protected
	 *	@param		array		$columns		List of (validated) fields
	 *	@return		string[]
	 */
	protected function getFieldAliases( array $columns ): array
	{
		$aliases	= [];
		foreach( $columns as $column )
			if( 1 === preg_match( self::PATTERN_FIELD_ALIAS, trim( (string) $column ), $matches ) )
				$aliases[]	= trim( $matches[2] );
		return $aliases;
	}

	/**
	 *	Builds and returns GROUP BY statement component.
	 *	Groupings must be readable columns or aliases of selected fields.
	 *	@access		protected
	 *	@param		array		$groupings		List of columns or aliases to group by
	 *	@param		string[]	$aliases		List of aliases of selected fields
	 *	@return		string
	 *	@throws		DomainException			if a grouping is neither a readable column nor an alias of a selected field
	 */
	protected function getGroupingCondition( array $groupings, array $aliases = [] ): string
	{
		if( 0 === count( $groupings ) )
			return '';
		$list	= [];
		foreach( $groupings as $grouping )
			$list[]	= $this->secureReference( is_string( $grouping ) ? trim( $grouping ) : '', $aliases, 'Grouping' );
		return ' GROUP BY '.implode( ', ', $list );
	}

	/**
	 *	Builds and returns HAVING statement component.
	 *	Having conditions are given as map of keys and condition values, like conditions:
	 *	keys are whitelisted functions (eg. "COUNT(*)"), readable columns or aliases of selected fields,
	 *	values use the condition syntax (eg. "> 5", lists of values combined by OR).
	 *	For compatibility, a simple condition can also be given as string, eg. "COUNT(*) > 5",
	 *	having a number or a quoted string as value.
	 *	@access		protected
	 *	@param		array		$having			Map of having conditions or list of simple having condition strings
	 *	@param		string[]	$aliases		List of aliases of selected fields
	 *	@return		string
	 *	@throws		DomainException				if a key is neither a whitelisted function, a readable column nor an alias of a selected field
	 *	@throws		InvalidArgumentException	if a having condition string is not a simple condition
	 */
	protected function getHavingCondition( array $having, array $aliases = [] ): string
	{
		if( 0 === count( $having ) )
			return '';
		$conditions	= [];
		foreach( $having as $key => $value ){
			if( is_int( $key ) ){
				if( !is_string( $value ) || 1 !== preg_match( self::PATTERN_HAVING_STRING, $value, $matches ) )
					throw new InvalidArgumentException( 'Invalid having condition "'.( is_scalar( $value ) ? $value : get_debug_type( $value ) ).'", use a map like [\'COUNT(*)\' => \'> 5\']' );
				[$key, $value]	= [$matches[1], $this->convertHavingStringValue( $matches[2], $matches[3] )];
			}
			$conditions[]	= $this->realizeConditionQueryParts( $this->secureReference( trim( $key ), $aliases, 'Having condition' ), $value, FALSE );
		}
		return ' HAVING '.implode( ' AND ', $conditions );
	}


	/**
	 *	Builds and returns ORDER BY Statement Component.
	 *	@access		protected
	 *	@param		array		$limits			List of Offset and Limit
	 *	@return		string
	 */
	protected function getLimitCondition( array $limits = [] ): string
	{
		$limit		= !isset( $limits[1] ) ? 0 : abs( $limits[1] );
		$offset		= !isset( $limits[0] ) ? 0 : abs( $limits[0] );
		if( 0 !== $limit )
			return ' LIMIT '.$limit.' OFFSET '.$offset;
		return '';
	}

	/**
	 *	Builds and returns ORDER BY Statement Component.
	 *	@access		protected
	 *	@param		array		$orders			Associative Array with Orders
	 *	@return		string
	 *	@throws		DomainException				if a given order column is not an existing column
	 *	@throws		InvalidArgumentException	if a given order direction is neither ASC nor DESC
	 */
	protected function getOrderCondition( array $orders = [] ): string
	{
		$order	= '';
		if( 0 !== count( $orders ) ){
			$allReadableColumns	= array_unique( array_merge( $this->columns, $this->generated ) );
			$list	= [];
			foreach( $orders as $column => $direction ){
				if( !in_array( $column, $allReadableColumns, TRUE ) )
					throw new DomainException( 'Column "'.$column.'" is not an existing column of table "'.$this->tableName.'"' );
				$direction	= strtoupper( (string) $direction );
				if( !in_array( $direction, ['ASC', 'DESC'], TRUE ) )
					throw new InvalidArgumentException( 'Order direction must be ASC or DESC, "'.$direction.'" given for column "'.$column.'"' );
				$list[] = '`'.$column.'` '.$direction;
			}
			$order	= ' ORDER BY '.implode( ', ', $list );
		}
		return $order;
	}

	/**
	 *	Realizes a condition for a column or function, where a list of values is combined by OR.
	 *	@access		protected
	 *	@param		string			$column			Column name or secured function call, eg. "MAX(`id`)"
	 *	@param		mixed			$value			Condition value or list of condition values
	 *	@param		boolean			$maskColumn		Flag: mask column name
	 *	@return		string
	 *	@throws		InvalidArgumentException	if a value is neither string, integer, float nor NULL
	 *	@throws		InvalidArgumentException	if whitespace is missing after an operator
	 */
	protected function realizeConditionQueryParts( string $column, mixed $value, bool $maskColumn = TRUE ): string
	{
		$values	= is_array( $value ) ? $value : [$value];
		$parts	= [];
		foreach( $values as $part ){
			if( NULL !== $part && !is_string( $part ) && !is_int( $part ) && !is_float( $part ) )
				throw new InvalidArgumentException( 'Invalid condition value type "'.get_debug_type( $part ).'" for '.$column );
			$parts[]	= $this->realizeConditionQueryPart( $column, $part, $maskColumn );
		}
		if( is_array( $value ) )
			return '('.implode( ' OR ', $parts ).')';
		return $parts[0];
	}

	/**
	 *	...
	 *	@access		protected
	 *	@param		string					$column			...
	 *	@param		string|int|float|NULL	$value			...
	 *	@param		boolean					$maskColumn		...
	 *	@return		string					...
	 *	@throws		InvalidArgumentException	if whitespace is missing after an operator
	 */
	protected function realizeConditionQueryPart( string $column, string|int|float|null $value, bool $maskColumn = TRUE ): string
	{
		$patternBetween		= '/^(><|!><)( ?)(\S+)( ?)&( ?)(\S+)$/';
		$patternBitwise		= '/^(\||&|\^|<<|>>|&~)( ?)(\d+)$/';
		$patternOperators	= '/^(<=|>=|<|>|!=)( ?)(.+)$/';
		$patternLike		= '/^(%|!%) (.+)$/';

		$valueString	= (string) $value;
		if( 1 === preg_match( $patternBetween, trim( $valueString ), $result ) ){
			$matches	= [];
			preg_match_all( $patternBetween, $valueString, $matches );
			$operation		= '!><' === $matches[1][0] ? ' NOT BETWEEN ' : ' BETWEEN ';
			$valueString	= $this->secureValue( $matches[3][0] ).' AND '.$this->secureValue( $matches[6][0] );
			if( '' === $matches[2][0] || '' === $matches[4][0] || '' === $matches[5][0] )
				throw new InvalidArgumentException( 'Missing whitespace between operator and value for column '.$column );
//				trigger_error( 'Missing whitespace between operators and values for column '.$column, E_USER_DEPRECATED );
		}
		else if( 1 === preg_match( $patternBitwise, $valueString, $result ) ){
			$matches	= [];
			preg_match_all( $patternBitwise, $valueString, $matches );
			$operation		= ' '.$matches[1][0].' ';
			$valueString	= $this->secureValue( $matches[3][0] );
			if( '' === $matches[2][0] )
				throw new InvalidArgumentException( 'Missing whitespace between operator and value for column '.$column );
		}
		else if( 1 === preg_match( $patternOperators, $valueString, $result ) ){
			$matches	= [];
			preg_match_all( $patternOperators, $valueString, $matches );
			$operation		= ' '.$matches[1][0].' ';
			$valueString	= $this->secureValue( $matches[3][0] );
			if( '' === $matches[2][0] )
				throw new InvalidArgumentException( 'Missing whitespace between operator and value for column '.$column );
		}
		else if( 1 === preg_match( $patternLike, $valueString, $result ) ){
			$matches	= [];
			preg_match_all( $patternLike, $valueString, $matches );
			$operation		= ( $matches[1][0] === '!%' ? 'NOT ' : '' ).'LIKE';
			$valueString	= $this->secureValue( $matches[2][0] );
		}
		else if( 1 === preg_match( '/^%/', $valueString ) || 1 === preg_match( '/%$/', $valueString ) ){
			$operation		= ' LIKE ';
			$valueString	= $this->secureValue( $valueString );
		}
		else{
			if( 'is null' === strtolower( $valueString ) || 'is not null' === strtolower( $valueString ) ){
				$operation		= '';
				$valueString	= strtoupper( $valueString );
			}
			else if( NULL === $value ){
				$operation		= 'IS';
				$valueString	= 'NULL';
			}
			else{
				$operation		= '=';
				$valueString	= $this->secureValue( $value );
			}
		}
		$column	= $maskColumn ? '`'.$column.'`' : $column;
		return $column.' '.$operation.' '.$valueString;
	}

	/**
	 *	Secures a value by adding slashes or quoting.
	 *	Array and object values (eg. for a JSON-capable column) are JSON-encoded first.
	 *	@access		protected
	 *	@param		string|int|float|array|object|NULL	$value		Value to be secured
	 *	@return		string
	 *	@throws		RuntimeException	if JSON-encoding an array or object value fails
	 *	@throws		RuntimeException	if quoting the value fails
	 */
	protected function secureValue( string|int|float|array|object|null $value ): string
	{
		if( NULL === $value )
			return "NULL";
		if( $value instanceof DateTimeInterface )
			$value	= $this->encodeDateTimeValue( $value );
		else if( is_array( $value ) || is_object( $value ) )
			$value	= $this->encodeJsonValue( $value );
		//  only real numbers stay unquoted; numeric strings (eg. phone number "0301234") are quoted,
		//  otherwise the database would store them as number and drop leading zeros
		if( is_int( $value ) || is_float( $value ) )
			return (string) $value;
		$result	= $this->dbc->quote( $value );
		if( FALSE === $result )
			throw new RuntimeException( 'Securing value failed' );
		return $result;
	}

	/**
	 *	Encodes an array or object value as a JSON string, eg. for storage in a JSON-capable column.
	 *	@access		protected
	 *	@param		array|object	$value		Value to encode
	 *	@return		string			JSON encoded value
	 *	@throws		RuntimeException			if JSON encoding fails
	 */
	protected function encodeJsonValue( array|object $value ): string
	{
		$json	= json_encode( $value );
		if( FALSE === $json )
			throw new RuntimeException( 'Encoding value as JSON failed: '.json_last_error_msg() );
		return $json;
	}

	/**
	 *	Encodes a DateTime(Immutable) value as a MySQL-compatible datetime string, always
	 *	including microseconds. Columns not supporting fractional seconds (plain DATETIME/
	 *	TIMESTAMP instead of DATETIME(6)/TIMESTAMP(6)) silently truncate them on the database
	 *	side - no column-specific handling is needed here.
	 *	@access		protected
	 *	@param		DateTimeInterface	$value		Value to encode
	 *	@return		string				Encoded value, eg. "2026-08-29 14:30:00.123456"
	 */
	protected function encodeDateTimeValue( DateTimeInterface $value ): string
	{
		return $value->format( 'Y-m-d H:i:s.u' );
	}

	/**
	 *	Validates a field to select and returns it masked, safe to embed in a query.
	 *	Fields can be "*", readable columns or aliased readable columns or whitelisted functions,
	 *	eg. "label AS title" or "COUNT(*) AS number".
	 *	@access		protected
	 *	@param		string		$field			Field to validate
	 *	@return		string		Masked field, eg. "`label` AS `title`" or "COUNT(*) AS `number`"
	 *	@throws		DomainException				if field is neither "*", a readable column nor a valid aliased expression
	 */
	protected function secureField( string $field ): string
	{
		$field				= trim( $field );
		$allReadableColumns	= array_unique( array_merge( $this->columns, $this->generated ) );
		if( '*' === $field )
			return $field;
		if( in_array( $field, $allReadableColumns, TRUE ) )
			return '`'.$field.'`';
		if( 1 === preg_match( self::PATTERN_FIELD_ALIAS, $field, $matches ) ){
			$expression	= trim( $matches[1] );
			$alias		= trim( $matches[2] );
			if( 1 !== preg_match( self::PATTERN_ALIAS, $alias ) )
				throw new DomainException( 'Alias "'.$alias.'" of field "'.$field.'" is not a valid alias name' );
			if( in_array( $expression, $allReadableColumns, TRUE ) )
				return '`'.$expression.'` AS `'.$alias.'`';
			if( 1 === preg_match( self::PATTERN_CONDITION_FUNCTION, $expression ) )
				return $this->secureFunctionCondition( $expression, $allReadableColumns ).' AS `'.$alias.'`';
		}
		throw new DomainException( 'Column key "'.$field.'" is not a valid column of table "'.$this->tableName.'"' );
	}

	/**
	 *	Validates a reference used by GROUP BY or HAVING and returns it masked, safe to embed in a query.
	 *	References can be whitelisted functions (eg. "COUNT(*)"), readable columns or aliases of selected fields.
	 *	@access		protected
	 *	@param		string		$reference		Reference to validate
	 *	@param		string[]	$aliases		List of aliases of selected fields
	 *	@param		string		$label			Label of reference type for exception message
	 *	@return		string		Masked reference, eg. "`label`" or "SUM(`amount`)"
	 *	@throws		DomainException				if reference is neither a whitelisted function, a readable column nor an alias
	 */
	protected function secureReference( string $reference, array $aliases, string $label ): string
	{
		$allReadableColumns	= array_unique( array_merge( $this->columns, $this->generated ) );
		if( 1 === preg_match( self::PATTERN_CONDITION_FUNCTION, $reference ) )
			return $this->secureFunctionCondition( $reference, $allReadableColumns );
		if( in_array( $reference, $allReadableColumns, TRUE ) || in_array( $reference, $aliases, TRUE ) )
			return '`'.$reference.'`';
		throw new DomainException( $label.' "'.$reference.'" is neither a column of table "'.$this->tableName.'" nor an alias of a selected field' );
	}

	/**
	 *	Converts operator and value of a having condition string (eg. "COUNT(*) > 5") into a condition value (eg. "> 5").
	 *	@access		protected
	 *	@param		string		$operator		Operator, one of <=, >=, !=, <>, =, <, >
	 *	@param		string		$value			Value, a number or a quoted string
	 *	@return		string|int|float			Condition value
	 *	@throws		InvalidArgumentException	if value is neither a number nor a quoted string
	 */
	protected function convertHavingStringValue( string $operator, string $value ): string|int|float
	{
		if( 1 === preg_match( '/^-?\d+$/', $value ) )
			$value	= (int) $value;
		else if( 1 === preg_match( '/^-?\d*\.\d+$/', $value ) )
			$value	= (float) $value;
		else if( 1 === preg_match( '/^\'([^\'\\\\]*)\'$|^"([^"\\\\]*)"$/', $value, $matches ) )
			$value	= $matches[2] ?? $matches[1];
		else
			throw new InvalidArgumentException( 'Value "'.$value.'" of having condition must be a number or a quoted string, use a map like [\'COUNT(*)\' => \'> 5\']' );
		if( '=' === $operator )
			return $value;
		return ( '<>' === $operator ? '!=' : $operator ).' '.$value;
	}

	/**
	 *	Validates a function condition key (eg. "COUNT(*)", "SUM(amount)") against a whitelist
	 *	of allowed functions and a validated column (or "*"), and returns it rebuilt with a
	 *	masked column name, safe to embed in a query.
	 *	@access		protected
	 *	@param		string		$function				Function condition key, eg. "SUM(amount)"
	 *	@param		array		$allReadableColumns		List of columns allowed as function argument
	 *	@return		string		Rebuilt, safe function call, eg. "SUM(`amount`)"
	 *	@throws		DomainException				if the function condition key has an invalid shape
	 *	@throws		DomainException				if the function name is not whitelisted
	 *	@throws		DomainException				if the function argument is not an existing column nor "*"
	 */
	protected function secureFunctionCondition( string $function, array $allReadableColumns ): string
	{
		if( 1 !== preg_match( self::PATTERN_CONDITION_FUNCTION, $function, $matches ) )
			throw new DomainException( 'Invalid function condition "'.$function.'"' );
		$name		= strtoupper( $matches[1] );
		$argument	= $matches[2];
		if( !in_array( $name, self::ALLOWED_CONDITION_FUNCTIONS, TRUE ) )
			throw new DomainException( 'Function "'.$name.'" is not allowed in conditions' );
		if( '*' !== $argument && !in_array( $argument, $allReadableColumns, TRUE ) )
			throw new DomainException( 'Column "'.$argument.'" used in function condition is not an existing column' );
		$argument	= '*' === $argument ? '*' : '`'.$argument.'`';
		return $name.'('.$argument.')';
	}

	/**
	 *	Checks columns names for querying methods (find,get), sets wildcard if empty or throws an exception if unacceptable.
	 *	If not wildcard and fetching into entity class is enabled, all mandatory fields of entity are added to the column list.
	 *	This is necessary to create at least valid entities on fetch.
	 *	@access		protected
	 *	@param		array|string|NULL		$columns		String or array of column names to validate
	 *	@return		array
	 *	@throws		InvalidArgumentException	if columns is neither a list of columns nor *
	 *	@throws		DomainException				if column is neither a defined column nor *
	 */
	protected function validateColumns( array|string|NULL $columns ): array
	{
		if( is_string( $columns ) && 0 !== strlen( trim( $columns ) ) )
			$columns	= [$columns];
		else if( is_array( $columns ) && 0 === count( $columns ) )
			$columns	= ['*'];
		else if( NULL === $columns )
			$columns	= ['*'];


		$allReadableColumns	= array_unique( array_merge( $this->columns, $this->generated ) );
		if( !is_array( $columns ) )
			throw new InvalidArgumentException( 'Column keys must be an array of column names, a column name string or "*"' );
		foreach( $columns as $column ){
			if( '*' === $column || in_array( $column, $allReadableColumns, TRUE ) )
				continue;
			//  aliased column or function, throws exception if not valid
			$this->secureField( (string) $column );
		}

		//  FETCH_INTO (9) has all bits of FETCH_CLASS (8), so it must be excluded explicitly
		$isFetchClass	= PDO::FETCH_CLASS === ( $this->fetchMode & PDO::FETCH_CLASS )
			&& PDO::FETCH_INTO !== ( $this->fetchMode & PDO::FETCH_INTO );
		if( ['*'] !== $columns && $isFetchClass && NULL !== $this->fetchEntityClass )
			if( isset( $this->fetchEntityClass::$mandatoryFields ) )
				foreach( $this->fetchEntityClass::$mandatoryFields as $column )
					if( !in_array( $column, $columns, TRUE ) )
						$columns[] = $column;

		return $columns;
	}

	/**
	 *	Checks if a focus is set for following operation.
	 *	Throws an exception if not in strict mode.
	 *	Strict mode is enabled by default.
	 *
	 *	@access		protected
	 *	@param		bool		$strict		Flag: throw exception on error, default: yes
	 *	@throws		RuntimeException		If no index has been focused
	 *	@return		bool
	 */
	protected function validateFocus( bool $strict = TRUE ): bool
	{
		if( !$this->isFocused() ){
			if( $strict )
				throw new RuntimeException( 'No Primary Key or Index focused for Table "'.$this->tableName.'"' );
			return FALSE;
		}
		return TRUE;
	}
}
