<?php

namespace moqo\flipbook\fields;

use Craft;
use craft\fields\BaseRelationField;
use moqo\flipbook\elements\Flipbook;

/**
 *     {% set flipbook = entry.myFlipbookField.one() %}
 *     {{ flipbook ? flipbook.render() }}
 */
class FlipbookField extends BaseRelationField
{
    public static function displayName(): string
    {
        return Craft::t('flipbook', 'Flipbook');
    }

    protected static function elementType(): string
    {
        return Flipbook::class;
    }

    public static function defaultSelectionLabel(): string
    {
        return Craft::t('flipbook', 'Kies een flipbook');
    }
}
