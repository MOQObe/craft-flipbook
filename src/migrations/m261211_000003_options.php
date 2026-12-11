<?php

namespace moqo\flipbook\migrations;

use craft\db\Migration;

/** Options editors can change on production (privacy page, consent, privacy text). */
class m261211_000003_options extends Migration
{
    public function safeUp(): bool
    {
        if (! $this->db->tableExists('{{%flipbook_options}}')) {
            $this->createTable('{{%flipbook_options}}', [
                'id' => $this->primaryKey(),
                'key' => $this->string(64)->notNull(),
                'siteId' => $this->integer(),
                'value' => $this->text(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
            ]);
            $this->createIndex(null, '{{%flipbook_options}}', ['key', 'siteId'], false);
        }

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists('{{%flipbook_options}}');

        return true;
    }
}
