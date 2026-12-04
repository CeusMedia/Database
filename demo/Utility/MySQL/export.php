<?php
declare(strict_types=1);
require_once dirname( __DIR__, 3 ).'/vendor/autoload.php';

use CeusMedia\Common\CLI;
use CeusMedia\Database\PDO\DataSourceName as PdoDataSourceName;
use CeusMedia\Database\Utility\MySQL\Export;

try{
	$export	= new Export( loadDsn() );
	$export->exportToFile( 'test.sql' );
}
catch( Throwable $e ){
	print( CeusMedia\Common\CLI\Exception\View::getInstance( $e )->render() );
}


function loadDsn(): PdoDataSourceName
{
	if( !file_exists( 'config.ini' ) )
		die( 'Missing database config file "config.ini".' );
	$dba	= (object) parse_ini_file( 'config.ini' );

	return ( new PdoDataSourceName( 'mysql' ) )
		->setHost( $dba->host )
		->setPort( (int) $dba->port )
		->setDatabase( $dba->database )
		->setUsername( $dba->username )
		->setPassword( $dba->password );
}
