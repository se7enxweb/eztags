<?php
/**
 * Tags in the languages of the kernel that have no bit (expExtraLanguage), and with a kernel that has none of them.
 * Needs the files of a kernel with its Composer packages and the SQLite extension, no installation and no server; it is
 * skipped without them. EXPONENTIAL_VENDOR names the packages when they are not in the directory vendor of the kernel.
 *
 * Run directly with:
 *   EXPONENTIAL_KERNEL=/path/to/exponential php tests/eztagsextralanguagestest.php
 *
 *  XT-01 - tags in languages with a bit: rows, masks, lists, main translation, always available (every kernel)
 *  XT-02 - a kernel without these languages: no language counts as one, all can be the main one of a tag
 *  XT-03 - a keyword without a bit: language_id 0, the mask stays, the tag is found in the language and by its keyword
 *  XT-04 - it is never the main translation, and it stays when the main one or "always available" changes
 *  XT-05 - an unpublished keyword without a bit never counts
 *  XT-06 - a tag typed in content of such a language gets the main language of the content and the typed one
 *  XT-07 - the filters of content by tags
 *  XT-08 - the language cannot be removed while a tag has it; a removed tag or translation leaves no row behind
 */

$kernel = (string)getenv( 'EXPONENTIAL_KERNEL' );
$vendor = getenv( 'EXPONENTIAL_VENDOR' ) ?: "$kernel/vendor";
if ( $kernel === '' || !is_file( "$kernel/autoload/ezp_kernel.php" ) || !is_file( "$vendor/autoload.php" ) || !extension_loaded( 'sqlite3' ) )
{
    echo "SKIP: EXPONENTIAL_KERNEL names no kernel with its packages, or the SQLite extension is missing\n";
    exit( 0 );
}

$failures = 0;
function xtSame( $expected, $found, $message )
{
    global $failures;
    $ok = $expected === $found;
    echo ( $ok ? 'PASS' : 'FAIL' ), ": $message\n";
    if ( !$ok )
    {
        echo '  expected ', json_encode( $expected ), "\n  found    ", json_encode( $found ), "\n";
        $failures++;
    }
}

$extension = dirname( __DIR__ );
// the kernel starts a session for some of the classes, which it cannot after the first line of output
ob_start();
chdir( $kernel );
require "$vendor/autoload.php";
$classes = include 'autoload/ezp_kernel.php';
foreach ( array( 'eZTagsObject' => 'classes/eztagsobject.php', 'eZTagsKeyword' => 'classes/eztagskeyword.php',
                 'eZTagsAttributeLinkObject' => 'classes/eztagsattributelinkobject.php', 'eZTagsAttributeFilter' => 'classes/eztagsattributefilter.php',
                 'eZTagsTreeAttributeFilter' => 'classes/eztagstreeattributefilter.php', 'expTagsLanguages' => 'classes/exptagslanguages.php',
                 'eZTags' => 'datatypes/eztags/eztags.php' ) as $class => $file )
    $classes[$class] = "$extension/$file";
spl_autoload_register( function ( $class ) use ( $classes ) {
    if ( isset( $classes[$class] ) )
        require_once $classes[$class];
}, true, true );

$db = new eZSQLite3DB( array(
    'server' => '', 'port' => '', 'user' => '', 'password' => '', 'database' => ':memory:',
    'use_slave_server' => false, 'slave_server' => '', 'slave_port' => '', 'slave_user' => '', 'slave_password' => '',
    'slave_database' => '', 'socket' => false, 'charset' => 'utf-8', 'is_internal_charset' => true,
    'builtin_encoding' => false, 'connect_retries' => 0, 'use_persistent_connection' => 'disabled' ) );
foreach ( array( "$kernel/kernel/sql/sqlite/schema.sql", "$extension/sql/sqlite/schema.sql" ) as $file )
    foreach ( explode( ";\n", file_get_contents( $file ) ) as $sql )
        if ( preg_match( '/CREATE TABLE (?:IF NOT EXISTS )?["`]?(ezcontent_language|ezcontentclass|ezcontentobject|ezsite_data|exp_language|exp_\w+_translation|exp_urlalias|eztags|ezcobj_state|ezurlalias_ml)/i', $sql ) && $db->query( $sql ) === false )
            exit( "FAIL: $sql\n" );
