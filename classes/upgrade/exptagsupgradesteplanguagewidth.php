<?php
/**
 * File containing the expTagsUpgradeStepLanguageWidth class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package eztags
 */

/**
 * The language columns of the tags hold 64 bits, as those of the content do: eztags.main_language_id,
 * eztags.language_mask and eztags_keyword.language_id. A content language is one bit of the number, so a 32 bit column
 * ends at the 30th language, and a tag in the 31st could not be stored.
 *
 * Run by exp:upgrade (settings/upgrade.ini.append.php). The database's catalogue says which columns are narrow, so the
 * step does nothing a second time, and completes a run that stopped half way. A wider column keeps every value.
 * SQLite, Oracle and the document databases have no narrow integer: there is nothing to do.
 *
 * @package eztags
 */
class expTagsUpgradeStepLanguageWidth extends expUpgradeSchemaStep
{
    /** table => language columns */
    const COLUMNS = array( 'eztags' => array( 'main_language_id', 'language_mask' ),
                           'eztags_keyword' => array( 'language_id' ) );

    /** The new definition, as in share/db_schema.dba */
    const DEFINITION = array( 'length' => 20, 'type' => 'bigint', 'not_null' => '1', 'default' => 0 );

    /** Every integer of these holds 64 bits or more */
    const WIDE_ENGINES = array( 'sqlite', 'oracle', 'mongodb', 'couchbase', 'couchdb', 'neo4j', 'neptune', 'arangodb', 'surrealdb' );

    /** These undo changed tables with the transaction, so a step that stops half way leaves everything as it was */
    const TRANSACTION_ENGINES = array( 'duckdb', 'monetdb', 'sqlserver' );

    /** The names the catalogues give to an integer of 32 bits or less */
    const NARROW_TYPES = array( 'int', 'integer', 'int4', 'int32', 'mediumint', 'smallint', 'tinyint' );

    public function id()
    {
        return '2.4.39-eztags-language-width';
    }

    public function version()
    {
        return '2.4.39';
    }

    public function description()
    {
        return 'eztags: the language columns of the tags hold 62 languages (64 bit)';
    }

    /**
     * array( 'narrow' => table => columns, 'unknown' => [table.column], 'tables' => number of tables found )
     *
     * @param expUpgradeContext $context
     * @return array
     */
    public function columns( expUpgradeContext $context )
    {
        $result = array( 'narrow' => array(), 'unknown' => array(), 'tables' => 0 );
        foreach ( self::COLUMNS as $table => $names )
        {
            if ( expKernelTableSchema::exists( $table, $context->db(), true ) === false )
                continue;
            $result['tables']++;
            $columns = array_change_key_case( (array)expDataTableDescriber::columns( $context->db(), $table ), CASE_LOWER );
            foreach ( $names as $name )
            {
                $type = isset( $columns[$name]['type'] ) ? strtolower( trim( preg_replace( '/\(.*$/', '', (string)$columns[$name]['type'] ) ) ) : '';
                if ( $type === '' )
                    $result['unknown'][] = "$table.$name";
                else if ( in_array( $type, self::NARROW_TYPES, true ) )
                    $result['narrow'][$table][] = $name;
            }
        }
        return $result;
    }

    public function detect( expUpgradeContext $context )
    {
        if ( in_array( $context->engine(), self::WIDE_ENGINES, true ) )
            return self::effect( self::NOT_APPLICABLE, 'every integer of this database holds 64 bits' );
        $columns = $this->columns( $context );
        if ( !$columns['tables'] )
            return self::effect( self::NOT_APPLICABLE, 'the tables of eztags do not exist' );
        if ( $columns['narrow'] )
            return self::effect( self::MISSING, '32 bit: ' . implode( ', ', self::names( $columns['narrow'] ) ) );
        if ( $columns['unknown'] )
            return self::effect( self::UNKNOWN, 'cannot read the type of ' . implode( ', ', $columns['unknown'] ) );
        return self::effect( self::PRESENT, 'the language columns of eztags and eztags_keyword hold 64 bits' );
    }

    /**
     * The SQL that widens columns of one table. MySQL and PostgreSQL rebuild the table once for all its columns.
     *
     * @param string $engine
     * @param string $table
     * @param string[] $columns
     * @return string statements, each ending in ";\n"; empty when there is none for the engine
     */
    public static function sql( $engine, $table, array $columns )
    {
        $parts = array();
        switch ( $engine )
        {
            case 'mysql':
                foreach ( $columns as $column )
                    $parts[] = "MODIFY COLUMN $column BIGINT NOT NULL DEFAULT 0";
                return "ALTER TABLE $table " . implode( ', ', $parts ) . ";\n";
            case 'postgresql':
                foreach ( $columns as $column )
                    $parts[] = "ALTER COLUMN $column TYPE BIGINT";
                return "ALTER TABLE $table " . implode( ', ', $parts ) . ";\n";
            case 'duckdb':
                foreach ( $columns as $column )
                    $parts[] = "ALTER TABLE $table ALTER COLUMN $column SET DATA TYPE BIGINT;\n";
                return implode( '', $parts );
        }
        $handler = self::handler( $engine, array() );
        if ( !$handler )
            return '';
        foreach ( $columns as $column )
            $parts[] = (string)$handler->generateAlterFieldSql( $table, $column, self::DEFINITION, self::params( $engine ) );
        return implode( '', $parts );
    }

