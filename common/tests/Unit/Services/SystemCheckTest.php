<?php

declare(strict_types=1);

namespace common\tests\Unit\Services;

use Codeception\Test\Unit;
use common\models\DisplayDevice;
use common\services\SystemCheck;
use console\controllers\SeedController;
use Yii;

final class SystemCheckTest extends Unit
{
    protected function _before(): void
    {
        Yii::$app->params = array_merge(Yii::$app->params, ['qrSecret' => 'unit-test-secret', 'publicBaseUrl' => 'http://test', 'his.driver' => 'local']);
        $seed = new SeedController('seed', Yii::$app);
        ob_start();
        $seed->actionMaster();
        ob_end_clean();
    }

    public function testWorstStatusWins(): void
    {
        verify(SystemCheck::worst(['ok', 'warn', 'off']))->equals('warn');
        verify(SystemCheck::worst(['ok', 'fail', 'warn']))->equals('fail');
        verify(SystemCheck::worst(['info', 'ok']))->equals('ok');
        verify(SystemCheck::worst(['off']))->equals('off');
    }

    public function testEveryCheckReturnsAStatusWithoutThrowing(): void
    {
        Yii::$app->params['centrifugo.enabled'] = false;
        Yii::$app->params['line.channelSecret'] = '';
        foreach (array_keys(SystemCheck::CHECKS) as $key) {
            if ($key === 'public') {
                continue;   // ต้องออกเครือข่าย
            }
            $r = (new SystemCheck())->run($key);
            verify(['ok', 'warn', 'fail', 'off'])->arrayContains($r['status']);
            verify($r['detail'])->notEmpty();
        }
        verify((new SystemCheck())->run('db')['status'])->equals('ok');
        verify((new SystemCheck())->run('his')['status'])->equals('warn');        // ยังใช้ข้อมูลตัวอย่าง
    }

    public function testDisplaysReportOnlineAndVoice(): void
    {
        $tvs = DisplayDevice::find()->orderBy('id')->all();
        verify(count($tvs))->greaterThan(1);
        $tvs[0]->updateAttributes(['last_seen_at' => date('Y-m-d H:i:s'), 'layout_config' => ['voice' => 'clips']]);
        $tvs[1]->updateAttributes(['last_seen_at' => date('Y-m-d H:i:s', time() - 3600)]);

        $r = (new SystemCheck())->run('displays');
        verify($r['items'][0]['status'])->equals('ok');
        verify($r['items'][1]['status'])->equals('fail');
        verify($r['status'])->equals('fail');
        verify($r['detail'])->stringContainsString('ออนไลน์ 1/');
    }

    public function testUnknownCheckIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new SystemCheck())->run('shell');
    }
}
