<?php

use yii\db\Migration;

/**
 * SmartQueue core schema (ตาม ER Diagram ในเอกสารนำเสนอ).
 */
class m261130_000001_create_smartqueue_schema extends Migration
{
    public function safeUp()
    {
        $opt = $this->db->driverName === 'mysql'
            ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB'
            : null;

        $this->addColumn('{{%user}}', 'fullname', $this->string(150)->after('username'));
        $this->addColumn('{{%user}}', 'role', $this->string(20)->notNull()->defaultValue('staff')->after('fullname'));

        // ---------- master / config ----------
        $this->createTable('{{%service_point}}', [
            'id' => $this->primaryKey(),
            'code' => $this->string(10)->notNull()->unique(),
            'name' => $this->string(100)->notNull(),
            'name_en' => $this->string(100),
            'prefix' => $this->char(1)->notNull(),
            'color' => $this->string(20)->notNull()->defaultValue('teal'),
            'sort_order' => $this->integer()->notNull()->defaultValue(0),
            'is_active' => $this->boolean()->notNull()->defaultValue(1),
        ], $opt);

        $this->createTable('{{%service_room}}', [
            'id' => $this->primaryKey(),
            'service_point_id' => $this->integer()->notNull(),
            'code' => $this->string(20)->notNull(),
            'name' => $this->string(100)->notNull(),
            'room_type' => "ENUM('screen','exam','vaccine','cashier') NOT NULL",
            'color' => $this->string(20),
            'sort_order' => $this->integer()->notNull()->defaultValue(0),
            'is_open' => $this->boolean()->notNull()->defaultValue(1),
        ], $opt);
        $this->createIndex('ux_room_point_code', '{{%service_room}}', ['service_point_id', 'code'], true);
        $this->addForeignKey('fk_room_point', '{{%service_room}}', 'service_point_id', '{{%service_point}}', 'id', 'CASCADE', 'CASCADE');

        $this->createTable('{{%route}}', [
            'id' => $this->primaryKey(),
            'name' => $this->string(100)->notNull(),
            'is_active' => $this->boolean()->notNull()->defaultValue(1),
        ], $opt);

        $this->createTable('{{%route_step}}', [
            'id' => $this->primaryKey(),
            'route_id' => $this->integer()->notNull(),
            'step_no' => $this->integer()->notNull(),
            'service_point_id' => $this->integer()->notNull(),
            'room_type' => "ENUM('screen','exam','vaccine','cashier') NOT NULL",
            'label' => $this->string(100)->notNull(),
            'is_optional' => $this->boolean()->notNull()->defaultValue(0),
        ], $opt);
        $this->createIndex('ux_route_step', '{{%route_step}}', ['route_id', 'step_no'], true);
        $this->addForeignKey('fk_step_route', '{{%route_step}}', 'route_id', '{{%route}}', 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKey('fk_step_point', '{{%route_step}}', 'service_point_id', '{{%service_point}}', 'id', 'RESTRICT', 'CASCADE');

        $this->createTable('{{%display_device}}', [
            'id' => $this->primaryKey(),
            'service_point_id' => $this->integer()->notNull(),
            'device_key' => $this->string(64)->notNull()->unique(),
            'name' => $this->string(100),
            'layout_config' => $this->json(),
            'last_seen_at' => $this->dateTime(),
        ], $opt);
        $this->addForeignKey('fk_display_point', '{{%display_device}}', 'service_point_id', '{{%service_point}}', 'id', 'CASCADE', 'CASCADE');

        $this->createTable('{{%announcement}}', [
            'id' => $this->primaryKey(),
            'service_point_id' => $this->integer()->null()->comment('NULL = ทุกจุด'),
            'message' => $this->string(500)->notNull(),
            'is_active' => $this->boolean()->notNull()->defaultValue(1),
            'sort_order' => $this->integer()->notNull()->defaultValue(0),
        ], $opt);

        // ---------- patient / visit (synced read-only from HIS) ----------
        $this->createTable('{{%patient}}', [
            'hn' => $this->string(20)->notNull(),
            'pname' => $this->string(30),
            'fname' => $this->string(100)->notNull(),
            'lname' => $this->string(100),
            'birthdate' => $this->date(),
            'PRIMARY KEY ([[hn]])',
        ], $opt);

        $this->createTable('{{%visit}}', [
            'vn' => $this->string(20)->notNull(),
            'hn' => $this->string(20)->notNull(),
            'route_id' => $this->integer()->null(),
            'visit_date' => $this->date()->notNull(),
            'synced_at' => $this->dateTime(),
            'PRIMARY KEY ([[vn]])',
        ], $opt);
        $this->createIndex('ix_visit_hn_date', '{{%visit}}', ['hn', 'visit_date']);
        $this->addForeignKey('fk_visit_patient', '{{%visit}}', 'hn', '{{%patient}}', 'hn', 'RESTRICT', 'CASCADE');
        $this->addForeignKey('fk_visit_route', '{{%visit}}', 'route_id', '{{%route}}', 'id', 'SET NULL', 'CASCADE');

        // ---------- queue core ----------
        $this->createTable('{{%queue_counter}}', [
            'service_point_id' => $this->integer()->notNull(),
            'queue_date' => $this->date()->notNull(),
            'last_no' => $this->integer()->notNull()->defaultValue(0),
            'PRIMARY KEY ([[service_point_id]], [[queue_date]])',
        ], $opt);

        $this->createTable('{{%queue_ticket}}', [
            'id' => $this->bigPrimaryKey(),
            'vn' => $this->string(20)->notNull(),
            'queue_date' => $this->date()->notNull(),
            'service_point_id' => $this->integer()->notNull(),
            'service_room_id' => $this->integer()->null(),
            'room_type' => "ENUM('screen','exam','vaccine','cashier') NOT NULL",
            'queue_no' => $this->string(10)->notNull(),
            'step_no' => $this->integer()->notNull()->defaultValue(0),
            'priority' => $this->tinyInteger()->notNull()->defaultValue(0),
            'status' => "ENUM('WAITING','CALLED','SERVING','SKIPPED','HOLD','COMPLETED','CANCELLED') NOT NULL DEFAULT 'WAITING'",
            'call_count' => $this->tinyInteger()->notNull()->defaultValue(0),
            'note' => $this->string(255),
            'checkin_at' => $this->dateTime()->notNull(),
            'called_at' => $this->dateTime(),
            'served_at' => $this->dateTime(),
            'finished_at' => $this->dateTime(),
        ], $opt);
        $this->createIndex('ix_ticket_board', '{{%queue_ticket}}', ['service_point_id', 'queue_date', 'status', 'priority', 'checkin_at']);
        $this->createIndex('ix_ticket_vn', '{{%queue_ticket}}', ['vn', 'queue_date']);
        $this->addForeignKey('fk_ticket_visit', '{{%queue_ticket}}', 'vn', '{{%visit}}', 'vn', 'RESTRICT', 'CASCADE');
        $this->addForeignKey('fk_ticket_point', '{{%queue_ticket}}', 'service_point_id', '{{%service_point}}', 'id', 'RESTRICT', 'CASCADE');
        $this->addForeignKey('fk_ticket_room', '{{%queue_ticket}}', 'service_room_id', '{{%service_room}}', 'id', 'SET NULL', 'CASCADE');

        $this->createTable('{{%queue_event}}', [
            'id' => $this->bigPrimaryKey(),
            'queue_ticket_id' => $this->bigInteger()->notNull(),
            'service_point_id' => $this->integer()->notNull(),
            'user_id' => $this->integer()->null(),
            'action' => $this->string(20)->notNull(),
            'payload' => $this->json(),
            'created_at' => $this->dateTime()->notNull(),
        ], $opt);
        $this->createIndex('ix_event_point', '{{%queue_event}}', ['service_point_id', 'id']);
        $this->addForeignKey('fk_event_ticket', '{{%queue_event}}', 'queue_ticket_id', '{{%queue_ticket}}', 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKey('fk_event_user', '{{%queue_event}}', 'user_id', '{{%user}}', 'id', 'SET NULL', 'CASCADE');

        $this->createTable('{{%staff_assignment}}', [
            'id' => $this->primaryKey(),
            'user_id' => $this->integer()->notNull(),
            'service_room_id' => $this->integer()->notNull(),
            'work_date' => $this->date()->notNull(),
        ], $opt);
        $this->createIndex('ux_assign', '{{%staff_assignment}}', ['user_id', 'work_date'], true);
        $this->addForeignKey('fk_assign_user', '{{%staff_assignment}}', 'user_id', '{{%user}}', 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKey('fk_assign_room', '{{%staff_assignment}}', 'service_room_id', '{{%service_room}}', 'id', 'CASCADE', 'CASCADE');

        // ---------- notification ----------
        $this->createTable('{{%notify_subscription}}', [
            'id' => $this->bigPrimaryKey(),
            'vn' => $this->string(20)->notNull(),
            'channel' => "ENUM('webpush','line') NOT NULL",
            'endpoint' => $this->text()->notNull(),
            'notify_before' => $this->tinyInteger()->notNull()->defaultValue(3),
            'expires_at' => $this->dateTime()->notNull(),
            'created_at' => $this->dateTime()->notNull(),
        ], $opt);
        $this->addForeignKey('fk_sub_visit', '{{%notify_subscription}}', 'vn', '{{%visit}}', 'vn', 'CASCADE', 'CASCADE');

        $this->createTable('{{%notify_log}}', [
            'id' => $this->bigPrimaryKey(),
            'subscription_id' => $this->bigInteger()->notNull(),
            'message' => $this->string(255)->notNull(),
            'result' => "ENUM('sent','failed') NOT NULL",
            'sent_at' => $this->dateTime()->notNull(),
        ], $opt);
        $this->addForeignKey('fk_log_sub', '{{%notify_log}}', 'subscription_id', '{{%notify_subscription}}', 'id', 'CASCADE', 'CASCADE');
    }

    public function safeDown()
    {
        foreach (['notify_log', 'notify_subscription', 'staff_assignment', 'queue_event', 'queue_ticket',
                     'queue_counter', 'visit', 'patient', 'announcement', 'display_device', 'route_step',
                     'route', 'service_room', 'service_point'] as $t) {
            $this->dropTable('{{%' . $t . '}}');
        }
        $this->dropColumn('{{%user}}', 'role');
        $this->dropColumn('{{%user}}', 'fullname');
    }
}
