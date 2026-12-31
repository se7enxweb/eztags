<?php
/**
 * The upgrade step expTagsUpgradeStepLanguageWidth on a real database, through the driver and the schema handler of the
 * kernel: the tables as 2.4.38 made them (32 bit), with their indexes and rows. For .github/workflows/language-columns.yml.
 *
 *   EXPONENTIAL_KERNEL=/path/to/exponential EXPONENTIAL_VENDOR=/path/to/vendor php tests/database/language_width_step.php ENGINE
 *
 * ENGINE: duckdb, sqlserver, firebird, db2, informix, monetdb, clickhouse, mysql or postgresql. The server is named by
 * the variables EXP_TEST_... of the kernel's own live tests. The tag tables of that database are dropped. With "connect"
 * after ENGINE it only says by its exit code whether the server answers.
 *
 *  LS-01 - the step widens the three columns; rows, indexes, defaults and every other column and table stay
 *  LS-02 - a tag in the 62nd language fits, the unique index still refuses a second equal remote_id
 *  LS-03 - a second run finds nothing to do
 *  LS-04 - with an index of the site's own on a language column: widened with the index kept, or an error and nothing changed
 *  LS-05 - SQL Server: a default constraint with a name of its own
 *  LS-06 - stopped at each statement in turn (DuckDB, MonetDB, SQL Server): rows and indexes are as before, no table is
 *          changed in part (DuckDB: one of two columns may be wide), and the next run completes. DuckDB also with a
 *          process that is killed: indexes may be missing then, the step says so, and the next run makes them again
 *  LS-07 - DuckDB 1.x on a kernel whose driver cannot repair the file: the step refuses and changes nothing until the
 *          setting says that the file was copied; a file DuckDB cannot open after LS-06 opens after the statements of
 *          doc/UPGRADE.md, with all rows
 */

$engine = isset( $argv[1] ) ? $argv[1] : '';
$kernel = rtrim( (string)getenv( 'EXPONENTIAL_KERNEL' ), '/' );
$extension = dirname( __DIR__, 2 );
chdir( $kernel );
require getenv( 'EXPONENTIAL_VENDOR' ) . '/autoload.php';
$classes = include 'autoload/ezp_kernel.php';
$classes['expTagsUpgradeStepLanguageWidth'] = "$extension/classes/upgrade/exptagsupgradesteplanguagewidth.php";
spl_autoload_register( function ( $class ) use ( $classes ) {
    if ( isset( $classes[$class] ) )
        require_once $classes[$class];
}, true, true );
$GLOBALS['eZDebugEnabled'] = false;
eZDBQueryCache::setSettings( array( 'mode' => 'off' ) );

const LS_LAST = '4611686018427387904';   // 2^62, the 62nd language
const LS_LAST_ALWAYS = '4611686018427387905';   // and always available
const LS_COLUMNS = array( 'eztags' => array( 'main_language_id', 'language_mask' ), 'eztags_keyword' => array( 'language_id' ) );

$failures = 0;
function lsCheck( $ok, $message, $detail = '' )
{
    global $failures, $engine;
    echo ( $ok ? 'PASS' : 'FAIL' ), ": $engine: $message", $ok || $detail === '' ? '' : "\n  $detail", "\n";
    if ( !$ok )
        $failures++;
}
function lsSame( $expected, $found, $message )
{
    lsCheck( $expected === $found, $message, 'expected ' . json_encode( $expected ) . "\n  found    " . json_encode( $found ) );
}

