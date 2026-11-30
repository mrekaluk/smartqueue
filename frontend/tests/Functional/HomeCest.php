<?php

declare(strict_types=1);

namespace frontend\tests\Functional;

use frontend\tests\Support\FunctionalTester;

final class HomeCest
{
    public function homeListsDisplays(FunctionalTester $I): void
    {
        $I->amOnRoute('site/index');
        $I->see('จอแสดงคิว Android TV');
    }

    public function invalidQrIsForbidden(FunctionalTester $I): void
    {
        $I->amOnRoute('q/view', ['t' => 'forged.token']);
        $I->seeResponseCodeIs(403);
        $I->see('QR หมดอายุหรือไม่ถูกต้อง');
    }
}
