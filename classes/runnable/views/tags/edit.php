<?php
/**
 * The code of extension/eztags/modules/tags/edit.php, moved into a class (#207 stage 1). The file extension/eztags/modules/tags/edit.php is one call to it.
 * Guide: doc/bc/6.0/cli_cronjob_view_abstractions.md
 */
/*
 * The original header of extension/eztags/modules/tags/edit.php:
 *
 *  @var eZModule $Module
 */

namespace Exponential\View\Extension\Eztags\Tags
{

class Edit extends \Exponential\Runnable\ModuleView
{
    public function run( array $scope )
    {
        // the including function's variables ($Params, $Module, $cli, ...)
        foreach ( array_keys( $scope ) as $__name )
            if ( $__name !== 'this' && $__name !== 'scope' )
                ${$__name} = &$scope[$__name];
        unset( $__name );

        $http = \eZHTTPTool::instance();

        $tagID = (int) $Params['TagID'];
        $locale = (string) $Params['Locale'];

        if ( empty( $locale ) )
            $locale = $http->postVariable( 'Locale', false );

        if ( $http->hasPostVariable( 'DiscardButton' ) )
        {
            if ( $locale !== false )
            {
                $tag = \eZTagsObject::fetchWithMainTranslation( $tagID );
                if ( $tag instanceof \eZTagsObject )
                {
                    $tagTranslation = \eZTagsKeyword::fetch( $tag->attribute( 'id' ), $locale, true );
                    if ( $tagTranslation instanceof \eZTagsKeyword && $tagTranslation->attribute( 'status' ) == \eZTagsKeyword::STATUS_DRAFT )
                    {
                        $tagTranslation->remove();
                        $tag->updateLanguageMask();
                    }
                }
            }

            return $this->viewResult( isset( $Result ) ? $Result : null,  $Module->redirectToView( 'id', array( $tagID ) ) );
        }

        if ( $locale === false )
        {
            $tag = \eZTagsObject::fetchWithMainTranslation( $tagID );
            if ( !$tag instanceof \eZTagsObject )
                return $this->viewResult( isset( $Result ) ? $Result : null,  $Module->handleError( \eZError::KERNEL_NOT_FOUND, 'kernel' ) );

            $languages = \eZContentLanguage::fetchList();
            if ( !is_array( $languages ) || empty( $languages ) )
                return $this->viewResult( isset( $Result ) ? $Result : null,  $Module->handleError( \eZError::KERNEL_NOT_FOUND, 'kernel' ) );

            if ( count( $languages ) == 1 )
                return $this->viewResult( isset( $Result ) ? $Result : null,  $Module->redirectToView( 'edit', array( $tag->attribute( 'id' ), current( $languages )->attribute( 'locale' ) ) ) );

            $tpl = \eZTemplate::factory();

            $tpl->setVariable( 'tag', $tag );
            $tpl->setVariable( 'languages', $languages );

            $Result = array();
            $Result['content']    = $tpl->fetch( 'design:tags/edit_languages.tpl' );
            $Result['ui_context'] = 'edit';
            $Result['path']       = \eZTagsObject::generateModuleResultPath( $tag );

            return $this->viewResult( isset( $Result ) ? $Result : null, null );
        }

        /** @var eZContentLanguage $language */
        $language = \eZContentLanguage::fetchByLocale( $locale );
        if ( !$language instanceof \eZContentLanguage )
            return $this->viewResult( isset( $Result ) ? $Result : null,  $Module->handleError( \eZError::KERNEL_NOT_FOUND, 'kernel' ) );

        $tag = \eZTagsObject::fetchWithMainTranslation( $tagID );
        if ( !$tag instanceof \eZTagsObject )
            return $this->viewResult( isset( $Result ) ? $Result : null,  $Module->handleError( \eZError::KERNEL_NOT_FOUND, 'kernel' ) );

        if ( $tag->attribute( 'main_tag_id' ) != 0 )
            return $this->viewResult( isset( $Result ) ? $Result : null,  $Module->redirectToView( 'edit', array( $tag->attribute( 'main_tag_id' ) ) ) );

        $tagTranslation = \eZTagsKeyword::fetch( $tag->attribute( 'id' ), $language->attribute( 'locale' ), true );
        if ( !$tagTranslation instanceof \eZTagsKeyword )
        {
            $tagTranslation = new \eZTagsKeyword( array( 'keyword_id'  => $tag->attribute( 'id' ),
                                                        'keyword'     => '',
                                                        'language_id' => \expTagsLanguages::keywordLanguageID( $language ),
                                                        'locale'      => $language->attribute( 'locale' ),
                                                        'status'      => \eZTagsKeyword::STATUS_DRAFT ) );

            // A keyword without a bit counts when it is published: a new one is stored when the form is saved
            if ( !\expTagsLanguages::isExtra( $language ) )
            {
                $tagTranslation->store();
                $tag->updateLanguageMask();
            }
        }

        if ( !\expTagsLanguages::isExtra( $language ) || $tagTranslation->attribute( 'status' ) == \eZTagsKeyword::STATUS_PUBLISHED )
            $tag = \eZTagsObject::fetch( $tagID, $language->attribute( 'locale' ) );
        if ( !$tag instanceof \eZTagsObject )
            return $this->viewResult( isset( $Result ) ? $Result : null,  $Module->handleError( \eZError::KERNEL_NOT_FOUND, 'kernel' ) );

        $warning = '';
        $error = '';

        if ( $tag->isInsideSubTreeLimit() )
            $warning = \ezpI18n::tr( 'extension/eztags/warnings', 'TAKE CARE: Tag is inside class attribute subtree limit(s). If moved outside those limits, it could lead to inconsistency as objects could end up with tags that they are not supposed to have.' );

        if ( $http->hasPostVariable( 'SaveButton' ) )
        {
            $newKeyword = trim( $http->postVariable( 'TagEditKeyword', '' ) );
            if ( empty( $newKeyword ) )
                $error = \ezpI18n::tr( 'extension/eztags/errors', 'Name cannot be empty.' );

            $newParentID = 0;
            $newParentTag = false;

            if ( empty( $error ) )
            {
                $newParentID = (int) $http->postVariable( 'TagEditParentID', 0 );
                $newParentTag = \eZTagsObject::fetchWithMainTranslation( $newParentID );
                if ( !$newParentTag instanceof \eZTagsObject && $newParentID > 0 )
                    $error = \ezpI18n::tr( 'extension/eztags/errors', 'Selected target tag is invalid.' );
            }

            if ( empty( $error ) && \eZTagsObject::exists( $tag->attribute( 'id' ), $newKeyword, $newParentID ) )
                $error = \ezpI18n::tr( 'extension/eztags/errors', 'Tag/synonym with that translation already exists in selected location.' );

            if ( empty( $error ) )
            {
                $updateDepth = false;
                $updatePathString = false;

                $db = \eZDB::instance();
                $db->begin();

                $oldParentDepth = $tag->attribute( 'depth' ) - 1;
                $newParentDepth = $newParentTag instanceof \eZTagsObject ? $newParentTag->attribute( 'depth' ) : 0;

                if ( $oldParentDepth != $newParentDepth )
                    $updateDepth = true;

                $oldParentTag = false;
                if ( $tag->attribute( 'parent_id' ) != $newParentID )
                {
                    $oldParentTag = $tag->getParent( true );
                    if ( $oldParentTag instanceof \eZTagsObject )
                        $oldParentTag->updateModified();

                    $synonyms = $tag->getSynonyms( true );
                    foreach ( $synonyms as $synonym )
                    {
                        $synonym->setAttribute( 'parent_id', $newParentID );
                        $synonym->store();
                    }

                    $updatePathString = true;
                }

                $tagTranslation->setAttribute( 'keyword', $newKeyword );
                $tagTranslation->setAttribute( 'status', \eZTagsKeyword::STATUS_PUBLISHED );
                $tagTranslation->store();

                if ( $http->hasPostVariable( 'SetAsMainTranslation' ) )
                    $tag->updateMainTranslation( $language->attribute( 'locale' ) );

                $tag->setAlwaysAvailable( $http->hasPostVariable( 'AlwaysAvailable' ) );

                $tag->setAttribute( 'parent_id', $newParentID );
                $tag->store();

                /* Extended Hook */
                if ( class_exists( 'ezpEvent', false ) )
                {
                    \ezpEvent::getInstance()->filter(
                        'tag/edit',
                        array(
                            'tag'          => $tag,
                            'oldParentTag' => $oldParentTag,
                            'newParentTag' => $newParentTag,
                            'move'         => $updatePathString
                        )
                    );
                }

                if ( $updatePathString )
                    $tag->updatePathString();

                if ( $updateDepth )
                    $tag->updateDepth();

                $tag->updateModified();
                $tag->registerSearchObjects();

                $db->commit();

                return $this->viewResult( isset( $Result ) ? $Result : null,  $Module->redirectToView( 'id', array( $tag->attribute( 'id' ) ) ) );
            }
        }

        $tpl = \eZTemplate::factory();

        $tpl->setVariable( 'tag', $tag );
        $tpl->setVariable( 'language', $language );
        $tpl->setVariable( 'can_be_main_language', !\expTagsLanguages::isExtra( $language ) );
        $tpl->setVariable( 'warning', $warning );
        $tpl->setVariable( 'error', $error );

        $Result = array();
        $Result['content']    = $tpl->fetch( 'design:tags/edit.tpl' );
        $Result['ui_context'] = 'edit';
        $Result['path']       = \eZTagsObject::generateModuleResultPath( $tag );

        return $this->viewResult( isset( $Result ) ? $Result : null, null );
    }
}

}
