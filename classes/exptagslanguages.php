<?php
/**
 * The languages of a tag, with a kernel that has more than 62 of them and with one that does not.
 *
 * A language with a bit is in eztags.language_mask, and its keyword has the bit as language_id. The kernel's languages
 * without a bit (expExtraLanguage) can be in no mask: their keywords are in eztags_keyword all the same, with their code
 * in locale and language_id 0, and count when they are published. The main language of a tag always has a bit.
 */
class expTagsLanguages
{
    /** What the tables hold, for the language filter of the kernel (expExtraLanguageFilter); an older kernel ignores it */
    const TAG = 'tag';
    const KEYWORD = 'tag_keyword';

    /**
     * Whether the language has no bit.
     *
     * @param mixed $language eZContentLanguage, or false for one the site does not have
     * @return bool
     */
    static public function isExtra( $language )
    {
        return is_object( $language ) && method_exists( $language, 'isExtra' ) && $language->isExtra();
    }

    /**
     * eztags_keyword.language_id of a keyword in the language, without the bit for "always available".
     *
     * @param eZContentLanguage $language
     * @return int
     */
    static public function keywordLanguageID( $language )
    {
        return self::isExtra( $language ) ? 0 : (int) $language->attribute( 'id' );
    }

    /**
     * The languages a tag can be created in.
     *
     * @param eZContentLanguage[] $languages
     * @return eZContentLanguage[]
     */
    static public function mainLanguages( array $languages )
    {
        return array_values( array_filter( $languages, function ( $language ) { return !expTagsLanguages::isExtra( $language ); } ) );
    }

    /**
     * Whether the site has a language without a bit.
     *
     * @return bool
     */
    static public function hasExtra()
    {
        return method_exists( 'eZContentLanguage', 'extraIDs' ) && (bool) eZContentLanguage::extraIDs();
    }
}
