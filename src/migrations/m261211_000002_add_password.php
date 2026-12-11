<?php

namespace moqo\flipbook\migrations;

use craft\db\Migration;

/** Password per flipbook (stored encrypted with the site's security key). */
class m261211_000002_add_password extends Migration
{
    public function safeUp(): bool
    {
        if (! $this->db->columnExists('{{%flipbook_flipbooks}}', 'password')) {
            $this->addColumn('{{%flipbook_flipbooks}}', 'password', $this->string(1000));
        }

        return true;
    }

    public function safeDown(): bool
    {
        return true;
    }
}