eZDB::setInstance( $db );
foreach ( array( 2 => 'eng-GB', 4 => 'ger-DE', 8 => 'fre-FR' ) as $id => $locale )
    $db->query( "INSERT INTO ezcontent_language ( id, locale, name, disabled ) VALUES ( $id, '$locale', '$locale', 0 )" );
$withExtra = method_exists( 'eZContentLanguage', 'extraIDs' );
if ( $withExtra )
    $db->query( "INSERT INTO ezsite_data ( name, value ) VALUES ( '" . expExtraLanguageState::NAME . "', '" . expExtraLanguageState::ENABLED . "' )" );
eZContentLanguage::expireCache();

function xtSite( array $locales )
{
    $GLOBALS['eZContentLanguagePrioritizedLanguages'] = array_map( array( 'eZContentLanguage', 'fetchByLocale' ), $locales );
}
function xtTag( $id, $mask, array $keywords )
{
    $tag = new eZTagsObject( array( 'id' => $id, 'parent_id' => 0, 'main_tag_id' => 0, 'depth' => 1, 'path_string' => "/$id/",
                                    'remote_id' => "r$id", 'keyword' => reset( $keywords ), 'main_language_id' => 2, 'language_mask' => $mask ) );
    $tag->store();
    foreach ( $keywords as $locale => $keyword )
        xtKeyword( $id, $locale, $keyword, ( $mask & 1 ) && $locale === 'eng-GB' ? 1 : 0 );
}
function xtKeyword( $id, $locale, $keyword, $always = 0, $status = eZTagsKeyword::STATUS_PUBLISHED )
{
    $row = new eZTagsKeyword( array( 'keyword_id' => $id, 'locale' => $locale, 'keyword' => $keyword, 'status' => $status,
                                     'language_id' => expTagsLanguages::keywordLanguageID( eZContentLanguage::fetchByLocale( $locale ) ) + $always ) );
    $row->store();
}
/** id => keyword of the tags the site shows */
function xtList( array $params = array() )
{
    $list = array();
    foreach ( eZTagsObject::fetchList( $params + array( 'parent_id' => 0 ) ) as $tag )
        $list[(int)$tag->attribute( 'id' )] = $tag->attribute( 'keyword' );
    ksort( $list );
    return $list;
}
/** locale => language_id of the keywords of a tag */
function xtRows( $id )
{
    $rows = array();
    foreach ( eZDB::instance()->arrayQuery( "SELECT locale, language_id FROM eztags_keyword WHERE keyword_id = $id ORDER BY locale" ) as $row )
        $rows[$row['locale']] = (int)$row['language_id'];
    return $rows;
}
function xtMask( $id )
{
    return (int)eZDB::instance()->arrayQuery( "SELECT language_mask FROM eztags WHERE id = $id" )[0]['language_mask'];
}
function xtMain( $id )
{
    return eZTagsObject::fetchWithMainTranslation( $id );
}

// XT-01
xtTag( 1, 3, array( 'eng-GB' => 'bicycle' ) );
xtTag( 2, 6, array( 'eng-GB' => 'house', 'ger-DE' => 'Haus' ) );
xtSite( array( 'ger-DE', 'eng-GB' ) );
xtSame( array( 1 => 'bicycle', 2 => 'Haus' ), xtList(), 'XT-01 the keyword of the first language' );
xtSite( array( 'fre-FR' ) );
xtSame( array( 1 => 'bicycle' ), xtList(), 'XT-01 the tag that is always available' );
xtSame( array( 'eng-GB', 'ger-DE' ), xtMain( 2 )->getAvailableLanguages(), 'XT-01 the languages of a tag' );
xtSame( true, xtMain( 2 )->updateMainTranslation( 'ger-DE' ), 'XT-01 another main translation' );
xtSame( 'Haus', xtMain( 2 )->attribute( 'keyword' ), 'XT-01 the tag has its keyword' );
xtMain( 2 )->setAlwaysAvailable( true );
xtSame( array( 7, array( 'eng-GB' => 2, 'ger-DE' => 5 ) ), array( xtMask( 2 ), xtRows( 2 ) ), 'XT-01 always available: the bit is at the main translation' );
xtMain( 2 )->setAlwaysAvailable( false );
xtMain( 2 )->updateMainTranslation( 'eng-GB' );
xtSame( array( 6, array( 'eng-GB' => 2, 'ger-DE' => 4 ) ), array( xtMask( 2 ), xtRows( 2 ) ), 'XT-01 and back' );