    /**
     * The statements for one table, with those for what stands in the way of the change:
     *
     * - DuckDB changes no column of a table that has indexes, whichever column they are on. They are dropped and made
     *   again with the statements its catalogue has of them.
     * - SQL Server changes no column with a default. The kernel's handler drops and makes the constraint under the name
     *   the kernel gives; one with another name, from an import for example, is dropped here.
     *
     * @param expUpgradeContext $context
     * @param string $table
     * @param string[] $columns
     * @return string statements, each ending in ";\n"
     */
    protected function statements( expUpgradeContext $context, $table, array $columns )
    {
        $sql = self::sql( $context->engine(), $table, $columns );
        $before = '';
        $after = '';
        if ( $sql === '' )
            return '';
        if ( $context->engine() === 'duckdb' )
        {
            foreach ( self::duckDBIndexes( $context->db(), $table ) as $name => $create )
            {
                $before .= 'DROP INDEX "' . str_replace( '"', '""', $name ) . "\";\n";
                $after .= $create . ";\n";
            }
        }
        else if ( $context->engine() === 'sqlserver' )
        {
            foreach ( self::rows( $context->db(), "SELECT d.name AS name FROM sys.default_constraints d
                JOIN sys.columns c ON c.object_id = d.parent_object_id AND c.column_id = d.parent_column_id
                WHERE d.parent_object_id = OBJECT_ID( '$table' ) AND c.name IN ( '" . implode( "', '", $columns ) . "' )" ) as $row )
                $before .= "ALTER TABLE $table DROP CONSTRAINT [" . str_replace( ']', ']]', $row['name'] ) . "];\n";
        }
        return $before . $sql . $after;
    }

    /**
     * The indexes of a table in DuckDB. A primary key is part of the table and not among them.
     *
     * @param eZDBInterface $db
     * @param string $table
     * @return string[] name => the statement that makes it, without ";"
     */
    protected static function duckDBIndexes( $db, $table )
    {
        $indexes = array();
        foreach ( self::rows( $db, "SELECT index_name AS name, sql AS definition FROM duckdb_indexes()
            WHERE database_name = current_database() AND schema_name = current_schema() AND table_name = '$table' ORDER BY index_name" ) as $row )
        {
            $definition = rtrim( (string)$row['definition'], "; \r\n" );
            if ( $definition === '' )
                throw new RuntimeException( "DuckDB does not tell how the index $row[name] of $table was made" );
            $indexes[(string)$row['name']] = $definition;
        }
        return $indexes;
    }

    /**
     * @param eZDBInterface $db
     * @param string $sql
     * @return array[]
     * @throws RuntimeException when the catalogue cannot be read: without the answer nothing may be changed
     */
    private static function rows( $db, $sql )
    {
        $rows = expKernelTableSchema::tryArrayQuery( $db, $sql );
        if ( $rows === null )
            throw new RuntimeException( 'cannot read the catalogue of the database' );
        return $rows;
    }

    public function plan( expUpgradeContext $context )
    {
        $lines = array();
        $columns = $this->columns( $context );
        foreach ( $columns['narrow'] as $table => $names )
            $lines[] = 'widen ' . implode( ', ', self::names( array( $table => $names ) ) ) . ': '
                     . preg_replace( '/\s+/', ' ', trim( $this->statements( $context, $table, $names ) ) );
        return $lines;
    }

    public function apply( expUpgradeContext $context )
    {
        $columns = $this->columns( $context );
        $done = array();
        foreach ( $columns['narrow'] as $table => $names )
        {
            $sql = $this->statements( $context, $table, $names );
            if ( $sql !== '' )
                $this->change( $context, $table, $sql );
            $done[] = 'widened ' . implode( ', ', self::names( array( $table => $names ) ) ) . ' to 64 bits';
        }
        expKernelTableSchema::reset();
        $left = $this->columns( $context );
        if ( $left['narrow'] )
            throw new RuntimeException( $context->engine() . ' did not change the type of ' . implode( ', ', self::names( $left['narrow'] ) ) );
        return $done;
    }

    /**
     * Runs the statements of one table, in a transaction where the database undoes changed tables with it.
     *
     * @param expUpgradeContext $context
     * @param string $table
     * @param string $sql
     * @throws Exception
     */
    private function change( expUpgradeContext $context, $table, $sql )
    {
        $db = $context->db();
        if ( !in_array( $context->engine(), self::TRANSACTION_ENGINES, true ) )
        {
            expUpgradeCatalog::execute( $db, $sql );
            return;
        }
        $indexes = $context->engine() === 'duckdb' ? self::duckDBIndexes( $db, $table ) : array();
        $db->begin();
        try
        {
            expUpgradeCatalog::execute( $db, $sql );
            if ( $db->commit() === false )
                throw new RuntimeException( "the change of $table was not stored: " . $db->errorMessage() );
        }
        catch ( Throwable $e )
        {
            if ( $db->transactionCounter() > 0 )
                $db->rollback();
            // [DatabaseSettings] Transactions=disabled: there was nothing to roll back
            if ( $indexes )
                foreach ( array_diff_key( $indexes, self::duckDBIndexes( $db, $table ) ) as $create )
                    expUpgradeCatalog::execute( $db, $create . ";\n" );
            throw $e;
        }
    }

    /**
     * @param array $columns table => columns
     * @return string[] table.column
     */
    private static function names( array $columns )
    {
        $names = array();
        foreach ( $columns as $table => $list )
            foreach ( $list as $column )
                $names[] = "$table.$column";
        return $names;
    }
}
