<?php /** @noinspection PhpUnused */
declare(strict_types=1);

/**
 *	Builder for Data Source Name Strings.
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

use Exception;
use PDO;
use RuntimeException;

/**
 *	Builder for Data Source Name Strings.
 *	@category		Library
 *	@package		CeusMedia_Database_PDO
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2007-2026 Christian Würker
 *	@license		https://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/Database
 */
class DataSourceName
{
	/**	Database driver */
	public private(set) string $driver;

	/**	Database name */
	public ?string $database = NULL {
		set( ?string $database ) {
			$this->database	= NULL !== $database ? $this->rejectNullByte( $database, 'database' ) : NULL;
		}
	}

	/**	Database username */
	public ?string $username = NULL {
		set( ?string $username ) {
			$this->username	= NULL !== $username ? $this->rejectNullByte( $username, 'username' ) : NULL;
		}
	}

	/**	Database password */
	public ?string $password = NULL {
		set( ?string $password ) {
			$this->password	= NULL !== $password ? $this->rejectNullByte( $password, 'password' ) : NULL;
		}
	}

	/**	Host name or URI */
	public ?string $host = NULL {
		set( ?string $host ) {
			$this->host	= NULL !== $host ? $this->rejectNullByte( $host, 'host' ) : NULL;
		}
	}

	/**	Host port */
	public ?int $port = NULL;

	/**	List of possible PDO drivers */
	private const array DRIVERS = [
		'cubrid',
		'dblib',
		'firebird',
		'informix',
		'mssql',
		'mysql',
		'oci',
		'odbc',
		'pgsql',
		'sqlite',
		'sybase',
	];

	/**
	 *	Constructor.
	 *	@access		public
	 *	@param		string		$driver			Database Driver (cubrid,dblib|firebird|informix|mysql|mssql|oci|odbc|pgsql|sqlite|sybase)
	 *	@param		?string		$database		Database Name
	 *	@return		void
	 */
	public function __construct( string $driver, ?string $database = NULL )
	{
		$this->driver	= $this->checkDriverSupport( $driver );
		if( $database !== NULL && strlen( trim( $database ) ) > 0 )
			$this->database	= $database;
	}

	/**
	 *	Converts DSN Object into a String.
	 *	@access		public
	 *	@return		string
	 */
	public function __toString(): string
	{
		return $this->render();
	}

	/**
	 *	Checks whether current driver is installed with PHP and supported.
	 *	@access		protected
	 *	@param		string		$driver			Driver Name to check (will become lowercase)
	 *	@return		string		Sanitized driver key
	 *	@throws		RuntimeException			if PDO Driver is not supported
	 *	@throws		RuntimeException			if PDO Driver is not loaded
	 */
	protected function checkDriverSupport( string $driver ): string
	{
		$driver	= strtolower( $driver );
		if( !in_array( $driver, self::DRIVERS, TRUE ) )
			throw new RuntimeException( 'PDO driver "'.$driver.'" is not supported' );
		if( !in_array( $driver, PDO::getAvailableDrivers(), TRUE ) )
			throw new RuntimeException( 'PDO driver "'.$driver.'" is not loaded' );
		return $driver;
	}

	/**
	 *	Returns set PDO driver.
	 *	@access		public
	 *	@return		string		Database Driver
	 */
	public function getDriver(): string
	{
		return $this->driver;
	}

	/**
	 *	Returns set database name.
	 *	@return		?string
	 */
	public function getDatabase(): ?string
	{
		return $this->database;
	}

	/**
	 *	Returns sets host name or URI of database server.
	 *	@access		public
	 *	@return		?string
	 */
	public function getHost(): ?string
	{
		return $this->host;
	}

	/**
	 *	Returns set password.
	 *	@return		?string
	 */
	public function getPassword(): ?string
	{
		return $this->password;
	}

	/**
	 *	Returns set port of database server.
	 *	@return		?int
	 */
	public function getPort(): ?int
	{
		return $this->port;
	}

	/**
	 *	Returns set username.
	 *	@return		?string
	 */
	public function getUsername(): ?string
	{
		return $this->username;
	}

	/**
	 *	Static constructor.
	 *	@access		public
	 *	@param		string		$driver			Database Driver (cubrid,dblib|firebird|informix|mysql|mssql|oci|odbc|pgsql|sqlite|sybase)
	 *	@param		?string		$database		Database Name
	 *	@return		self
	 */
	public static function getInstance( string $driver, ?string $database = NULL ): self
	{
		return new self( $driver, $database );
	}

