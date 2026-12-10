<?php

namespace moqo\flipbook\fields;

use Craft;
use craft\fields\BaseRelationField;
use moqo\flipbook\elements\Flipbook;

/**
 * Relation field to place one or more flipbooks in entries, Matrix blocks, globals...
 *
 *     {% set flipbook = entry.myFlipbookField.one() %}
 *     {{ flipbook ? flipbook.render() }}
 */
class FlipbookField extends BaseRelationField
{
    public static function displayName(): string
    {
        return Craft::t('flipbook', 'Flipbook');
    }

    public static function icon(): string
    {
        return 'book-open';
    }

    public static function elementType(): string
    {
        return Flipbook::class;
    }

    public static function defaultSelectionLabel(): string
    {
        return Craft::t('flipbook', 'Kies een flipbook');
    }
}
