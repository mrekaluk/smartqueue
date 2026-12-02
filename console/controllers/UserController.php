<?php

namespace console\controllers;

use backend\models\UserForm;
use common\models\User;
use common\rbac\Rbac;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\helpers\Console;

/**
 * จัดการผู้ใช้จาก command line (ใช้สร้างผู้ดูแลระบบคนแรกบนเครื่องจริง)
 *
 *   php yii user/create <username> <role> [--fullname=..] [--email=..]   ถามรหัสผ่านแบบไม่แสดงบนจอ
 *   php yii user/password <username>                                    ตั้งรหัสผ่านใหม่
 *
 * ใช้กฎเดียวกับหน้า "ผู้ใช้และสิทธิ์" (UserForm) และบันทึกลงประวัติการแก้ไข
 * อ่านรหัสผ่านจาก stdin ได้เมื่อไม่ใช่ terminal (สำหรับสคริปต์ติดตั้ง)
 */
class UserController extends Controller
{
    public string $fullname = '';
    public string $email = '';

    public function options($actionID): array
    {
        return array_merge(parent::options($actionID), $actionID === 'create' ? ['fullname', 'email'] : []);
    }

    public function actionCreate(string $username, string $role): int
    {
        if (!isset(Rbac::ROLES[$role])) {
            $this->stderr('role ต้องเป็น: ' . implode(', ', array_keys(Rbac::ROLES)) . "\n", Console::FG_RED);
            return ExitCode::USAGE;
        }
        $form = new UserForm(new User(['status' => User::STATUS_ACTIVE]));
        $form->username = $username;
        $form->role = $role;
        $form->active = 1;
        $form->fullname = $this->fullname !== '' ? $this->fullname : $this->ask('ชื่อ-นามสกุล');
        $form->email = $this->email !== '' ? $this->email : $this->ask('อีเมล');
        $form->password = $this->secret('รหัสผ่าน');
        $form->password_repeat = $this->secret('ยืนยันรหัสผ่าน');
        return $this->finish($form, "✔ สร้างผู้ใช้ {$username} ({$role}) แล้ว");
    }

    public function actionPassword(string $username): int
    {
        $u = User::findOne(['username' => $username]);
        if (!$u) {
            $this->stderr("ไม่พบผู้ใช้ {$username}\n", Console::FG_RED);
            return ExitCode::DATAERR;
        }
        $form = new UserForm($u);
        $form->password = $this->secret('รหัสผ่านใหม่');
        $form->password_repeat = $this->secret('ยืนยันรหัสผ่านใหม่');
        return $this->finish($form, "✔ ตั้งรหัสผ่านใหม่ให้ {$username} แล้ว (การจดจำเครื่องเดิมหมดอายุ)");
    }

    private function finish(UserForm $form, string $ok): int
    {
        if (!$form->save()) {
            foreach ($form->getFirstErrors() as $e) {
                $this->stderr("✘ {$e}\n", Console::FG_RED);
            }
            return ExitCode::DATAERR;
        }
        $this->stdout($ok . "\n", Console::FG_GREEN);
        return ExitCode::OK;
    }

    private function ask(string $label): string
    {
        return trim((string)Console::prompt($label . ':', ['required' => true]));
    }

    /** อ่านรหัสผ่านโดยไม่แสดงตัวอักษร (terminal) หรือจาก stdin (สคริปต์) */
    private function secret(string $label): string
    {
        if (!stream_isatty(STDIN)) {
            return rtrim((string)fgets(STDIN), "\r\n");
        }
        $this->stdout($label . ': ');
        system('stty -echo');
        try {
            $v = rtrim((string)fgets(STDIN), "\r\n");
        } finally {
            system('stty echo');
            $this->stdout("\n");
        }
        return $v;
    }
}