	/**
	 *  Returns rendered DSN string for set driver.
	 *  @return		string
	 */
	#[\NoDiscard]
	public function render(): string
	{
		$prefix	= $this->driver.':';
		return match( $this->driver ){
			'firebird'	=> $prefix.$this->renderDsnForFirebird(),
			'informix'	=> $prefix.$this->renderDsnForInformix(),
			'oci'		=> $prefix.$this->renderDsnForOci(),
//			'odbc'		=> $prefix.$this->renderDsnForOdbc(),
			'pgsql'		=> $prefix.$this->renderDsnForPgsql(),
			'sqlite'	=> $prefix.$this->renderDsnForSqlite(),
			default		=> $prefix.$this->renderDsnForDefault(),
		};
	}

	/**
	 *	Returns Data Source Name String.
	 *	@access		public
	 *	@static
	 *	@param		string		$driver			Database Driver (cubrid|dblib|firebird|informix|mysql|mssql|oci|odbc|pgsql|sqlite|sybase)
	 *	@param		string		$database		Database Name
	 *	@param		?string		$host			Host Name or URI
	 *	@param		?integer	$port			Host Port
	 *	@param		?string		$username		Username
	 *	@param		?string		$password		Password
	 *	@return		string
	 *  @throws		Exception
	 */
	#[\NoDiscard]
	public static function renderStatic( string $driver, string $database, ?string $host = NULL, ?int $port = NULL, ?string $username = NULL, ?string $password = NULL ): string
	{
		$dsn	= new self( $driver, $database );
		if( NULL !== $host )
			$dsn->host	= $host;
		if( NULL !== $port )
			$dsn->port	= $port;
		if( NULL !== $username )
			$dsn->username	= $username;
		if( NULL !== $password )
			$dsn->password	= $password;
		return $dsn->render();
	}

	/**
	 *	Sets Database, a String or File URI.
	 *	@access		public
	 *	@param		string		$database		Database Name
	 *	@return		self
	 *	@throws		RuntimeException	if database name contains a NUL byte
	 */
	public function setDatabase( string $database ): self
	{
		$this->database	= $database;
		return $this;
	}

	/**
	 *	Sets Host Name or URI if Database Server is using HTTP.
	 *	@access		public
	 *	@param		string		$host 			Host Name or URI
	 *	@return		self
	 *	@throws		RuntimeException	if host contains a NUL byte
	 */
	public function setHost( string $host ): self
	{
		$this->host	= $host;
		return $this;
	}

	/**
	 *	Sets Password.
	 *	@access		public
	 *	@param		string		$password		Password
	 *	@return		self
	 *	@throws		RuntimeException	if password contains a NUL byte
	 */
	public function setPassword( string $password ): self
	{
		$this->password	= $password;
		return $this;
	}

	/**
	 *	Sets Port if Database Server is using HTTP.
	 *	@access		public
	 *	@param		integer		$port			Host Port
	 *	@return		self
	 */
	public function setPort( int $port ): self
	{
		$this->port	= $port;
		return $this;
	}

	/**
	 *	Sets Username.
	 *	@access		public
	 *	@param		string		$username		Username
	 *	@return		self
	 *	@throws		RuntimeException	if username contains a NUL byte
	 */
	public function setUsername( string $username ): self
	{
		$this->username	= $username;
		return $this;
	}

	//  --  PROTECTED  --  //

	/**
	 *	...
	 *	@access		protected
	 *	@return		string
	 */
	protected function renderDsnForDefault(): string
	{
		$port	= !is_null( $this->port ) && 0 !== $this->port ? $this->port : NULL;
		$map	= [
			'host'		=> $this->host,
			'port'		=> $port,
			'dbname'	=> $this->database,
		];
		return $this->renderDsnParts( $map );
	}

	/**
	 *	...
	 *	@access		protected
	 *	@return		string
	 */
	protected function renderDsnForFirebird(): string
	{
		$host	= !is_null( $this->host ) ? $this->host : NULL;
		$port	= !is_null( $this->port ) && 0 !== $this->port ? $this->port : NULL;
		$map	= [
			'DataSource'	=> $host,
			'Port'			=> $port,
			'Database'		=> $this->database,
			'User'			=> $this->username,
			'Password'		=> $this->password
		];
		return $this->renderDsnParts( $map );
	}

	/**
	 *	...
	 *	@access		protected
	 *	@return		string
	 */
	protected function renderDsnForInformix(): string
	{
		return $this->renderDsnParts( [
			'host'		=> !is_null( $this->host ) ? $this->host : NULL,
			'service'	=> !is_null( $this->port ) && 0 !== $this->port ? $this->port : NULL,
			'database'	=> $this->database,
		] );
	}

