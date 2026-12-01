<?php

use common\models\User;
use common\rbac\Rbac;
use yii\db\Migration;

/**
 * สร้าง role/permission และย้ายค่า user.role เดิมเข้า RBAC assignment
 * + ตาราง admin_audit เก็บประวัติการแก้ไขตั้งค่า
 */
class m261201_000003_rbac_roles extends Migration
{
    public function safeUp()
    {
        $auth = Yii::$app->authManager;
        $auth->invalidateCache();
        Rbac::sync($auth);
        foreach (User::find()->all() as $u) {
            Rbac::assign($u, isset(Rbac::ROLES[$u->role]) ? $u->role : User::ROLE_STAFF, $auth);
        }

        $this->createTable('{{%admin_audit}}', [
            'id' => $this->bigPrimaryKey(),
            'user_id' => $this->integer()->null(),
            'action' => $this->string(20)->notNull(),
            'entity' => $this->string(40)->notNull(),
            'entity_id' => $this->string(40)->null(),
            'summary' => $this->string(255)->notNull(),
            'changes' => $this->json(),
            'ip' => $this->string(45)->null(),
            'created_at' => $this->dateTime()->notNull(),
        ], $this->db->driverName === 'mysql' ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB' : null);
        $this->createIndex('ix_audit_entity', '{{%admin_audit}}', ['entity', 'entity_id']);
        $this->createIndex('ix_audit_time', '{{%admin_audit}}', 'created_at');
        $this->addForeignKey('fk_audit_user', '{{%admin_audit}}', 'user_id', '{{%user}}', 'id', 'SET NULL', 'CASCADE');

        // รหัสคิว (prefix) ซ้ำกันไม่ได้ ไม่งั้นเลขบนจอทีวีจะชนกัน
        $this->createIndex('ux_point_prefix', '{{%service_point}}', 'prefix', true);
    }

    public function safeDown()
    {
        $this->dropIndex('ux_point_prefix', '{{%service_point}}');
        $this->dropTable('{{%admin_audit}}');
        Yii::$app->authManager->removeAll();
    }
}
