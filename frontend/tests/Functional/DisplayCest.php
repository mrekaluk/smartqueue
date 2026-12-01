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
    private string $key;
    public function _before(FunctionalTester $I): void
    {
        Yii::$app->params['qrSecret'] = 'test';
        $seed = new SeedController('seed', Yii::$app);
        ob_start();
        $seed->actionMaster();
        ob_end_clean();
        $this->key = DisplayDevice::find()->joinWith('servicePoint p')->where(['p.code' => 'PED'])->one()->device_key;
    }

    public function deviceKeysAreUnguessableAndNotListedPublicly(FunctionalTester $I): void
    {
        $I->assertMatchesRegularExpression('/^tv-[0-9a-f]{12}$/', $this->key);
        $I->amOnRoute('site/index');
        $I->assertStringNotContainsString($this->key, $I->grabPageSource());
        $I->assertStringNotContainsString('device=', $I->grabPageSource());
    }

    public function tvPageHasNoExternalFontsAndPassesVoiceConfig(FunctionalTester $I): void
    {
        $I->amOnRoute('display/index', ['p' => 'PED', 'device' => $this->key, 'test' => 1]);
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
        $I->amOnRoute('display/index', ['p' => 'PED', 'device' => $this->key]);
        $csrf = [$I->grabAttributeFrom('meta[name=csrf-param]', 'content') => $I->grabAttributeFrom('meta[name=csrf-token]', 'content')];
        $I->sendAjaxPostRequest('/index.php?r=display/status', $csrf + ['device' => $this->key, 'voice' => 'clips', 'thai' => 0, 'ua' => 'Android TV test', 'screen' => '1920x1080']);
        $I->seeResponseCodeIs(200);
        $d = DisplayDevice::findOne(['device_key' => $this->key]);
        $I->assertSame('clips', $d->layout_config['voice']);
        $I->assertFalse($d->layout_config['thai']);
        $I->assertNotNull($d->last_seen_at);

        $I->sendAjaxPostRequest('/index.php?r=display/status', $csrf + ['device' => $this->key, 'voice' => '<script>']);
        $d->refresh();
        $I->assertSame('unknown', $d->layout_config['voice']);

        $I->sendAjaxPostRequest('/index.php?r=display/status', $csrf + ['device' => 'NO-SUCH-TV', 'voice' => 'clips']);
        $I->assertStringContainsString('"ok":false', $I->grabPageSource());
    }
}
