<?php
namespace skeeks\cms\search\services;

use yii\db\Query;

/**
 * Text of site sections that a package shows from its own tables. Listed in params: ['cmsSearch' => ['pageTexts' => ['<name>' => Class::class]]],
 * null switches one off. Such sections are found by this text in the "pages" group of StorefrontSuggest.
 */
interface PageTextInterface
{
    /**
     * What a visitor of the current site sees right now, as plain text: the query selects `tree_id` and `text`, a section may have
     * several rows. Drafts, hidden and out of date parts must not be there. Null: this site has none.
     */
    public static function texts(): ?Query;
}
