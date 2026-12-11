<?php

namespace moqo\flipbook\migrations;

use craft\db\Migration;
use craft\db\Table;

class Install extends Migration
{
    public function safeUp(): bool
    {
        if (! $this->db->tableExists('{{%flipbook_flipbooks}}')) {
            $this->createTable('{{%flipbook_flipbooks}}', [
                'id' => $this->integer()->notNull(),
                'assetId' => $this->integer(),
                'remoteId' => $this->string(40),
                'remoteStatus' => $this->string(20),
                'remoteVersion' => $this->integer(),
                'pageCount' => $this->integer(),
                'features' => $this->json(),
                'branding' => $this->json(),
                'urls' => $this->json(),
                'hotspots' => $this->json(),
                'password' => $this->string(1000),
                'error' => $this->text(),
                'syncedAt' => $this->dateTime(),
                'views' => $this->integer()->notNull()->defaultValue(0),
                'uniqueVisitors' => $this->integer()->notNull()->defaultValue(0),
                'interactions' => $this->integer()->notNull()->defaultValue(0),
                'downloads' => $this->integer()->notNull()->defaultValue(0),
                'statsUpdatedAt' => $this->dateTime(),
                'PRIMARY KEY([[id]])',
            ]);
            $this->createIndex(null, '{{%flipbook_flipbooks}}', ['remoteId'], false);
            $this->createIndex(null, '{{%flipbook_flipbooks}}', ['assetId'], false);
            $this->addForeignKey(null, '{{%flipbook_flipbooks}}', ['id'], Table::ELEMENTS, ['id'], 'CASCADE');
            $this->addForeignKey(null, '{{%flipbook_flipbooks}}', ['assetId'], Table::ASSETS, ['id'], 'SET NULL');
        }
        (new m261211_000003_options(['db' => $this->db]))->safeUp();

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists('{{%flipbook_options}}');
        $this->dropTableIfExists('{{%flipbook_flipbooks}}');

        return true;
    }
}
