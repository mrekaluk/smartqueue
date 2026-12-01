<?php

declare(strict_types=1);

namespace backend\tests\Functional;

use backend\tests\Support\FunctionalTester;
use common\fixtures\UserFixture;

final class LoginCest
{
    public function _fixtures(): array
    {
        return [
            'user' => [
                'class' => UserFixture::class,
                'dataFile' => codecept_data_dir() . 'login_data.php',
            ],
        ];
    }

    public function _before(FunctionalTester $I): void
    {
        \common\rbac\Rbac::sync();
        \common\rbac\Rbac::assign(\common\models\User::findByUsername('erau'), \common\models\User::ROLE_STAFF);
    }

    public function loginUser(FunctionalTester $I): void
    {
        $I->amOnRoute('/site/login');
        $I->fillField('ชื่อผู้ใช้', 'erau');
        $I->fillField('รหัสผ่าน', 'password_0');
        $I->click('login-button');

        $I->see('เลือกห้องที่ประจำวันนี้');
        $I->see('ออกจากระบบ');
    }
}
