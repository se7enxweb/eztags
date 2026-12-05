<?php
/**
 * The feature set taxonomy (classes/api/eztagsapioperations.php): the descriptors are complete and point at their
 * schemas, every operation needs tags/read, synonyms collapse onto their main tag in autocomplete, and related content
 * weighs rarer tags more. Runs without the kernel: the interface and the classes the provider names are stubbed when
 * they are not there.
 *
 * Run directly with:
 *   php tests/eztagsapioperationstest.php
 *
 *  API-01 - the set is taxonomy; five operations with ids taxonomy.*, GET routes, policy tags/read, a handler each
 *  API-02 - every schema is named Taxonomy*, every $ref of operations and schemas names one of them
 *  API-03 - autocomplete: one match per main tag, the tag's own keyword before a synonym's, the limit kept
 *  API-04 - related: shared rare tags weigh more than shared common ones; best first, ties by id
 *  API-05 - the LIKE pattern takes % and _ out of the text
 */

// The stub is made with eval: declared in this file, the kernel's autoload generator would map the interface to this
// script, and a kernel without the operation catalogue would run it (and exit) the first time code asks for the
// interface, PHPUnit runs included.
if ( !interface_exists( 'expApiOperationProvider' ) )
    eval( 'interface expApiOperationProvider {}' );

$failures = 0;
function apiCheck( $ok, $message )
{
    global $failures;
    echo ( $ok ? 'PASS' : 'FAIL' ), ": $message\n";
    if ( !$ok )
        $failures++;
}

require dirname( __DIR__ ) . '/classes/api/eztagsapioperations.php';
$provider = new eZTagsApiOperations();

// API-01
$operations = $provider->operations();
apiCheck( $provider->set() === 'taxonomy', 'API-01 the set is taxonomy' );
apiCheck( array_column( $operations, 'id' ) === array( 'taxonomy.tag', 'taxonomy.tree', 'taxonomy.search', 'taxonomy.content', 'taxonomy.related' ), 'API-01 five operations' );
$ok = true;
foreach ( $operations as $operation )
    $ok = $ok && $operation['http'][0] === 'GET' && $operation['policy'] === array( 'tags', 'read' ) && is_callable( $operation['handler'] );
apiCheck( $ok, 'API-01 GET, tags/read and a handler for each' );

// API-02
$schemas = $provider->schemas();
$names = array_keys( $schemas );
apiCheck( count( array_filter( $names, function ( $n ) { return strpos( $n, 'Taxonomy' ) === 0; } ) ) === count( $names ), 'API-02 schemas named Taxonomy*' );
$refs = array();
array_walk_recursive( $operations, function ( $value, $key ) use ( &$refs ) { if ( $key === '$ref' ) $refs[] = $value; } );
array_walk_recursive( $schemas, function ( $value, $key ) use ( &$refs ) { if ( $key === '$ref' ) $refs[] = $value; } );
$missing = array_filter( array_unique( $refs ), function ( $ref ) use ( $schemas ) { return !isset( $schemas[substr( $ref, strlen( '#/components/schemas/' ) )] ); } );
apiCheck( $refs && !$missing, 'API-02 every $ref names a schema of the set' . ( $missing ? ': ' . implode( ', ', $missing ) : '' ) );

// API-03
$matches = eZTagsApiOperations::matches( array(
    array( 'id' => 7, 'keyword' => 'Fahrrad', 'mainTagId' => 3 ),
    array( 'id' => 3, 'keyword' => 'Fahrradfahren', 'mainTagId' => 0 ),
    array( 'id' => 9, 'keyword' => 'Fahrzeug', 'mainTagId' => 0 ),
    array( 'id' => 11, 'keyword' => 'Fahrt', 'mainTagId' => 0 ),
), 2 );
apiCheck( $matches === array( array( 'id' => 3, 'matched' => 'Fahrradfahren' ), array( 'id' => 9, 'matched' => 'Fahrzeug' ) ), 'API-03 one match per main tag, own keyword first, limit kept' );
apiCheck( eZTagsApiOperations::matches( array( array( 'id' => 7, 'keyword' => 'Rad', 'mainTagId' => 3 ) ), 5 ) === array( array( 'id' => 3, 'matched' => 'Rad' ) ), 'API-03 a synonym alone gives its main tag' );

// API-04
$scores = eZTagsApiOperations::relatedScores( array( array( 20, 1 ), array( 21, 2 ), array( 22, 1 ), array( 22, 2 ), array( 22, 2 ) ), array( 1 => 3, 2 => 100 ) );
apiCheck( array_keys( $scores ) === array( 22, 20, 21 ), 'API-04 both tags first, then the rare tag, then the common one' );
apiCheck( $scores[22]['tags'] === array( 1, 2 ) && $scores[20]['score'] === 0.5 && $scores[20]['score'] > $scores[21]['score'], 'API-04 a shared tag counts once; rarer weighs more' );

// API-05
apiCheck( eZTagsApiOperations::likePrefix( 'a%b_c' ) === 'abc%', 'API-05 % and _ taken out' );

echo $failures ? "FAIL: $failures check(s) failed\n" : "PASS: all checks\n";
exit( $failures ? 1 : 0 );