/** The driver class, stopping before the statement number $GLOBALS['lsStop'] that changes something */
function lsStoppingClass( $class )
{
    if ( !class_exists( "ls$class", false ) )
        eval( "class ls$class extends $class
        {
            function query( \$sql, \$server = false )
            {
                if ( \$GLOBALS['lsStop'] && preg_match( '/^\\s*(DROP|ALTER|CREATE|UPDATE|INSERT)\\b/i', \$sql ) && --\$GLOBALS['lsStop'] === 0 )
                {
                    if ( \$GLOBALS['lsKill'] )
                        posix_kill( getmypid(), 9 );
                    throw new eZDBException( 'stopped by the test before: ' . \$sql, 1 );
                }
                return parent::query( \$sql, \$server );
            }
        }" );
    return "ls$class";
}
$lsStop = 0;
$lsKill = false;

function lsConnect( $engine, $file = null )
{
    $kits = getcwd() . '/tests/tests/lib/ezdb';
    $common = array( 'charset' => 'utf-8', 'socket' => false, 'connect_retries' => 0, 'use_persistent_connection' => false, 'use_slave_server' => false,
                     'slave_server' => '', 'slave_port' => false, 'slave_user' => '', 'slave_password' => '', 'slave_database' => '',
                     'is_internal_charset' => false, 'builtin_encoding' => false, 'show_errors' => false );
    switch ( $engine )
    {
        case 'duckdb':
            $class = lsStoppingClass( 'expDuckDBDB' );
            $parameters = array( 'database' => $file, 'duckdb' => array( 'Library' => getenv( 'EXP_TEST_DUCKDB_LIBRARY' ), 'LockWait' => 5, 'Threads' => 2 ) );
            try
            {
                return new $class( $parameters );
            }
            catch ( eZDBNoConnectionException $e )
            {
                if ( strpos( $e->getMessage(), 'GetDefaultDatabase' ) === false )
                    throw $e;
                lsReadLog( $file );
                return new $class( $parameters );
            }
        case 'sqlserver':
            require_once "$kits/sqlserver/expSQLServerTestKit.php";
            $db = expSQLServerTestKit::liveDriver();
            if ( !is_object( $db ) )
                return $db;
            $db->close();
            $live = expSQLServerTestKit::live();
            $class = lsStoppingClass( 'expSQLServerDB' );
            return new $class( expSQLServerTestKit::parameters( array( 'server' => $live['host'], 'port' => $live['port'], 'user' => $live['user'],
                'password' => $live['password'], 'database' => $live['database'],
                'sqlserver' => array( 'Layer' => $live['layer'], 'TrustServerCertificate' => 'enabled', 'Encrypt' => $live['encrypt'], 'ODBCDriver' => $live['odbc_driver'] ) ) ) );
        case 'firebird':
            require_once "$kits/firebird/expFirebirdTestKit.php";
            return expFirebirdTestKit::liveDriver();
        case 'db2':
        case 'informix':
            require_once "$kits/db2/expDb2TestKit.php";
            return expDb2TestKit::liveDriver( array(), array(), $engine === 'db2' ? 'expDb2DB' : 'expInformixDB' );
        case 'monetdb':
        case 'clickhouse':
            require_once "$kits/columnar/expColumnarTestKit.php";
            $class = $engine === 'monetdb' ? lsStoppingClass( 'expMonetDBDB' ) : 'expClickHouseDB';
            return new $class( expColumnarTestKit::live( strtoupper( $engine ) ) );
        case 'mysql':
        case 'postgresql':
            $class = $engine === 'mysql' ? 'eZMySQLiDB' : 'eZPostgreSQLDB';
            return new $class( array( 'server' => '127.0.0.1', 'port' => $engine === 'mysql' ? 3306 : 5432, 'user' => $engine === 'mysql' ? 'root' : 'postgres',
                                      'password' => 'Ci-Tags-2026', 'database' => 'eztags_step' ) + $common );
    }
    return "unknown engine '$engine'";
}

/** What doc/UPGRADE.md says for a file DuckDB 1.x cannot open after a killed process */
function lsReadLog( $file )
{
    $duck = new expDuckDBFFI( getenv( 'EXP_TEST_DUCKDB_LIBRARY' ) );
    $done = $duck->open( ':memory:' );
    foreach ( array( "ATTACH '$file' AS f", 'CHECKPOINT f', 'DETACH f' ) as $sql )
        $done = $done && $duck->query( $sql ) !== false;
    if ( !$done )
        exit( "FAIL: duckdb: the file cannot be opened again: $duck->Error\n" );
    $duck->close();
    $GLOBALS['lsRepaired']++;
}
$lsRepaired = 0;

/** The tables of 2.4.38: the schema of the extension, the three columns with 32 bits */
function lsSchema()
{
    $schema = null;
    include $GLOBALS['extension'] . '/share/db_schema.dba';
    foreach ( LS_COLUMNS as $table => $columns )
        foreach ( $columns as $column )
            $schema[$table]['fields'][$column] = array( 'length' => 11, 'type' => 'int' ) + $schema[$table]['fields'][$column];
    unset( $schema['_info'] );
    return $schema;
}

/** An empty database with the old tables and rows in them */
function lsOldTables( &$db, $engine )
{
    $kits = array( 'firebird' => 'expFirebirdTestKit', 'db2' => 'expDb2TestKit', 'informix' => 'expDb2TestKit' );
    if ( isset( $kits[$engine] ) )
    {
        // On Firebird the list of the tables could not be read any more on the connection of the test, and can be on a
        // new one. The cause is not known; probably the server keeps what the connection has read in use.
        $db->close();
        $db = lsConnect( $engine );
        if ( !is_object( $db ) )
            exit( "FAIL: $engine: $db\n" );
        eZDB::setInstance( $db );
        $GLOBALS['context'] = new expUpgradeContext( $db, true );
        foreach ( array( eZDBInterface::RELATION_VIEW, eZDBInterface::RELATION_TABLE, eZDBInterface::RELATION_SEQUENCE ) as $type )
            if ( $db->relationList( $type ) === false )
            {
                $db->setError();
                exit( "FAIL: $engine: the list of the relations of type $type cannot be read: " . $db->errorMessage() . "\n" );
            }
        call_user_func( array( $kits[$engine], 'emptyDatabase' ), $db );
    }
    else
        foreach ( array( eZDBInterface::RELATION_TABLE, eZDBInterface::RELATION_SEQUENCE ) as $type )
            if ( $type === eZDBInterface::RELATION_TABLE || in_array( $engine, array( 'postgresql', 'duckdb' ), true ) )
                foreach ( (array)$db->relationList( $type ) as $name )
                    if ( strpos( strtolower( $name ), 'eztags' ) === 0 )
                        $db->removeRelation( $name, $type );
    expKernelTableSchema::reset();
    $messages = array();
    $schema = lsSchema();
    if ( !expKernelTableSchema::install( array_keys( $schema ), $db, $schema, $messages ) )
        exit( "FAIL: $engine: the old tables could not be made: " . implode( '; ', $messages ) . ' ' . $db->errorMessage() . "\n" );
    foreach ( array( array( 1, 'one', 2, 3 ), array( 2, 'two', 1073741824, 1073741831 ) ) as $tag )
    {
        lsInsertTag( $db, $tag[0], $tag[1], $tag[2], $tag[3] );
        lsQuery( $db, "INSERT INTO eztags_keyword ( keyword_id, language_id, keyword, locale, status ) VALUES ( $tag[0], $tag[3], '$tag[1]', 'eng-GB', 1 )" );
        lsQuery( $db, "INSERT INTO eztags_attribute_link ( id, keyword_id, objectattribute_id, objectattribute_version, object_id, priority ) VALUES ( $tag[0], $tag[0], 5, 6, 7, 8 )" );
    }
}
function lsQuery( $db, $sql )
{
    expUpgradeCatalog::execute( $db, "$sql;\n" );
}
function lsInsertTag( $db, $id, $keyword, $main, $mask )
{
    lsQuery( $db, "INSERT INTO eztags ( id, parent_id, main_tag_id, keyword, depth, path_string, modified, remote_id, main_language_id, language_mask )
                   VALUES ( $id, 0, 0, '$keyword', 1, '/$id/', 100, 'r$id', $main, $mask )" );
}

/** All rows as text */
function lsRows( $db )
{
    $all = array();
    foreach ( array( 'eztags' => 'id', 'eztags_keyword' => 'keyword_id', 'eztags_attribute_link' => 'id' ) as $table => $order )
        foreach ( $db->arrayQuery( "SELECT * FROM $table ORDER BY $order" ) as $row )
        {
            $row = array_map( 'strval', array_change_key_case( $row, CASE_LOWER ) );
            ksort( $row );
            $all[$table][] = $row;
        }
    return $all;
}

/** The three tables as the handler of the kernel reads them back, and DuckDB's own statements of the indexes */
function lsRead( $db, $engine, $withTypes = true )
{
    $schema = expKernelTableSchema::handler( $db, array() )->schema( array( 'format' => 'generic' ) );
    $tables = array();
    foreach ( array( 'eztags', 'eztags_attribute_link', 'eztags_keyword' ) as $table )
    {
        $tables[$table] = array( 'fields' => $schema[$table]['fields'], 'indexes' => $schema[$table]['indexes'] );
        // the kernel's readers for MySQL and PostgreSQL give the default of an int as the number 0 and that of a bigint as the text '0'
        foreach ( $tables[$table]['fields'] as $name => $field )
            if ( isset( $field['default'] ) && is_int( $field['default'] ) )
                $tables[$table]['fields'][$name]['default'] = (string)$field['default'];
        if ( !$withTypes && isset( LS_COLUMNS[$table] ) )
            foreach ( LS_COLUMNS[$table] as $column )
                unset( $tables[$table]['fields'][$column]['type'], $tables[$table]['fields'][$column]['length'] );
        ksort( $tables[$table]['fields'] );
        ksort( $tables[$table]['indexes'] );
    }
    if ( $engine === 'duckdb' )
        $tables['duckdb'] = $db->arrayQuery( 'SELECT table_name, index_name, is_unique, sql FROM duckdb_indexes() ORDER BY table_name, index_name' );
    if ( $engine === 'sqlserver' )
        $tables['sqlserver'] = $db->arrayQuery( 'SELECT COUNT( * ) AS defaults FROM sys.default_constraints' );
    return $tables;
}

function lsState( $step, $context )
{
    expKernelTableSchema::reset();
    $state = $step->detect( $context );
    return $state['effect'];
}
/** Runs the step; the message of its error or '' */
function lsApply( $step, $context )
{
    try
    {
        $step->apply( $context );
    }
    catch ( Throwable $e )
    {
        return get_class( $e ) . ': ' . $e->getMessage();
    }
    return '';
}

$connectOnly = isset( $argv[2] ) && $argv[2] === 'connect';
$file = null;
if ( $connectOnly && $engine === 'duckdb' )
    exit( 0 );
if ( $engine === 'duckdb' )
    $file = isset( $argv[2] ) ? $argv[2] : sys_get_temp_dir() . '/eztags-width-' . getmypid() . '.duckdb';
$db = lsConnect( $engine, $file );
if ( !is_object( $db ) )
    exit( "FAIL: $engine: $db\n" );
if ( $connectOnly )
    exit( $db->isConnected() ? 0 : 1 );
eZDB::setInstance( $db );
$step = new expTagsUpgradeStepLanguageWidth();
$context = new expUpgradeContext( $db, true );

// The process LS-06 starts, to be killed in the middle of the step
if ( isset( $argv[3] ) )
{
    eZINI::instance( 'eztags.ini' )->setVariable( 'UpgradeSettings', 'DuckDBFileIsCopied', 'enabled' );
    $lsStop = (int)$argv[3];
    $lsKill = true;
    echo lsApply( $step, $context );
    exit( 0 );
}

echo 'server: ', json_encode( $db->databaseServerVersion() ), "\n";

// LS-07
$mustRefuse = $engine === 'duckdb' && (int)$db->databaseServerVersion()['values'][0] < 2 && !method_exists( 'expDuckDBDB', 'isUnreadLog' );
if ( $mustRefuse )
{
    lsOldTables( $db, $engine );
    $before = array( lsRows( $db ), lsRead( $db, $engine ), $db->relationList() );
    $error = lsApply( $step, $context );
    lsCheck( strpos( $error, 'DuckDBFileIsCopied' ) !== false, 'LS-07 the step refuses without a copy of the file', $error );
    lsSame( $before, array( lsRows( $db ), lsRead( $db, $engine ), $db->relationList() ), 'LS-07 and changes nothing' );
    lsSame( 'missing', lsState( $step, $context ), 'LS-07 and is still to be done' );
    eZINI::instance( 'eztags.ini' )->setVariable( 'UpgradeSettings', 'DuckDBFileIsCopied', 'enabled' );
}

// LS-01
lsOldTables( $db, $engine );
$rows = lsRows( $db );
$tables = lsRead( $db, $engine, false );
$old = lsRead( $db, $engine );
lsSame( 'missing', lsState( $step, $context ), 'LS-01 the 32 bit columns are found' );
$plan = $step->plan( $context );
echo '  ', implode( "\n  ", $plan ), "\n";
lsSame( $old, lsRead( $db, $engine ), 'LS-01 the plan changes nothing' );
lsSame( '', lsApply( $step, $context ), 'LS-01 the step runs' );
lsSame( 'present', lsState( $step, $context ), 'LS-01 the columns hold 64 bits' );
lsSame( $rows, lsRows( $db ), 'LS-01 the rows are the same' );
lsSame( $tables, lsRead( $db, $engine, false ), 'LS-01 indexes, defaults and all other columns are the same' );

// LS-02
lsInsertTag( $db, 99, 'last', LS_LAST, LS_LAST_ALWAYS );
$row = array_change_key_case( $db->arrayQuery( 'SELECT main_language_id, language_mask FROM eztags WHERE id = 99' )[0], CASE_LOWER );
lsSame( array( LS_LAST, LS_LAST_ALWAYS ), array( (string)$row['main_language_id'], (string)$row['language_mask'] ), 'LS-02 the 62nd language fits' );
lsQuery( $db, "INSERT INTO eztags ( id, keyword, remote_id ) VALUES ( 98, 'default', 'r98' )" );
$row = array_change_key_case( $db->arrayQuery( 'SELECT main_language_id, language_mask FROM eztags WHERE id = 98' )[0], CASE_LOWER );
lsSame( array( '0', '0' ), array( (string)$row['main_language_id'], (string)$row['language_mask'] ), 'LS-02 the default is still 0' );
if ( $engine !== 'clickhouse' )   // it has no unique index
{
    $message = '';
    try
    {
        lsQuery( $db, "INSERT INTO eztags ( id, keyword, remote_id ) VALUES ( 97, 'twice', 'r98' )" );
    }
    catch ( Throwable $e )
    {
        $message = $e->getMessage();
    }
    lsCheck( $message !== '', 'LS-02 the unique index refuses a second equal remote_id' );
}

// LS-03
$rows = lsRows( $db );
$new = lsRead( $db, $engine );
lsSame( array(), $step->apply( $context ), 'LS-03 a second run does nothing' );
lsSame( array( $rows, $new ), array( lsRows( $db ), lsRead( $db, $engine ) ), 'LS-03 and changes nothing' );

// LS-04
if ( $engine !== 'clickhouse' )
{
    lsOldTables( $db, $engine );
    lsQuery( $db, 'CREATE INDEX own_mask ON eztags ( language_mask )' );
    $before = array( lsRows( $db ), lsRead( $db, $engine, false ) );
    $old = lsRead( $db, $engine );
    $error = lsApply( $step, $context );
    if ( $error === '' )
    {
        lsSame( 'present', lsState( $step, $context ), 'LS-04 widened with an index on the column' );
        lsSame( $before, array( lsRows( $db ), lsRead( $db, $engine, false ) ), 'LS-04 the index and the rows are the same' );
    }
    else
    {
        echo "  $error\n";
        lsCheck( in_array( $engine, array( 'sqlserver', 'monetdb' ), true ), 'LS-04 only SQL Server and MonetDB may refuse a column with an index', $error );
        lsSame( array( $before[0], $old ), array( lsRows( $db ), lsRead( $db, $engine ) ), 'LS-04 refused, and nothing is changed' );
    }
}

// LS-05
if ( $engine === 'sqlserver' )
{
    lsOldTables( $db, $engine );
    lsQuery( $db, 'ALTER TABLE eztags DROP CONSTRAINT DF_eztags_language_mask' );
    lsQuery( $db, 'ALTER TABLE eztags ADD CONSTRAINT [own ]] name] DEFAULT 0 FOR language_mask' );
    $before = array( lsRows( $db ), lsRead( $db, $engine, false ) );
    lsSame( '', lsApply( $step, $context ), 'LS-05 a default with a name of its own is no obstacle' );
    lsSame( 'present', lsState( $step, $context ), 'LS-05 the columns hold 64 bits' );
    lsSame( $before, array( lsRows( $db ), lsRead( $db, $engine, false ) ), 'LS-05 the default and the rows are the same' );
}

// LS-06
if ( $engine === 'duckdb' || in_array( $engine, expTagsUpgradeStepLanguageWidth::TRANSACTION_ENGINES, true ) )
{
    $modes = $engine === 'duckdb' ? array( 'enabled', 'disabled', 'kill' ) : array( 'enabled' );
    foreach ( $modes as $mode )
    {
        eZINI::instance()->setVariable( 'DatabaseSettings', 'Transactions', $mode === 'disabled' ? 'disabled' : 'enabled' );
        for ( $stop = 1, $stopped = 0, $withoutIndex = 0; $stop < 60; $stop++ )
        {
            lsOldTables( $db, $engine );
            $before = array( lsRows( $db ), lsRead( $db, $engine ), lsRead( $db, $engine, false ) );
            if ( $mode === 'kill' )
            {
                $db->close();
                $output = array();
                exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . " duckdb " . escapeshellarg( $file ) . " $stop 2>&1", $output, $code );
                $db = lsConnect( $engine, $file );
                eZDB::setInstance( $db );
                $context = new expUpgradeContext( $db, true );
                $error = $code === 137 ? 'killed' : '';
                if ( $code !== 137 && $code !== 0 )
                    lsCheck( false, "LS-06 the process ended with $code", implode( "\n", $output ) );
            }
            else
            {
                $lsStop = $stop;
                $error = lsApply( $step, $context );
                $lsStop = 0;
            }
            if ( $error === '' )
                break;
            $stopped++;
            // the tables are changed one after the other: the first may be complete when the second stops
            $after = lsRead( $db, $engine );
            $lost = $engine === 'duckdb' && $after['duckdb'] !== $before[1]['duckdb'];
            // an index may be missing only when its own CREATE INDEX failed or the process was killed: the next run makes it
            $mayMiss = $mode === 'kill' || ( $engine === 'duckdb' && preg_match( '/before: CREATE (UNIQUE )?INDEX/', $error ) );
            foreach ( array( 'eztags', 'eztags_keyword' ) as $table )
            {
                $wide = $after[$table]['fields'] !== $before[1][$table]['fields'];
                $same = $after[$table]['indexes'] === $before[1][$table]['indexes'];
                $columns = $step->columns( $context );
                $left = isset( $columns['narrow'][$table] ) ? count( $columns['narrow'][$table] ) : 0;
                if ( ( !$same && !$mayMiss ) || ( $wide && $left && $engine !== 'duckdb' ) )
                    lsCheck( false, "LS-06 $mode: stopped at statement $stop, $table is changed in part", $error );
            }
            if ( $lost && !$mayMiss )
                lsCheck( false, "LS-06 $mode: stopped at statement $stop, an index is lost", json_encode( $after['duckdb'] ) );
            if ( $lost )
                $withoutIndex++;
            if ( $lost && lsState( $step, $context ) !== 'missing' )
                lsCheck( false, "LS-06 $mode: stopped at statement $stop, an index is missing and the step does not say so" );
            if ( lsRows( $db ) !== $before[0] )
                lsCheck( false, "LS-06 $mode: stopped at statement $stop, the rows are not the same", $error );
            $error = lsApply( $step, $context );
            if ( $error !== '' || lsState( $step, $context ) !== 'present' || lsRows( $db ) !== $before[0] )
                lsCheck( false, "LS-06 $mode: stopped at statement $stop, the next run does not complete it", $error );
            if ( lsRead( $db, $engine, false ) !== $before[2] )
                lsCheck( false, "LS-06 $mode: stopped at statement $stop, the next run leaves other indexes or columns", json_encode( lsRead( $db, $engine, false ) ) );
            if ( $engine === 'duckdb' && expKernelTableSchema::exists( expTagsUpgradeStepLanguageWidth::DUCKDB_INDEXES, $db, true ) )
                lsCheck( false, "LS-06 $mode: stopped at statement $stop, the list of the indexes stays behind" );
        }
        lsCheck( $stopped > 3 && $stop < 60, "LS-06 $mode: stopped at each of $stopped statements, nothing was lost and the next run completed it" );
        if ( $mode === 'kill' )
            lsCheck( $withoutIndex > 3, "LS-06 kill: $withoutIndex of them had left indexes out, which the next run made again" );
    }
}
if ( $mustRefuse )
    lsCheck( $lsRepaired > 0, "LS-07 $lsRepaired files DuckDB could not open after a killed process were opened again, with all rows" );
$db->close();
if ( $file !== null )
    foreach ( (array)glob( "$file*" ) as $left )
        unlink( $left );
echo $failures ? "\n$failures FAILED\n" : "\nALL PASSED: $engine\n";
exit( $failures ? 1 : 0 );
