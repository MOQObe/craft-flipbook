<?php

namespace moqo\flipbook\migrations;

use craft\db\Migration;

/** Views, unique visitors, interactions and downloads, copied from the service. */
class m261211_000000_add_stats extends Migration
{
    public function safeUp(): bool
    {
        foreach (['views', 'uniqueVisitors', 'interactions', 'downloads'] as $column) {
            if (! $this->db->columnExists('{{%flipbook_flipbooks}}', $column)) {
                $this->addColumn('{{%flipbook_flipbooks}}', $column, $this->integer()->notNull()->defaultValue(0));
            }
        }
        if (! $this->db->columnExists('{{%flipbook_flipbooks}}', 'statsUpdatedAt')) {
            $this->addColumn('{{%flipbook_flipbooks}}', 'statsUpdatedAt', $this->dateTime());
        }

        return true;
    }

    public function safeDown(): bool
    {
        return true;
    }
}
