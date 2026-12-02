<?php

use common\rbac\Rbac;
use yii\db\Migration;

/**
 * ตั้งค่าที่แก้ได้จากหน้าเว็บ (เริ่มจากการเชื่อมต่อ HOSxP) + สิทธิ์ system.manage
 * ค่าใน app_setting มีผลเหนือ params / component `hosxp` ใน main-local.php
 */
class m261202_000005_app_setting extends Migration
{
    public function safeUp()
    {
        $this->createTable('{{%app_setting}}', [
            'name' => $this->string(64)->notNull(),
            'value' => $this->json(),
            'updated_at' => $this->dateTime()->notNull(),
            'updated_by' => $this->integer()->null(),
            'PRIMARY KEY ([[name]])',
        ], $this->db->driverName === 'mysql' ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB' : null);
        $this->addForeignKey('fk_setting_user', '{{%app_setting}}', 'updated_by', '{{%user}}', 'id', 'SET NULL', 'CASCADE');

        $auth = Yii::$app->authManager;
        $auth->invalidateCache();
        Rbac::sync($auth);
        Rbac::flushWebCaches();
    }

    public function safeDown()
    {
        $this->dropTable('{{%app_setting}}');
        $auth = Yii::$app->authManager;
        if ($p = $auth->getPermission('system.manage')) {
            $auth->remove($p);
        }
    }
}
