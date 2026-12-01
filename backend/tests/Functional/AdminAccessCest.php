<?php

declare(strict_types=1);

namespace backend\tests\Functional;

use backend\tests\Support\FunctionalTester;
use common\models\AdminAudit;
use common\models\Announcement;
use common\models\User;
use console\controllers\SeedController;
use Yii;

/** สิทธิ์แต่ละบทบาท (RBAC) กับหน้าตั้งค่าและหน้าเรียกคิว */
final class AdminAccessCest
{
    public function _before(FunctionalTester $I): void
    {
        Yii::$app->params['qrSecret'] = 'test';
        $seed = new SeedController('seed', Yii::$app);
        ob_start();
        $seed->actionMaster();
        ob_end_clean();
        if (!User::findByUsername('head')) {
            $u = new User(['username' => 'head', 'email' => 'head@smartqueue.test', 'fullname' => 'หัวหน้า', 'status' => User::STATUS_ACTIVE]);
            $u->setPassword('x-password-1');
            $u->generateAuthKey();
            $u->save(false);
        }
        \common\rbac\Rbac::assign(User::findByUsername('head'), User::ROLE_HEAD);
    }

    private function as(FunctionalTester $I, string $username): void
    {
        $I->amLoggedInAs(User::findByUsername($username));
    }

    private function allowed(FunctionalTester $I, string $route): void
    {
        $I->amOnRoute($route);
        $I->seeResponseCodeIs(200);
    }

    private function denied(FunctionalTester $I, string $route): void
    {
        $I->amOnRoute($route);
        $I->seeResponseCodeIs(403);
    }

    public function adminSeesEverything(FunctionalTester $I): void
    {
        $this->as($I, 'admin');
        foreach (['/admin/point/index', '/admin/room/index', '/admin/route/index', '/admin/announcement/index',
                     '/admin/display/index', '/admin/user/index', '/admin/audit/index', '/station/index'] as $r) {
            $this->allowed($I, $r);
        }
    }

    public function staffOnlyCallsQueue(FunctionalTester $I): void
    {
        $this->as($I, 'nurse');
        $this->allowed($I, '/station/index');
        $this->allowed($I, '/slip/index');
        foreach (['/admin/default/index', '/admin/point/index', '/admin/announcement/index', '/admin/user/index', '/admin/audit/index'] as $r) {
            $this->denied($I, $r);
        }
    }

    public function doctorCannotPrintSlips(FunctionalTester $I): void
    {
        $this->as($I, 'doctor');
        $this->allowed($I, '/station/index');
        $this->denied($I, '/slip/index');
    }

    public function headManagesAnnouncementsNotMasterData(FunctionalTester $I): void
    {
        $this->as($I, 'head');
        $this->allowed($I, '/station/index');
        $this->allowed($I, '/admin/announcement/index');
        $this->allowed($I, '/admin/audit/index');
        $this->denied($I, '/admin/point/index');
        $this->denied($I, '/admin/route/index');
        $this->denied($I, '/admin/user/index');

        $I->amOnRoute('/admin/announcement/create');
        $I->fillField('Announcement[message]', 'ทดสอบประกาศจากหัวหน้า');
        $I->click('เพิ่ม', 'form');
        $I->see('เพิ่ม "ทดสอบประกาศจากหัวหน้า" แล้ว');
        $a = Announcement::findOne(['message' => 'ทดสอบประกาศจากหัวหน้า']);
        $I->assertNotNull($a);
        $I->assertNotNull(AdminAudit::findOne(['entity' => 'announcement', 'entity_id' => (string)$a->id, 'action' => 'create']));
    }

    public function executiveSeesReportsOnly(FunctionalTester $I): void
    {
        $this->as($I, 'exec');
        $this->denied($I, '/station/index');
        $this->denied($I, '/admin/announcement/index');
        $I->amOnRoute('/site/index');
        $I->see('Dashboard วันนี้');
        $this->allowed($I, '/report/today');
        $json = json_decode($I->grabPageSource(), true);
        $I->assertSame(date('Y-m-d'), $json['date']);
        $I->assertArrayHasKey('points', $json);
        $I->amOnRoute('/report/range', ['from' => date('Y-m-d', strtotime('-6 days')), 'to' => date('Y-m-d')]);
        $I->see('รายงานย้อนหลัง');
        $I->see('สรุปรายจุดบริการ');
        $I->amOnRoute('/report/export', ['from' => date('Y-m-d'), 'to' => date('Y-m-d')]);
        $I->seeResponseCodeIs(200);
        $I->assertStringStartsWith('PK', $I->grabPageSource());   // ไฟล์ xlsx (zip)
    }

    public function staffAndDoctorCannotSeeReports(FunctionalTester $I): void
    {
        foreach (['nurse', 'doctor'] as $u) {
            $this->as($I, $u);
            $this->denied($I, '/report/index');
            $this->denied($I, '/report/export');
        }
    }

    public function reportRangeIsCapped(FunctionalTester $I): void
    {
        $this->as($I, 'admin');
        $I->amOnRoute('/report/range', ['from' => '2025-01-01', 'to' => '2026-11-30']);
        $I->see('เลือกได้ไม่เกิน 93 วัน');
    }

    public function sidebarShowsOnlyPermittedMenus(FunctionalTester $I): void
    {
        $this->as($I, 'nurse');
        $I->amOnRoute('/station/index');
        $I->dontSee('ผู้ใช้และสิทธิ์');
        $I->dontSee('จุดบริการ', '.side');
        $this->as($I, 'admin');
        $I->amOnRoute('/admin/default/index');
        $I->see('ผู้ใช้และสิทธิ์', '.side');
    }
}
