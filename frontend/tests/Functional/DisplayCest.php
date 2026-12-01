<?php

declare(strict_types=1);

namespace frontend\tests\Functional;

use common\models\DisplayDevice;
use console\controllers\SeedController;
use frontend\tests\Support\FunctionalTester;
use Yii;

/** จอทีวี: ฟอนต์ในเครื่อง, heartbeat และรายงานโหมดเสียง */
final class DisplayCest
{
    public function _before(FunctionalTester $I): void
    {
        Yii::$app->params['qrSecret'] = 'test';
        $seed = new SeedController('seed', Yii::$app);
        ob_start();
        $seed->actionMaster();
        ob_end_clean();
    }

    public function tvPageHasNoExternalFontsAndPassesVoiceConfig(FunctionalTester $I): void
    {
        $I->amOnRoute('display/index', ['p' => 'PED', 'device' => 'TV-PED', 'test' => 1]);
        $I->seeResponseCodeIs(200);
        $html = $I->grabPageSource();
        $I->assertStringNotContainsString('fonts.googleapis.com', $html);
        $I->assertStringContainsString('fonts.css', $html);
        $I->assertStringContainsString('audio\\/th', $html);
        $I->assertStringContainsString('"sampleNo":"K001"', $html);
        $I->assertStringContainsString('"test":true', $html);
    }

    public function tvReportsVoiceModeAndHeartbeat(FunctionalTester $I): void
    {
        $I->amOnRoute('display/index', ['p' => 'PED', 'device' => 'TV-PED']);
        $csrf = [$I->grabAttributeFrom('meta[name=csrf-param]', 'content') => $I->grabAttributeFrom('meta[name=csrf-token]', 'content')];
        $I->sendAjaxPostRequest('/index.php?r=display/status', $csrf + ['device' => 'TV-PED', 'voice' => 'clips', 'thai' => 0, 'ua' => 'Android TV test', 'screen' => '1920x1080']);
        $I->seeResponseCodeIs(200);
        $d = DisplayDevice::findOne(['device_key' => 'TV-PED']);
        $I->assertSame('clips', $d->layout_config['voice']);
        $I->assertFalse($d->layout_config['thai']);
        $I->assertNotNull($d->last_seen_at);

        $I->sendAjaxPostRequest('/index.php?r=display/status', $csrf + ['device' => 'TV-PED', 'voice' => '<script>']);
        $d->refresh();
        $I->assertSame('unknown', $d->layout_config['voice']);

        $I->sendAjaxPostRequest('/index.php?r=display/status', $csrf + ['device' => 'NO-SUCH-TV', 'voice' => 'clips']);
        $I->assertStringContainsString('"ok":false', $I->grabPageSource());
    }
}
