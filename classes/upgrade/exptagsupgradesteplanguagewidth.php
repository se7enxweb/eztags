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

    public function plan( expUpgradeContext $context )
    {
        $lines = array();
        $columns = $this->columns( $context );
        foreach ( $columns['narrow'] as $table => $names )
            $lines[] = 'widen ' . implode( ', ', self::names( array( $table => $names ) ) ) . ': '
                     . preg_replace( '/\s+/', ' ', trim( self::sql( $context->engine(), $table, $names ) ) );
        return $lines;
    }

    public function apply( expUpgradeContext $context )
    {
        $columns = $this->columns( $context );
        $done = array();
        foreach ( $columns['narrow'] as $table => $names )
        {
            $sql = self::sql( $context->engine(), $table, $names );
            if ( $sql !== '' )
                expUpgradeCatalog::execute( $context->db(), $sql );
            $done[] = 'widened ' . implode( ', ', self::names( array( $table => $names ) ) ) . ' to 64 bits';
        }
        expKernelTableSchema::reset();
        $left = $this->columns( $context );
        if ( $left['narrow'] )
            throw new RuntimeException( $context->engine() . ' did not change the type of ' . implode( ', ', self::names( $left['narrow'] ) ) );
        return $done;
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