	/**
	 *	@access		protected
	 *	@return		string
	 *	@todo		implement 'charset'
	 */
	protected function renderDsnForOci(): string
	{
		$dbname	= $this->database;
		$port	= !is_null( $this->port ) && 0 !== $this->port ? ':'.$this->port : '';
		if( !is_null( $this->host ) )
			$dbname	= '//'.$this->host.$port.'/'.$this->database;
		return 'dbname='.$dbname;
	}

	/**
	 *	@access		protected
	 *	@return		string
	 *	@todo		implement
	 *  @throws		Exception
	 */
	protected function renderDsnForOdbc(): string
	{
		throw new Exception( 'Not yet implemented' );
	}

	/**
	 *	...
	 *	@access		protected
	 *	@return		string
	 */
	protected function renderDsnForPgsql(): string
	{
		return $this->renderDsnParts( [
			'host'		=> $this->host,
//			'port'		=> !is_null( $this->port ) && $this->port > 0 ? $this->port : NULL,
//			'port'		=> ( NULL !== $this->port ) && $this->port > 0 ? $this->port : NULL,
			'port'		=> 0 !== ( $this->port ?? 0 )? $this->port : NULL,
			'dbname'	=> $this->database,
			'user'		=> $this->username,
			'password'	=> $this->password
		], ' ' );
	}

	/**
	 *	...
	 *	@access		protected
	 *	@return		string
	 */
	protected function renderDsnForSqlite(): string
	{
		if( $this->database !== NULL )
			return $this->database;
		throw new RuntimeException( 'No sqlite file set (using the $database parameter or ->database property)' );
	}

	/**
	 *	Flattens Map of DSN Parts using a Delimiter.
	 *	@access		protected
	 *	@param		array		$map			DSN Parts Map
	 *	@param		string		$delimiter		Delimiter between DSN Parts
	 *	@return		string
	 *	@throws		RuntimeException			if a value cannot be safely represented using this delimiter style
	 */
	protected function renderDsnParts( array $map, string $delimiter = '; ' ): string
	{
		$list	= [];
		foreach( $map as $key => $value )
			if( !is_null( $value ) )
				$list[]	= $key.'='.$this->quoteDsnValue( (string) $value, $delimiter );
		return implode( $delimiter, $list );
	}

	/**
	 *	Quotes or validates a single DSN value depending on the delimiter style in use.
	 *	Space-delimited DSNs (pgsql/libpq style) support single-quoting a value, with
	 *	backslash and single quote characters escaped by a leading backslash.
	 *	Semicolon-delimited DSNs (the PDO-native default, firebird, informix) have no
	 *	quoting mechanism at all, so a value containing the delimiter or "=" would
	 *	silently corrupt or truncate the resulting DSN - this is rejected instead.
	 *	@access		protected
	 *	@param		string		$value			DSN part value to quote or validate
	 *	@param		string		$delimiter		Delimiter between DSN parts
	 *	@return		string
	 *	@throws		RuntimeException			if a semicolon-style value contains ";" or "="
	 */
	protected function quoteDsnValue( string $value, string $delimiter ): string
	{
		if( ' ' === $delimiter ){
			if( '' === $value || 1 === preg_match( '/[\s\'\\\\]/', $value ) ){
				$escaped	= str_replace( ['\\', "'"], ['\\\\', "\\'"], $value );
				return "'".$escaped."'";
			}
			return $value;
		}
		if( 1 === preg_match( '/[;=]/', $value ) )
			throw new RuntimeException( 'DSN value "'.$value.'" must not contain ";" or "="' );
		return $value;
	}

	/**
	 *	Rejects NUL bytes in a DSN part value.
	 *	Applies to all drivers, including "oci" and "sqlite" whose DSN strings are not
	 *	built via renderDsnParts()/quoteDsnValue() and would otherwise pass such a value
	 *	through unchecked - relevant eg. for sqlite file paths, where a NUL byte could
	 *	be used to truncate the path in a downstream C-level call.
	 *	@access		protected
	 *	@param		string		$value		Value to check
	 *	@param		string		$label		Label of the value for the exception message
	 *	@return		string		The unchanged value, if valid
	 *	@throws		RuntimeException		if the value contains a NUL byte
	 */
	protected function rejectNullByte( string $value, string $label ): string
	{
		if( str_contains( $value, "\0" ) )
			throw new RuntimeException( 'DSN value "'.$label.'" must not contain a NUL byte' );
		return $value;
	}
}