if ( !$withExtra )
{
    // XT-02
    $languages = eZContentLanguage::fetchList();
    xtSame( false, expTagsLanguages::hasExtra(), 'XT-02 no language without a bit' );
    xtSame( 3, count( expTagsLanguages::mainLanguages( $languages ) ), 'XT-02 every language can be the main one' );
    xtSame( 4, expTagsLanguages::keywordLanguageID( eZContentLanguage::fetchByLocale( 'ger-DE' ) ), 'XT-02 a keyword has its bit' );
    xtSame( false, expTagsLanguages::isExtra( false ), 'XT-02 an unknown language' );
    echo $failures ? "FAIL: $failures check(s) failed\n" : "PASS: all checks (kernel without languages beyond 62)\n";
    exit( $failures ? 1 : 0 );
}

// XT-03
$swiss = eZContentLanguage::addLanguage( 'gsw-CH', 'Swiss German', true );
if ( !$swiss instanceof eZContentLanguage )
    exit( "FAIL: the language could not be added\n" );
xtKeyword( 2, 'gsw-CH', 'Huus' );
xtMain( 2 )->updateLanguageMask();
xtSame( array( 6, 0 ), array( xtMask( 2 ), xtRows( 2 )['gsw-CH'] ), 'XT-03 language_id 0, and the mask is what it was' );
xtSite( array( 'gsw-CH' ) );
xtSame( array( 1 => 'bicycle', 2 => 'Huus' ), xtList(), 'XT-03 a site with this language only' );
xtSite( array( 'gsw-CH', 'ger-DE', 'eng-GB' ) );
xtSame( array( 1 => 'bicycle', 2 => 'Huus' ), xtList(), 'XT-03 a site with it first' );
xtSite( array( 'ger-DE', 'gsw-CH' ) );
xtSame( array( 1 => 'bicycle', 2 => 'Haus' ), xtList(), 'XT-03 a site with it second' );
xtSite( array( 'gsw-CH', 'eng-GB' ) );
xtSame( array( 2 => 'Huus' ), xtList( array( 'keyword' => array( 'like', 'Hu%' ) ) ), 'XT-03 found by its keyword' );
xtSame( 'Huus', eZTagsObject::fetch( 2, 'gsw-CH' )->attribute( 'keyword' ), 'XT-03 fetched in the language' );
xtSame( 'house', xtMain( 2 )->attribute( 'keyword' ), 'XT-03 the main translation is another one' );
xtSame( array( 'eng-GB', 'ger-DE', 'gsw-CH' ), xtMain( 2 )->getAvailableLanguages(), 'XT-03 it is a language of the tag' );
xtSame( true, xtMain( 2 )->hasTranslation( 'gsw-CH' ), 'XT-03 the tag has the translation' );
xtSame( 3, count( expTagsLanguages::mainLanguages( eZContentLanguage::fetchList() ) ), 'XT-03 it is not offered as main language' );

// XT-04
xtSame( false, xtMain( 2 )->updateMainTranslation( 'gsw-CH' ), 'XT-04 refused as main translation' );
xtMain( 2 )->updateMainTranslation( 'ger-DE' );
xtMain( 2 )->setAlwaysAvailable( true );
xtSame( array( 7, array( 'eng-GB' => 2, 'ger-DE' => 5, 'gsw-CH' => 0 ) ), array( xtMask( 2 ), xtRows( 2 ) ), 'XT-04 language_id 0 stays' );
xtMain( 2 )->setAlwaysAvailable( false );
xtMain( 2 )->updateMainTranslation( 'eng-GB' );

// XT-05
xtTag( 3, 2, array( 'eng-GB' => 'tree' ) );
xtKeyword( 3, 'gsw-CH', 'Baum', 0, eZTagsKeyword::STATUS_DRAFT );
xtSite( array( 'gsw-CH' ) );
xtSame( array( 1 => 'bicycle', 2 => 'Huus' ), xtList(), 'XT-05 a site with this language only' );
xtSite( array( 'gsw-CH', 'eng-GB' ) );
xtSame( array( 1 => 'bicycle', 2 => 'Huus', 3 => 'tree' ), xtList(), 'XT-05 the next language counts instead' );
xtSame( array( false, array( 'eng-GB' ), false ), array( xtMain( 3 )->hasTranslation( 'gsw-CH' ), xtMain( 3 )->getAvailableLanguages(), eZTagsObject::fetch( 3, 'gsw-CH' ) ), 'XT-05 the tag does not have it' );

