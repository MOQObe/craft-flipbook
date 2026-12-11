<?php

namespace moqo\flipbook\migrations;

use craft\db\Migration;

/** Interactive zones (links, page jumps, videos) drawn on the pages. */
class m261211_000001_add_hotspots extends Migration
{
    public function safeUp(): bool
    {
        if (! $this->db->columnExists('{{%flipbook_flipbooks}}', 'hotspots')) {
            $this->addColumn('{{%flipbook_flipbooks}}', 'hotspots', $this->json());
        }

        return true;
    }

    public function safeDown(): bool
    {
        return true;
    }
}
