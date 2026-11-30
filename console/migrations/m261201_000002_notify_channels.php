<?php

use yii\db\Migration;

/**
 * แจ้งเตือน Web Push + LINE OA
 * - notify_subscription: สถานะ, รหัสเชื่อม LINE, hash ของ endpoint (กันซ้ำ)
 * - notify_log: dedupe_key กันส่งเรื่องเดิมซ้ำต่อช่องทาง
 * - notify_state: ตำแหน่งที่ worker อ่าน queue_event ถึงแล้ว
 */
class m261201_000002_notify_channels extends Migration
{
    public function safeUp()
    {
        $this->addColumn('{{%notify_subscription}}', 'status', "ENUM('pending','active','revoked') NOT NULL DEFAULT 'active' AFTER [[channel]]");
        $this->addColumn('{{%notify_subscription}}', 'endpoint_hash', $this->char(64)->null()->after('endpoint'));
        $this->addColumn('{{%notify_subscription}}', 'link_code', $this->string(12)->null()->after('endpoint_hash'));
        $this->createIndex('ux_sub_vn_endpoint', '{{%notify_subscription}}', ['vn', 'channel', 'endpoint_hash'], true);
        $this->createIndex('ux_sub_link_code', '{{%notify_subscription}}', 'link_code', true);
        $this->createIndex('ix_sub_active', '{{%notify_subscription}}', ['status', 'expires_at']);

        $this->addColumn('{{%notify_log}}', 'dedupe_key', $this->string(80)->notNull()->after('subscription_id'));
        $this->addColumn('{{%notify_log}}', 'error', $this->string(255)->null()->after('result'));
        $this->createIndex('ux_log_dedupe', '{{%notify_log}}', ['subscription_id', 'dedupe_key'], true);

        $this->createTable('{{%notify_state}}', [
            'name' => $this->string(32)->notNull(),
            'value' => $this->string(64)->notNull(),
            'PRIMARY KEY ([[name]])',
        ], $this->db->driverName === 'mysql' ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB' : null);
    }

    public function safeDown()
    {
        $this->dropTable('{{%notify_state}}');
        $this->dropIndex('ux_log_dedupe', '{{%notify_log}}');
        $this->dropColumn('{{%notify_log}}', 'error');
        $this->dropColumn('{{%notify_log}}', 'dedupe_key');
        $this->dropIndex('ix_sub_active', '{{%notify_subscription}}');
        $this->dropIndex('ux_sub_link_code', '{{%notify_subscription}}');
        $this->dropIndex('ux_sub_vn_endpoint', '{{%notify_subscription}}');
        $this->dropColumn('{{%notify_subscription}}', 'link_code');
        $this->dropColumn('{{%notify_subscription}}', 'endpoint_hash');
        $this->dropColumn('{{%notify_subscription}}', 'status');
    }
}
