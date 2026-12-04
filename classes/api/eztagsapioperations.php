<?php
/**
 * The feature set taxonomy (doc/taxonomy-api.md) of the Exponential API contract: the tags of eZ Tags for front ends.
 *
 *   GET /api/content/v1/taxonomy/tags/{tagId}             taxonomyTag       one tag: path, synonyms, translations
 *   GET /api/content/v1/taxonomy/tree[?parentId=]         taxonomyTree      the main tags below a tag, paged (lazy tree)
 *   GET /api/content/v1/taxonomy/search?q=                taxonomySearch    tags whose keyword (or a synonym's) starts so
 *   GET /api/content/v1/taxonomy/tags/{tagId}/content     taxonomyContent   content tagged with a tag, newest first
 *   GET /api/content/v1/taxonomy/related/{contentId}      taxonomyRelated   content sharing tags, rarer tags weighing more
 *
 * Only on an Exponential kernel with the operation catalogue (the interface expApiOperationProvider, 6.0.15 and
 * later); elsewhere this file defines nothing. Registered by settings/rest.ini.append.php, off until a siteaccess
 * switches the set on (rest.ini [ApiOperationSettings] EnabledSetList[]=taxonomy).
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package eztags
 */

if ( interface_exists( 'expApiOperationProvider' ) )
{

class eZTagsApiOperations implements expApiOperationProvider
{
    public function set()
    {
        return 'taxonomy';
    }

    public function description()
    {
        return 'The tags of eZ Tags: tags with path, synonyms and translations, a lazy tree, autocomplete, tagged and related content.';
    }

    public function version()
    {
        return '1';
    }

    public function isAvailable()
    {
        return class_exists( 'eZTagsObject' );
    }

    public function schemas()
    {
        $string = array( 'type' => 'string' );
        $int = array( 'type' => 'integer' );
        $keyword = array( 'type' => 'object', 'required' => array( 'id', 'keyword' ), 'properties' => array( 'id' => $int, 'keyword' => $string ) );
        $content = array( 'type' => 'object', 'required' => array( 'contentId', 'nodeId', 'name', 'classIdentifier', 'urlAlias', 'published' ),
                          'properties' => array( 'contentId' => $int, 'nodeId' => array( 'type' => array( 'integer', 'null' ) ), 'name' => $string,
                                                 'classIdentifier' => $string, 'urlAlias' => array( 'type' => array( 'string', 'null' ) ),
                                                 'published' => array( 'type' => 'string', 'description' => 'ISO 8601.' ) ) );
        return array(
            'TaxonomyKeyword' => $keyword,
            'TaxonomyTranslation' => array( 'type' => 'object', 'required' => array( 'locale', 'keyword' ), 'properties' => array( 'locale' => $string, 'keyword' => $string ) ),
            'TaxonomyTag' => array( 'type' => 'object',
                                    'required' => array( 'id', 'parentId', 'mainTagId', 'keyword', 'depth', 'path', 'remoteId', 'modified', 'childrenCount', 'synonyms', 'translations' ),
                                    'properties' => array(
                                        'id' => $int, 'parentId' => $int,
                                        'mainTagId' => array( 'type' => array( 'integer', 'null' ), 'description' => 'A synonym: the tag it stands for.' ),
                                        'keyword' => $string, 'depth' => $int,
                                        'path' => array( 'type' => 'array', 'items' => array( '$ref' => '#/components/schemas/TaxonomyKeyword' ), 'description' => 'From the top tag down to this one.' ),
                                        'remoteId' => $string, 'modified' => $string, 'childrenCount' => $int,
                                        'synonyms' => array( 'type' => 'array', 'items' => array( '$ref' => '#/components/schemas/TaxonomyKeyword' ) ),
                                        'translations' => array( 'type' => 'array', 'items' => array( '$ref' => '#/components/schemas/TaxonomyTranslation' ) ),
                                    ) ),
            'TaxonomyTreeItem' => array( 'type' => 'object', 'required' => array( 'id', 'keyword', 'depth', 'childrenCount' ),
                                         'properties' => array( 'id' => $int, 'keyword' => $string, 'depth' => $int, 'childrenCount' => $int ) ),
            'TaxonomyTree' => array( 'type' => 'object', 'required' => array( 'parentId', 'total', 'items' ),
                                     'properties' => array( 'parentId' => $int, 'total' => $int,
                                                            'items' => array( 'type' => 'array', 'items' => array( '$ref' => '#/components/schemas/TaxonomyTreeItem' ) ) ) ),
            'TaxonomyMatch' => array( 'type' => 'object', 'required' => array( 'id', 'keyword', 'matched', 'parentId', 'pathKeywords' ),
                                      'properties' => array( 'id' => array( 'type' => 'integer', 'description' => 'The main tag (a synonym match gives the tag it stands for).' ),
                                                             'keyword' => $string, 'matched' => array( 'type' => 'string', 'description' => 'The keyword that matched (the synonym, or the tag).' ),
                                                             'parentId' => $int, 'pathKeywords' => array( 'type' => 'array', 'items' => $string, 'description' => 'The keywords of the tags above it, top first.' ) ) ),
            'TaxonomyMatches' => array( 'type' => 'object', 'required' => array( 'query', 'items' ),
                                        'properties' => array( 'query' => $string, 'items' => array( 'type' => 'array', 'items' => array( '$ref' => '#/components/schemas/TaxonomyMatch' ) ) ) ),
            'TaxonomyContentItem' => $content,
            'TaxonomyContent' => array( 'type' => 'object', 'required' => array( 'tagId', 'linked', 'offset', 'limit', 'items' ),
                                        'properties' => array( 'tagId' => $int, 'linked' => array( 'type' => 'integer', 'description' => 'Published content linked to the tag, before read rights.' ),
                                                               'offset' => $int, 'limit' => $int,
                                                               'items' => array( 'type' => 'array', 'items' => array( '$ref' => '#/components/schemas/TaxonomyContentItem' ) ) ) ),
            'TaxonomyRelatedItem' => array( 'type' => 'object', 'required' => array( 'content', 'score', 'sharedTags' ),
                                            'properties' => array( 'content' => array( '$ref' => '#/components/schemas/TaxonomyContentItem' ),
                                                                   'score' => array( 'type' => 'number' ), 'sharedTags' => array( 'type' => 'array', 'items' => $int ) ) ),
            'TaxonomyRelated' => array( 'type' => 'object', 'required' => array( 'contentId', 'items' ),
                                        'properties' => array( 'contentId' => $int, 'items' => array( 'type' => 'array', 'items' => array( '$ref' => '#/components/schemas/TaxonomyRelatedItem' ) ) ) ),
        );
    }

    public function operations()
    {
        $read = array( 'tags', 'read' );
        $paging = array( 'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20 ),
                         'offset' => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0 ) );
        $tagId = array( 'tagId' => array( 'type' => 'integer', 'minimum' => 1 ) );
        return array(
            array( 'id' => 'taxonomy.tag', 'http' => array( 'GET', '/tags/{tagId}' ), 'summary' => 'One tag with its path, synonyms and translations.',
                   'input' => array( 'type' => 'object', 'additionalProperties' => false, 'required' => array( 'tagId' ), 'properties' => $tagId ),
                   'output' => array( '$ref' => '#/components/schemas/TaxonomyTag' ), 'policy' => $read, 'handler' => array( __CLASS__, 'tag' ) ),
            array( 'id' => 'taxonomy.tree', 'http' => array( 'GET', '/tree' ), 'summary' => 'The main tags below a tag (0: the top tags), paged, with how many children each has.',
                   'input' => array( 'type' => 'object', 'additionalProperties' => false,
                                     'properties' => array( 'parentId' => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0 ) ) + $paging ),
                   'output' => array( '$ref' => '#/components/schemas/TaxonomyTree' ), 'policy' => $read, 'handler' => array( __CLASS__, 'tree' ) ),
            array( 'id' => 'taxonomy.search', 'http' => array( 'GET', '/search' ), 'summary' => 'Tags whose keyword, or a synonym\'s, starts with the text (autocomplete).',
                   'input' => array( 'type' => 'object', 'additionalProperties' => false, 'required' => array( 'q' ),
                                     'properties' => array( 'q' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100 ),
                                                            'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 10 ) ) ),
                   'output' => array( '$ref' => '#/components/schemas/TaxonomyMatches' ), 'policy' => $read, 'handler' => array( __CLASS__, 'search' ) ),
            array( 'id' => 'taxonomy.content', 'http' => array( 'GET', '/tags/{tagId}/content' ), 'summary' => 'Content tagged with a tag that the requester may read, newest first.',
                   'input' => array( 'type' => 'object', 'additionalProperties' => false, 'required' => array( 'tagId' ), 'properties' => $tagId + $paging ),
                   'output' => array( '$ref' => '#/components/schemas/TaxonomyContent' ), 'policy' => $read, 'handler' => array( __CLASS__, 'content' ) ),
            array( 'id' => 'taxonomy.related', 'http' => array( 'GET', '/related/{contentId}' ), 'summary' => 'Content sharing tags with a content item, the rarer shared tags weighing more.',
                   'input' => array( 'type' => 'object', 'additionalProperties' => false, 'required' => array( 'contentId' ),
                                     'properties' => array( 'contentId' => array( 'type' => 'integer', 'minimum' => 1 ),
                                                            'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 10 ) ) ),
                   'output' => array( '$ref' => '#/components/schemas/TaxonomyRelated' ), 'policy' => $read, 'handler' => array( __CLASS__, 'related' ) ),
        );
    }

    // ------------------------------------------------------------------ tags

    public static function tag( array $input, expApiOperationCall $call )
    {
        $tag = eZTagsObject::fetchWithMainTranslation( (int)$input['tagId'] );
        if ( !$tag instanceof eZTagsObject )
            throw new expApiProblem( 404, 'There is no tag ' . (int)$input['tagId'] . '.' );
        $path = array();
        foreach ( (array)$tag->getPath( false, true ) as $step )
            $path[] = array( 'id' => (int)$step->attribute( 'id' ), 'keyword' => (string)$step->attribute( 'keyword' ) );
        $path[] = array( 'id' => (int)$tag->attribute( 'id' ), 'keyword' => (string)$tag->attribute( 'keyword' ) );
        $synonyms = array();
        foreach ( (array)$tag->getSynonyms( true ) as $synonym )
            $synonyms[] = array( 'id' => (int)$synonym->attribute( 'id' ), 'keyword' => (string)$synonym->attribute( 'keyword' ) );
        $translations = array();
        foreach ( (array)$tag->getTranslations() as $translation )
            $translations[] = array( 'locale' => (string)$translation->attribute( 'locale' ), 'keyword' => (string)$translation->attribute( 'keyword' ) );
        $call->addTags( array( 'exp-tag-' . (int)$tag->attribute( 'id' ) ) );
        return array(
            'id' => (int)$tag->attribute( 'id' ), 'parentId' => (int)$tag->attribute( 'parent_id' ),
            'mainTagId' => (int)$tag->attribute( 'main_tag_id' ) > 0 ? (int)$tag->attribute( 'main_tag_id' ) : null,
            'keyword' => (string)$tag->attribute( 'keyword' ), 'depth' => (int)$tag->attribute( 'depth' ), 'path' => $path,
            'remoteId' => (string)$tag->attribute( 'remote_id' ), 'modified' => gmdate( 'c', (int)$tag->attribute( 'modified' ) ),
            'childrenCount' => (int)$tag->getChildrenCount( true ), 'synonyms' => $synonyms, 'translations' => $translations,
        );
    }

    public static function tree( array $input, expApiOperationCall $call )
    {
        $parentId = isset( $input['parentId'] ) ? (int)$input['parentId'] : 0;
        $limit = isset( $input['limit'] ) ? (int)$input['limit'] : 20;
        $offset = isset( $input['offset'] ) ? (int)$input['offset'] : 0;
        if ( $parentId > 0 && !eZTagsObject::fetchWithMainTranslation( $parentId ) instanceof eZTagsObject )
            throw new expApiProblem( 404, "There is no tag $parentId." );
        $items = array();
        foreach ( (array)eZTagsObject::fetchByParentID( $parentId, $offset, $limit, true ) as $child )
        {
            if ( (int)$child->attribute( 'main_tag_id' ) > 0 )
                continue;
            $items[] = array( 'id' => (int)$child->attribute( 'id' ), 'keyword' => (string)$child->attribute( 'keyword' ),
                              'depth' => (int)$child->attribute( 'depth' ), 'childrenCount' => (int)$child->getChildrenCount( true ) );
        }
        $call->addTags( array( 'exp-tags' ) );
        return array( 'parentId' => $parentId, 'total' => (int)eZTagsObject::childrenCountByParentID( $parentId, true ), 'items' => $items );
    }

    public static function search( array $input, expApiOperationCall $call )
    {
        $text = trim( (string)$input['q'] );
        $limit = isset( $input['limit'] ) ? (int)$input['limit'] : 10;
        $found = (array)eZTagsObject::fetchList( array( 'keyword' => array( 'like', self::likePrefix( $text ) ) ), array( 'offset' => 0, 'limit' => 4 * $limit ),
                                                 array( 'keyword' => 'asc' ), true );
        $rows = array();
        foreach ( $found as $tag )
            $rows[] = array( 'id' => (int)$tag->attribute( 'id' ), 'keyword' => (string)$tag->attribute( 'keyword' ),
                             'mainTagId' => (int)$tag->attribute( 'main_tag_id' ) );
        $items = array();
        foreach ( self::matches( $rows, $limit ) as $match )
        {
            $main = eZTagsObject::fetchWithMainTranslation( $match['id'] );
            if ( !$main instanceof eZTagsObject )
                continue;
            $keywords = array();
            foreach ( (array)$main->getPath( false, true ) as $step )
                $keywords[] = (string)$step->attribute( 'keyword' );
            $items[] = array( 'id' => $match['id'], 'keyword' => (string)$main->attribute( 'keyword' ), 'matched' => $match['matched'],
                              'parentId' => (int)$main->attribute( 'parent_id' ), 'pathKeywords' => $keywords );
        }
        $call->addTags( array( 'exp-tags' ) );
        return array( 'query' => $text, 'items' => $items );
    }

    /**
     * @param string $text
     * @return string a LIKE pattern for what starts with the text (% and _ in it taken literally where the engine allows)
     */
    public static function likePrefix( $text )
    {
        return str_replace( array( '%', '_' ), array( '', '' ), (string)$text ) . '%';
    }

    /**
     * @param array[] $rows id, keyword, mainTagId (0 for a main tag) of the tags found
     * @param int $limit
     * @return array[] id (the main tag) and matched (the keyword found), each main tag once, the main tag's own match
     *                 before a synonym's
     */
    public static function matches( array $rows, $limit )
    {
        $byMain = array();
        foreach ( $rows as $row )
        {
            $main = (int)$row['mainTagId'] > 0 ? (int)$row['mainTagId'] : (int)$row['id'];
            if ( !isset( $byMain[$main] ) || (int)$row['mainTagId'] === 0 )
                $byMain[$main] = array( 'id' => $main, 'matched' => (string)$row['keyword'] );
        }
        return array_slice( array_values( $byMain ), 0, (int)$limit );
    }

    // ------------------------------------------------------------------ content

    public static function content( array $input, expApiOperationCall $call )
    {
        $tagId = (int)$input['tagId'];
        $limit = isset( $input['limit'] ) ? (int)$input['limit'] : 20;
        $offset = isset( $input['offset'] ) ? (int)$input['offset'] : 0;
        if ( !eZTagsObject::fetchWithMainTranslation( $tagId ) instanceof eZTagsObject )
            throw new expApiProblem( 404, "There is no tag $tagId." );
        $db = eZDB::instance();
        $from = 'FROM eztags_attribute_link l, ezcontentobject o WHERE l.keyword_id = ' . $tagId
              . ' AND l.object_id = o.id AND l.objectattribute_version = o.current_version AND o.status = 1';
        $count = $db->arrayQuery( "SELECT COUNT(DISTINCT o.id) AS n $from" );
        $ids = $db->arrayQuery( "SELECT DISTINCT o.id AS id, o.published AS published $from ORDER BY o.published DESC, o.id DESC" );
        $items = self::readable( array_map( function ( $row ) { return (int)$row['id']; }, (array)$ids ), $call, $offset, $limit );
        $call->addTags( array( 'exp-tag-' . $tagId ) );
        return array( 'tagId' => $tagId, 'linked' => isset( $count[0]['n'] ) ? (int)$count[0]['n'] : 0, 'offset' => $offset, 'limit' => $limit, 'items' => $items );
    }

    public static function related( array $input, expApiOperationCall $call )
    {
        $contentId = (int)$input['contentId'];
        $limit = isset( $input['limit'] ) ? (int)$input['limit'] : 10;
        $object = eZContentObject::fetch( $contentId );
        if ( !$object instanceof eZContentObject || !$object->canRead() || !self::shownClass( $object, $call ) )
            throw new expApiProblem( 404, "There is no content $contentId this request may read." );
        $db = eZDB::instance();
        $current = 'l.objectattribute_version = o.current_version AND o.status = 1';
        $tags = array_map( function ( $row ) { return (int)$row['keyword_id']; },
                           (array)$db->arrayQuery( "SELECT DISTINCT l.keyword_id FROM eztags_attribute_link l, ezcontentobject o WHERE l.object_id = $contentId AND l.object_id = o.id AND $current" ) );
        if ( !$tags )
            return array( 'contentId' => $contentId, 'items' => array() );
        $in = implode( ', ', $tags );
        $usage = array();
        foreach ( (array)$db->arrayQuery( "SELECT l.keyword_id, COUNT(DISTINCT l.object_id) AS n FROM eztags_attribute_link l, ezcontentobject o WHERE l.keyword_id IN ($in) AND l.object_id = o.id AND $current GROUP BY l.keyword_id" ) as $row )
            $usage[(int)$row['keyword_id']] = (int)$row['n'];
        $pairs = array();
        foreach ( (array)$db->arrayQuery( "SELECT DISTINCT l.object_id, l.keyword_id FROM eztags_attribute_link l, ezcontentobject o WHERE l.keyword_id IN ($in) AND l.object_id <> $contentId AND l.object_id = o.id AND $current" ) as $row )
            $pairs[] = array( (int)$row['object_id'], (int)$row['keyword_id'] );
        $items = array();
        foreach ( self::relatedScores( $pairs, $usage ) as $id => $entry )
        {
            $found = self::readable( array( $id ), $call, 0, 1 );
            if ( $found )
                $items[] = array( 'content' => $found[0], 'score' => $entry['score'], 'sharedTags' => $entry['tags'] );
            if ( count( $items ) >= $limit )
                break;
        }
        $call->addTags( array( 'exp-content-' . $contentId ) );
        return array( 'contentId' => $contentId, 'items' => $items );
    }

    /**
     * @param array[] $pairs array( object id, tag id ) of other content sharing a tag
     * @param array $usage tag id => how many content items carry it
     * @return array object id => score (sum of 1 / log2(1 + usage) over the shared tags, rounded to 4 places) and tags,
     *               best first, then by id
     */
    public static function relatedScores( array $pairs, array $usage )
    {
        $scores = array();
        foreach ( $pairs as $pair )
        {
            list( $object, $tag ) = $pair;
            $weight = 1 / log( 1 + max( 1, isset( $usage[$tag] ) ? (int)$usage[$tag] : 1 ), 2 );
            if ( !isset( $scores[$object] ) )
                $scores[$object] = array( 'score' => 0.0, 'tags' => array() );
            if ( !in_array( $tag, $scores[$object]['tags'], true ) )
            {
                $scores[$object]['score'] += $weight;
                $scores[$object]['tags'][] = $tag;
            }
        }
        foreach ( $scores as $object => $entry )
        {
            sort( $scores[$object]['tags'] );
            $scores[$object]['score'] = round( $entry['score'], 4 );
        }
        uksort( $scores, function ( $a, $b ) use ( $scores ) {
            return $scores[$a]['score'] == $scores[$b]['score'] ? $a - $b : ( $scores[$a]['score'] > $scores[$b]['score'] ? -1 : 1 );
        } );
        return $scores;
    }

    /**
     * @param int[] $ids content ids in order
     * @return array[] TaxonomyContentItem of those the requester may read, of classes the contract shows: from $offset,
     *                 at most $limit
     */
    protected static function readable( array $ids, expApiOperationCall $call, $offset, $limit )
    {
        $items = array();
        $seen = 0;
        foreach ( $ids as $id )
        {
            $object = eZContentObject::fetch( (int)$id );
            if ( !$object instanceof eZContentObject || !$object->canRead() || !self::shownClass( $object, $call ) )
                continue;
            if ( $seen++ < $offset )
                continue;
            $node = $object->mainNode();
            $items[] = array( 'contentId' => (int)$object->attribute( 'id' ), 'nodeId' => $node ? (int)$node->attribute( 'node_id' ) : null,
                              'name' => (string)$object->attribute( 'name' ), 'classIdentifier' => (string)$object->attribute( 'class_identifier' ),
                              'urlAlias' => $node ? '/' . ltrim( (string)$node->urlAlias(), '/' ) : null,
                              'published' => gmdate( 'c', (int)$object->attribute( 'published' ) ) );
            if ( count( $items ) >= $limit )
                break;
        }
        return $items;
    }

    /**
     * @return bool the contract shows the object's class to the requester
     */
    protected static function shownClass( eZContentObject $object, expApiOperationCall $call )
    {
        if ( !class_exists( 'expGraphQLClassCatalogue' ) )
            return true;
        return expGraphQLClassCatalogue::cached()->readableBy( $call->user, $call->public )->classByIdentifier( (string)$object->attribute( 'class_identifier' ) ) !== null;
    }
}

}

?>
