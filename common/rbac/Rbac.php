<?php

namespace common\rbac;

use common\models\User;
use Yii;
use yii\rbac\ManagerInterface;

/**
 * สิทธิ์ของ SmartQueue (RBAC DbManager) — แหล่งความจริงเดียวของ role/permission
 * แก้แล้วรัน `php yii rbac/sync` (idempotent; migration เรียกให้ครั้งแรก)
 */
final class Rbac
{
    // permissions
    public const QUEUE_OPERATE = 'queue.operate';       // เรียกคิว/เปิดปิดห้อง
    public const SLIP_VIEW = 'slip.view';               // ใบนำทางทดสอบ
    public const ANNOUNCEMENT_MANAGE = 'announcement.manage';
    public const MASTER_MANAGE = 'master.manage';       // จุด ห้อง เส้นทาง จอทีวี
    public const USER_MANAGE = 'user.manage';
    public const AUDIT_VIEW = 'audit.view';
    public const REPORT_VIEW = 'report.view';
    public const SYSTEM_MANAGE = 'system.manage';       // เชื่อมต่อ HIS และตรวจสอบระบบ

    public const PERMISSIONS = [
        self::QUEUE_OPERATE => 'เรียกคิว เปิด/ปิดห้อง',
        self::SLIP_VIEW => 'พิมพ์ใบนำทางทดสอบ',
        self::ANNOUNCEMENT_MANAGE => 'จัดการประกาศบนจอทีวี',
        self::MASTER_MANAGE => 'ตั้งค่าจุดบริการ ห้อง เส้นทาง จอทีวี',
        self::USER_MANAGE => 'จัดการผู้ใช้และสิทธิ์',
        self::AUDIT_VIEW => 'ดูประวัติการแก้ไขตั้งค่า',
        self::REPORT_VIEW => 'ดู Dashboard / รายงาน',
        self::SYSTEM_MANAGE => 'ตั้งค่าการเชื่อมต่อ HOSxP และทดสอบการเชื่อมต่อระบบ/อุปกรณ์',
    ];

    /** role => [permissions ของตัวเอง, role ลูกที่สืบทอด] */
    public const ROLES = [
        User::ROLE_STAFF => [[self::QUEUE_OPERATE, self::SLIP_VIEW], []],
        User::ROLE_DOCTOR => [[self::QUEUE_OPERATE], []],
        User::ROLE_EXECUTIVE => [[self::REPORT_VIEW], []],
        User::ROLE_HEAD => [[self::ANNOUNCEMENT_MANAGE, self::REPORT_VIEW, self::AUDIT_VIEW], [User::ROLE_STAFF]],
        User::ROLE_ADMIN => [[self::MASTER_MANAGE, self::USER_MANAGE, self::SYSTEM_MANAGE], [User::ROLE_HEAD, User::ROLE_DOCTOR]],
    ];

    public static function sync(?ManagerInterface $auth = null): void
    {
        $auth ??= Yii::$app->authManager;
        foreach (self::PERMISSIONS as $name => $desc) {
            $p = $auth->getPermission($name) ?? $auth->createPermission($name);
            $p->description = $desc;
            $auth->getPermission($name) ? $auth->update($name, $p) : $auth->add($p);
        }
        foreach (self::ROLES as $name => $_) {
            $r = $auth->getRole($name) ?? $auth->createRole($name);
            $r->description = User::ROLES[$name];
            $auth->getRole($name) ? $auth->update($name, $r) : $auth->add($r);
        }
        foreach (self::ROLES as $name => [$perms, $children]) {
            $role = $auth->getRole($name);
            $want = array_merge($perms, $children);
            foreach ($auth->getChildren($name) as $child) {
                if (!in_array($child->name, $want, true)) {
                    $auth->removeChild($role, $child);
                }
            }
            foreach ($perms as $p) {
                $item = $auth->getPermission($p);
                if (!$auth->hasChild($role, $item)) {
                    $auth->addChild($role, $item);
                }
            }
            foreach ($children as $c) {
                $item = $auth->getRole($c);
                if (!$auth->hasChild($role, $item)) {
                    $auth->addChild($role, $item);
                }
            }
        }
    }

    /**
     * ล้าง cache RBAC ของแอป frontend/backend ด้วย (แต่ละแอปมี FileCache ใน runtime ของตัวเอง
     * invalidateCache() จาก console ล้างแค่ของ console → หน้าเว็บยังเห็นสิทธิ์ชุดเก่า)
     */
    public static function flushWebCaches(): void
    {
        $key = Yii::$app->authManager instanceof \yii\rbac\DbManager ? Yii::$app->authManager->cacheKey : 'rbac';
        foreach (['@frontend/runtime/cache', '@backend/runtime/cache'] as $path) {
            $dir = Yii::getAlias($path, false);
            if ($dir && is_dir($dir)) {
                try {
                    (new \yii\caching\FileCache(['cachePath' => $dir]))->delete($key);
                } catch (\Throwable $e) {
                    Yii::warning("flush RBAC cache {$dir}: " . $e->getMessage(), __METHOD__);
                }
            }
        }
    }

    /** ผู้ใช้มีได้ 1 role — เก็บใน RBAC และ user.role (สำหรับแสดงผล/ค้นหา) ให้ตรงกัน */
    public static function assign(User $user, string $role, ?ManagerInterface $auth = null): void
    {
        $auth ??= Yii::$app->authManager;
        if (!isset(self::ROLES[$role])) {
            throw new \InvalidArgumentException("unknown role {$role}");
        }
        $current = array_keys($auth->getRolesByUser($user->id));
        if ($current !== [$role]) {
            $auth->revokeAll($user->id);
            $auth->assign($auth->getRole($role), $user->id);
        }
        if ($user->role !== $role) {
            $user->updateAttributes(['role' => $role]);
        }
    }

    /** จำนวนผู้ดูแลระบบที่ยังใช้งานได้ (กันลบ/ลดสิทธิ์ admin คนสุดท้าย) */
    public static function activeAdminCount(?ManagerInterface $auth = null): int
    {
        $auth ??= Yii::$app->authManager;
        $ids = $auth->getUserIdsByRole(User::ROLE_ADMIN);
        return $ids ? (int)User::find()->where(['id' => $ids, 'status' => User::STATUS_ACTIVE])->count() : 0;
    }
}
