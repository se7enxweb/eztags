<?php
/**
 * The language columns of the tag tables hold 64 bits (62 content languages) in every file that makes them, and the
 * upgrade step expTagsUpgradeStepLanguageWidth widens the ones of an existing site. Runs without the kernel and
 * without a database: the kernel classes the step names are stand-ins, the catalogue is an array.
 *
 * Run directly with:
 *   php tests/eztagslanguagewidthtest.php
 *
 *  LW-01 - share/db_schema.dba, sql/mysql and sql/postgresql have the three columns as bigint
 *  LW-02 - the update files of MySQL and PostgreSQL widen exactly these three columns and touch no data
 *  LW-03 - narrow columns are found and widened, a second run finds nothing to do
 *  LW-04 - a run that stopped half way is completed: only the column that is left
 *  LW-05 - nothing to do on SQLite, Oracle and MongoDB, and without the tag tables; an unreadable type is not guessed
 *  LW-06 - a database that keeps the narrow type makes the step fail
 *  LW-08 - DuckDB 1.x: refused with nothing changed, until the setting says that the file was copied; a driver that
 *          repairs the file is enough too
 *  LW-07 - settings/upgrade.ini.append.php registers the step
 */

$failures = 0;
function lwCheck( $ok, $message )
{
    global $failures;
    echo ( $ok ? 'PASS' : 'FAIL' ), ": $message\n";
    if ( !$ok )
        $failures++;
}

$root = dirname( __DIR__ );
$expected = array( 'eztags' => array( 'main_language_id', 'language_mask' ), 'eztags_keyword' => array( 'language_id' ) );

// LW-01
$schema = null;
include $root . '/share/db_schema.dba';
foreach ( $expected as $table => $columns )
    foreach ( $columns as $column )
        lwCheck( $schema[$table]['fields'][$column]['type'] === 'bigint', "LW-01 share/db_schema.dba: $table.$column is bigint" );
foreach ( array( 'mysql', 'postgresql' ) as $engine )
{
    $sql = file_get_contents( "$root/sql/$engine/schema.sql" );
    foreach ( $expected as $table => $columns )
    {
        preg_match( "/^CREATE TABLE `?$table`? \((.*?)^\)/ms", $sql, $body );
        foreach ( $columns as $column )
            lwCheck( (bool)preg_match( "/^\s*`?$column`? bigint\b/m", $body[1] ), "LW-01 sql/$engine: $table.$column is bigint" );
    }

    // LW-02
    $update = preg_replace( '/^--.*$/m', '', file_get_contents( "$root/update/database/$engine/2.4/eztags-dbupdate-2.4.38-to-2.4.39.sql" ) );
    preg_match_all( '/(?:MODIFY|ALTER) COLUMN `?([a-z_]+)`? (?:TYPE )?bigint/', $update, $found );
    lwCheck( $found[1] === array( 'main_language_id', 'language_mask', 'language_id' ), "LW-02 the $engine update widens the three columns" );
    lwCheck( !preg_match( '/\b(DROP|DELETE|UPDATE|INSERT|RENAME)\b/i', $update ), "LW-02 the $engine update touches no data" );
}

