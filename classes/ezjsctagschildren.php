<?php

/**
 * ezjscTagsChildren class implements eZ JS Core server functions for eztags children list
 */
class ezjscTagsChildren extends ezjscServerFunctions
{
    /**
     * The columns the children table may be sorted by: the keys the admin's table sends
     */
    const SORT_FIELDS = array( 'id', 'keyword', 'modified' );

    /**
     * The most rows one request returns
     */
    const MAX_LIMIT = 100;

    /**
     * The sort fetchList() is given for the requested column and direction. A column other than
     * one of SORT_FIELDS sorts by keyword, a direction other than desc sorts ascending: the value
     * from the request never reaches the query itself.
     *
     * @param mixed $sortBy
     * @param mixed $sortDirection
     *
     * @return array
     */
    static public function sorts( $sortBy, $sortDirection = 'asc' )
    {
        $sortBy = is_string( $sortBy ) ? strtolower( trim( $sortBy ) ) : '';
        if ( !in_array( $sortBy, self::SORT_FIELDS, true ) )
            $sortBy = 'keyword';

        $sortDirection = is_string( $sortDirection ) && strtolower( trim( $sortDirection ) ) === 'desc' ? 'desc' : 'asc';

        return array( $sortBy => $sortDirection );
    }

    /**
     * Returns the JSON encoded string of children tags for supplied GET params
     * Used by the children tags table in the admin interface
     *
     * @static
     *
     * @param array $args
     *
     * @return string
     */
    static public function tagsChildren( $args )
    {
        $http = eZHTTPTool::instance();
        $filter = urldecode( trim( $http->getVariable( 'filter', '' ) ) );

        if ( !isset( $args[0] ) || !is_numeric( $args[0] ) )
            return array( 'count' => 0, 'offset' => false, 'filter' => $filter, 'data' => array() );

        $offset = false;
        $limits = null;

        if ( $http->hasGetVariable( 'offset' ) )
        {
            $offset = max( 0, (int) $http->getVariable( 'offset' ) );

            if ( $http->hasGetVariable( 'limit' ) )
                $limit = (int) $http->getVariable( 'limit' );
            else
                $limit = 10;

            // the table offers 10, 25 and 50 rows a page
            $limit = min( max( 1, $limit ), self::MAX_LIMIT );

            $limits = array( 'offset' => $offset, 'limit' => $limit );
        }

        $sorts = null;
        if ( $http->hasGetVariable( 'sortby' ) )
        {
            $sorts = self::sorts(
                $http->getVariable( 'sortby' ),
                $http->hasGetVariable( 'sortdirection' ) ? $http->getVariable( 'sortdirection' ) : 'asc'
            );
        }

        $fetchParams = array( 'parent_id' => (int) $args[0], 'main_tag_id' => 0 );
        if ( !empty( $filter ) )
            $fetchParams['keyword'] = array( 'like', '%' . $filter . '%' );

        /** @var eZTagsObject[] $children */
        $children = eZTagsObject::fetchList( $fetchParams, $limits, $sorts );
        $childrenCount = eZTagsObject::fetchListCount( $fetchParams );

        if ( !is_array( $children ) || empty( $children ) )
            return array( 'count' => 0, 'offset' => false, 'filter' => $filter, 'data' => array() );

        $dataArray = array();
        foreach ( $children as $child )
        {
            $tagArray = array();
            $tagArray['id'] = $child->attribute( 'id' );
            $tagArray['keyword'] = htmlspecialchars( $child->attribute( 'keyword' ), ENT_QUOTES );
            $tagArray['modified'] = $child->attribute( 'modified' );

            $tagArray['translations'] = array();
            foreach ( $child->getTranslations() as $translation )
            {
                $tagArray['translations'][] = htmlspecialchars( $translation->attribute( 'locale' ), ENT_QUOTES );
            }

            $dataArray[] = $tagArray;
        }

        return array(
            'count'  => $childrenCount,
            'offset' => $offset,
            'filter' => $filter,
            'data'   => $dataArray
        );
    }
}