// XT-06
$db->query( "INSERT INTO ezcontentclass ( id, version, identifier, language_mask, initial_language_id ) VALUES ( 9, 0, 'page', 5, 4 )" );
$db->query( "INSERT INTO ezcontentobject ( id, contentclass_id, current_version, initial_language_id, language_mask, name, status ) VALUES ( 50, 9, 1, 4, 5, 'x', 1 )" );
$db->query( "INSERT INTO ezcontentobject_name ( contentobject_id, content_version, content_translation, real_translation, language_id, name ) VALUES ( 50, 1, 'ger-DE', 'ger-DE', 5, 'x' )" );
$db->query( "INSERT INTO ezcontentobject_attribute ( id, contentobject_id, version, language_code, language_id ) VALUES ( 500, 50, 1, 'gsw-CH', 0 )" );
$attribute = new eZContentObjectAttribute( array( 'id' => 500, 'contentobject_id' => 50, 'version' => 1, 'language_code' => 'gsw-CH', 'language_id' => 0 ) );
$create = new ReflectionMethod( 'eZTags', 'createAndLinkTag' );
$link = new ReflectionMethod( 'eZTags', 'linkTag' );
if ( PHP_VERSION_ID < 80100 )
{
    $create->setAccessible( true );
    $link->setAccessible( true );
}
$create->invoke( null, $attribute, 0, '/', 0, 'Velo', 'gsw-CH', 1 );
$new = (int)$db->arrayQuery( 'SELECT MAX( id ) AS id FROM eztags' )[0]['id'];
xtSame( array( 'ger-DE', 'gsw-CH' ), array_keys( xtRows( $new ) ), 'XT-06 a new tag has both languages' );
xtSame( array( 0, 4 ), array( xtRows( $new )['gsw-CH'], (int)xtMain( $new )->attribute( 'main_language_id' ) ), 'XT-06 the main one has a bit' );
$link->invoke( null, $attribute, xtMain( 1 ), 'Velo', 'gsw-CH', 2 );
xtSame( array( 3, array( 'eng-GB' => 3, 'gsw-CH' => 0 ) ), array( xtMask( 1 ), xtRows( 1 ) ), 'XT-06 a linked tag gets the translation' );

// XT-07
function xtContent( array $parts )
{
    return array_column( eZDB::instance()->arrayQuery( "SELECT DISTINCT ezcontentobject.id AS id FROM ezcontentobject {$parts['tables']} WHERE {$parts['joins']} 1 = 1" ), 'id' );
}
$filter = new eZTagsAttributeFilter();
xtSite( array( 'gsw-CH' ) );
xtSame( array( 50 ), array_map( 'intval', xtContent( $filter->createSqlParts( array( 'tag_id' => $new ) ) ) ), 'XT-07 content with the tag, in this language' );
xtSite( array( 'fre-FR' ) );
xtSame( array(), xtContent( $filter->createSqlParts( array( 'tag_id' => $new ) ) ), 'XT-07 not in a language the tag does not have' );

// XT-08
xtSite( array( 'eng-GB', 'gsw-CH' ) );
$id = $swiss->attribute( 'id' );
xtSame( false, (bool)eZContentLanguage::removeLanguage( $id ), 'XT-08 a language of a tag is not removed' );
foreach ( array( $new, 3 ) as $tagID )
{
    xtMain( $tagID )->remove();
    xtSame( array(), xtRows( $tagID ), "XT-08 no keyword of the removed tag $tagID" );
}
xtSame( '0', (string)$db->arrayQuery( "SELECT COUNT(*) AS c FROM eztags_attribute_link WHERE keyword_id = $new" )[0]['c'], 'XT-08 no link of the removed tag' );
foreach ( array( 1, 2 ) as $tagID )
    eZTagsKeyword::fetch( $tagID, 'gsw-CH' )->remove();
xtSame( true, (bool)eZContentLanguage::removeLanguage( $id ), 'XT-08 removed when no tag has it' );
xtSame( '0', (string)$db->arrayQuery( 'SELECT COUNT(*) AS c FROM eztags_keyword WHERE language_id = 0' )[0]['c'], 'XT-08 no keyword is left' );
eZContentLanguage::expireCache();

echo $failures ? "FAIL: $failures check(s) failed\n" : "PASS: all checks (kernel with languages beyond 62)\n";
exit( $failures ? 1 : 0 );
