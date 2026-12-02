<?php

namespace console\controllers;

use common\models\User;
use common\rbac\Rbac;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\helpers\Console;

/**
 *   php yii rbac/sync                 สร้าง/อัปเดต role และ permission ตาม common\rbac\Rbac
 *   php yii rbac/assign <user> <role> กำหนด role ให้ผู้ใช้ (กรณีฉุกเฉิน เช่น ไม่มี admin เหลือ)
 *   php yii rbac/list                 แสดงผู้ใช้และ role
 */
class RbacController extends Controller
{
    public function actionSync(): int
    {
        Yii::$app->authManager->invalidateCache();
        Rbac::sync();
        Rbac::flushWebCaches();
        $this->stdout('✔ RBAC: ' . count(Rbac::ROLES) . ' roles, ' . count(Rbac::PERMISSIONS) . " permissions\n", Console::FG_GREEN);
        return ExitCode::OK;
    }

    public function actionAssign(string $username, string $role): int
    {
        $u = User::findOne(['username' => $username]);
        if (!$u || !isset(Rbac::ROLES[$role])) {
            $this->stderr("ไม่พบผู้ใช้ หรือ role ไม่ถูกต้อง (" . implode(', ', array_keys(Rbac::ROLES)) . ")\n", Console::FG_RED);
            return ExitCode::DATAERR;
        }
        Rbac::assign($u, $role);
        $this->stdout("✔ {$username} → {$role}\n", Console::FG_GREEN);
        return ExitCode::OK;
    }

    public function actionList(): int
    {
        foreach (User::find()->orderBy('username')->all() as $u) {
            $roles = implode(',', array_keys(Yii::$app->authManager->getRolesByUser($u->id)));
            $this->stdout(sprintf("%-12s %-10s %s\n", $u->username, $roles, $u->status === User::STATUS_ACTIVE ? '' : '(ปิดใช้งาน)'));
        }
        return ExitCode::OK;
    }
}
