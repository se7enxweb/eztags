<?php
/**
 * The children table of the tags admin (ezjscTagsChildren::tagsChildren) sorts only by the columns it shows:
 * a sortby other than id, keyword or modified sorts by keyword, a sortdirection other than desc sorts
 * ascending, and the ezjscore server function asks for the ezjscore/call policy. Reads the files only,
 * without the kernel.
 *
 * Run directly with:
 *   php tests/eztagschildrensortstest.php
 *
 *  CS-01 - id, keyword and modified are kept, in either direction
 *  CS-02 - any other sortby is replaced by keyword
 *  CS-03 - any other sortdirection is asc
 *  CS-04 - tagsChildren passes the request's sort through ezjscTagsChildren::sorts() only
 *  CS-05 - [ezjscServer_ezjsctagschildren] has Functions[]=ezjsctagschildren, listed in [ezjscServer] FunctionList
 */

$failures = 0;
function csCheck( $ok, $message )
{
    global $failures;
    echo ( $ok ? 'PASS' : 'FAIL' ), ": $message\n";
    if ( !$ok )
        $failures++;
}

$root = dirname( __DIR__ );

if ( !class_exists( 'ezjscServerFunctions' ) )
{
    // stands in for the ezjscore base class, which has no methods the tested one needs
    eval( 'class ezjscServerFunctions {}' );
}
require_once $root . '/classes/ezjsctagschildren.php';

// CS-01
$ok = true;
foreach ( array( 'id', 'keyword', 'modified' ) as $field )
{
    $ok = $ok && ezjscTagsChildren::sorts( $field, 'asc' ) === array( $field => 'asc' )
              && ezjscTagsChildren::sorts( $field, 'desc' ) === array( $field => 'desc' )
              && ezjscTagsChildren::sorts( ' ' . strtoupper( $field ) . ' ', 'DESC' ) === array( $field => 'desc' );
}
csCheck( $ok, 'CS-01 id, keyword and modified are kept in both directions' );

// CS-02
$hostile = array(
    'eztags.id',
    'eztags.id*(CASE WHEN (1=1) THEN 1 ELSE -1 END)',
    "id; SELECT 1 --",
    'id DESC, keyword',
    'keyword_id',
    'password_hash',
    '',
    ' ',
    array( 'id' ),
    null,
    42,
);
$bad = array();
foreach ( $hostile as $value )
{
    $sorts = ezjscTagsChildren::sorts( $value, 'desc' );
    if ( $sorts !== array( 'keyword' => 'desc' ) )
        $bad[] = var_export( $value, true );
}
csCheck( !$bad, 'CS-02 any other sortby sorts by keyword' . ( $bad ? ': ' . implode( ', ', $bad ) : '' ) );

// CS-03
$bad = array();
foreach ( array( 'asc', 'ASC', '', 'down', 'desc; SELECT 1', array( 'desc' ), null ) as $value )
{
    if ( ezjscTagsChildren::sorts( 'id', $value ) !== array( 'id' => 'asc' ) )
        $bad[] = var_export( $value, true );
}
csCheck( !$bad, 'CS-03 any other sortdirection is asc' . ( $bad ? ': ' . implode( ', ', $bad ) : '' ) );

// CS-04
$source = file_get_contents( $root . '/classes/ezjsctagschildren.php' );
$body = substr( $source, strpos( $source, 'function tagsChildren' ) );
csCheck(
    strpos( $body, 'self::sorts(' ) !== false && !preg_match( '/\$sorts\s*=\s*array\s*\(\s*\$sortBy/', $body ),
    'CS-04 tagsChildren builds its sort with ezjscTagsChildren::sorts() only'
);

// CS-05
$ini = file_get_contents( $root . '/settings/ezjscore.ini.append.php' );
$group = '';
if ( preg_match( '/^\[ezjscServer_ezjsctagschildren\](.*?)(?=^\[|\*\/)/ms', $ini, $match ) )
    $group = $match[1];
csCheck(
    preg_match( '/^Functions\[\]=ezjsctagschildren\s*$/m', $group ) && preg_match( '/^FunctionList\[\]=ezjsctagschildren\s*$/m', $ini ),
    'CS-05 the children table needs the ezjscore/call policy with the function list ezjsctagschildren'
);

echo $failures ? "\n$failures FAILED\n" : "\nAll passed\n";
exit( $failures ? 1 : 0 );