// The stand-ins are made with eval: declared in this file, the kernel's autoload generator would map them to it
if ( !class_exists( 'expUpgradeSchemaStep' ) )
{
    eval( '
    abstract class expUpgradeSchemaStep
    {
        const PRESENT = "present"; const MISSING = "missing"; const NOT_APPLICABLE = "not-applicable"; const UNKNOWN = "unknown";
        protected static function effect( $effect, $detail = "" ) { return array( "effect" => $effect, "detail" => $detail ); }
        protected static function params( $engine ) { return array(); }
        protected function statements( expUpgradeContext $context, array $missing ) { return array(); }
        protected static function handler( $engine, array $schema ) { return $engine === "none" ? false : new lwHandler(); }
    }
    class lwHandler
    {
        function generateAlterFieldSql( $table, $field, $def, $params ) { return "ALTER TABLE $table ALTER ($field {$def["type"]});\n"; }
    }
    class expUpgradeContext
    {
        public $engine; public $db;
        function __construct( $engine, $db ) { $this->engine = $engine; $this->db = $db; }
        function engine() { return $this->engine; }
        function db() { return $this->db; }
    }
    class lwDatabase
    {
        public $tables = array(); public $ran = array(); public $deaf = false; public $open = 0;
        function begin() { $this->open++; }
        function commit() { $this->open--; return true; }
        function rollback() { $this->open = 0; }
        function transactionCounter() { return $this->open; }
        function errorMessage() { return ""; }
        public $version = "2.0.1";
        function databaseServerVersion() { return array( "string" => $this->version, "values" => explode( ".", $this->version ) ); }
    }
    class lwRepairingDatabase extends lwDatabase
    {
        static function isUnreadLog( $message ) { return false; }
    }
    class eZINI
    {
        static $values = array();
        static function instance( $file ) { return new self(); }
        function hasVariable( $block, $name ) { return isset( self::$values[$block][$name] ); }
        function variable( $block, $name ) { return self::$values[$block][$name]; }
    }
    class expKernelTableSchema
    {
        static function exists( $table, $db, $fresh ) { return isset( $db->tables[$table] ); }
        static function reset() {}
        static function tryArrayQuery( $db, $sql ) { return array(); }
    }
    class expDataTableDescriber
    {
        static function columns( $db, $table )
        {
            $columns = array();
            foreach ( $db->tables[$table] as $name => $type )
                $columns[$name] = array( "type" => $type );
            return $columns;
        }
    }
    class expUpgradeCatalog
    {
        static function execute( $db, $sql )
        {
            $db->ran[] = $sql;
            foreach ( $db->tables as $table => $columns )
                foreach ( $columns as $name => $type )
                    if ( !$db->deaf && preg_match( "/TABLE $table .*\\\\b$name\\\\b/", $sql ) )
                        $db->tables[$table][$name] = "bigint";
        }
    }' );
}
require_once $root . '/classes/upgrade/exptagsupgradesteplanguagewidth.php';
$step = new expTagsUpgradeStepLanguageWidth();

function lwDatabase( $type, $class = 'lwDatabase' )
{
    $db = new $class();
    $db->tables = array( 'eztags' => array( 'id' => $type, 'main_language_id' => $type, 'language_mask' => $type ),
                         'eztags_keyword' => array( 'keyword_id' => $type, 'language_id' => $type ) );
    return $db;
}

// LW-03
foreach ( array( 'mysql' => 'int', 'postgresql' => 'integer', 'duckdb' => 'INTEGER', 'firebird' => 'INTEGER', 'sqlserver' => 'int', 'informix' => 'int(11)' ) as $engine => $type )
{
    $db = lwDatabase( $type );
    $context = new expUpgradeContext( $engine, $db );
    $before = $step->detect( $context );
    $plan = $step->plan( $context );
    lwCheck( $before['effect'] === 'missing' && count( $plan ) === 2 && !$db->ran, "LW-03 $engine: narrow columns are found, the plan changes nothing" );
    $step->apply( $context );
    $after = $step->detect( $context );
    lwCheck( $after['effect'] === 'present' && $db->tables['eztags']['id'] === $type, "LW-03 $engine: widened, other columns stay" );
    $count = count( $db->ran );
    lwCheck( $step->apply( $context ) === array() && count( $db->ran ) === $count, "LW-03 $engine: a second run does nothing" );
}
lwCheck( expTagsUpgradeStepLanguageWidth::sql( 'postgresql', 'eztags', $expected['eztags'] )
         === "ALTER TABLE eztags ALTER COLUMN main_language_id TYPE BIGINT, ALTER COLUMN language_mask TYPE BIGINT;\n", 'LW-03 PostgreSQL changes the type in place' );

// LW-04
$db = lwDatabase( 'int' );
$db->tables['eztags'] = array( 'main_language_id' => 'bigint', 'language_mask' => 'int' );
$db->tables['eztags_keyword']['language_id'] = 'bigint';
$step->apply( new expUpgradeContext( 'mysql', $db ) );
lwCheck( $db->ran === array( "ALTER TABLE eztags MODIFY COLUMN language_mask BIGINT NOT NULL DEFAULT 0;\n" ), 'LW-04 only the column that is left' );

// LW-05
foreach ( array( 'sqlite', 'oracle', 'mongodb' ) as $engine )
{
    $state = $step->detect( new expUpgradeContext( $engine, lwDatabase( 'integer' ) ) );
    lwCheck( $state['effect'] === 'not-applicable', "LW-05 $engine: nothing to do" );
}
$state = $step->detect( new expUpgradeContext( 'mysql', new lwDatabase() ) );
lwCheck( $state['effect'] === 'not-applicable', 'LW-05 no tag tables: nothing to do' );
$state = $step->detect( new expUpgradeContext( 'mysql', lwDatabase( '' ) ) );
lwCheck( $state['effect'] === 'unknown', 'LW-05 an unreadable type is reported' );

// LW-06
$db = lwDatabase( 'int' );
$db->deaf = true;
$message = '';
try
{
    $step->apply( new expUpgradeContext( 'cassandra', $db ) );
}
catch ( RuntimeException $e )
{
    $message = $e->getMessage();
}
lwCheck( strpos( $message, 'eztags.language_mask' ) !== false, 'LW-06 columns that stay narrow are an error that names them' );

// LW-08
foreach ( array( array( 'lwDatabase', 'disabled', false ), array( 'lwDatabase', 'enabled', true ), array( 'lwRepairingDatabase', 'disabled', true ) ) as $case )
{
    $db = lwDatabase( 'INTEGER', $case[0] );
    $db->version = '1.5.6';
    eZINI::$values = array( 'UpgradeSettings' => array( 'DuckDBFileIsCopied' => $case[1] ) );
    $context = new expUpgradeContext( 'duckdb', $db );
    $message = '';
    try
    {
        $step->apply( $context );
    }
    catch ( RuntimeException $e )
    {
        $message = $e->getMessage();
    }
    $state = $step->detect( $context );
    lwCheck( $case[2] ? $message === '' && $state['effect'] === 'present'
                      : strpos( $message, 'DuckDBFileIsCopied' ) !== false && !$db->ran && $state['effect'] === 'missing',
             "LW-08 DuckDB 1.5.6, $case[0], file copied $case[1]: " . ( $case[2] ? 'widened' : 'refused' ) );
}
lwCheck( strpos( file_get_contents( $root . '/settings/eztags.ini' ), "\nDuckDBFileIsCopied=disabled\n" ) !== false, 'LW-08 the setting is off' );

// LW-07
lwCheck( strpos( file_get_contents( $root . '/settings/upgrade.ini.append.php' ), 'ExtensionStepList[]=expTagsUpgradeStepLanguageWidth' ) !== false, 'LW-07 the step is registered' );

echo $failures ? "\n$failures FAILED\n" : "\nALL PASSED\n";
exit( $failures ? 1 : 0 );
