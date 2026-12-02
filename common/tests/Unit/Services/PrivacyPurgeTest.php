<?php

declare(strict_types=1);

namespace common\tests\Unit\Services;

use Codeception\Test\Unit;
use common\models\NotifySubscription as Sub;
use common\models\Patient;
use common\models\QueueTicket as T;
use common\models\ServicePoint;
use common\models\Visit;
use common\services\his\LocalHisAdapter;
use common\services\QueueService;
use common\services\ReportService;
use console\controllers\PrivacyController;
use console\controllers\SeedController;
use Yii;

final class PrivacyPurgeTest extends Unit
{
    private string $old;
    private string $recent;

    protected function _before(): void
    {
        Yii::$app->params = array_merge(Yii::$app->params, ['qrSecret' => 'unit-test-secret', 'publicBaseUrl' => 'http://test']);
        $seed = new SeedController('seed', Yii::$app);
        ob_start();
        $seed->actionMaster();
        $seed->actionDemo(2);
        ob_end_clean();
        Sub::deleteAll();

        // ผู้ป่วยที่มาครั้งล่าสุด 120 วันก่อน (มีคิวเก่า) และผู้ป่วยที่มาวันนี้
        $this->old = '000099991';
        $oldDate = date('Y-m-d', strtotime('-120 days'));
        (new Patient(['hn' => $this->old, 'pname' => 'ด.ช.', 'fname' => 'ทดสอบ', 'lname' => 'เก่ามาก', 'birthdate' => '2024-01-01']))->save(false);
        (new Visit(['vn' => '680801000001', 'hn' => $this->old, 'visit_date' => $oldDate]))->save(false);
        (new T(['vn' => '680801000001', 'queue_date' => $oldDate, 'service_point_id' => ServicePoint::findOne(['code' => 'PED'])->id,
            'room_type' => 'screen', 'queue_no' => 'K001', 'status' => T::COMPLETED, 'checkin_at' => $oldDate . ' 08:00:00']))->save(false);
        $vn = sprintf('%02d', ((int)date('Y') + 543) % 100) . date('md') . '000001';
        (new QueueService(new LocalHisAdapter()))->checkin($vn, ServicePoint::findOne(['code' => 'PED']));
        $this->recent = Visit::findOne($vn)->hn;

        foreach ([['680801000001', '-3 days'], [$vn, '+1 day']] as $i => [$v, $exp]) {
            (new Sub(['vn' => $v, 'channel' => 'line', 'status' => Sub::ACTIVE, 'endpoint' => 'U' . $i, 'endpoint_hash' => (string)$i,
                'notify_before' => 3, 'expires_at' => date('Y-m-d H:i:s', strtotime($exp)), 'created_at' => date('Y-m-d H:i:s')]))->save(false);
        }
    }

    public function testDryRunCountsWithoutChanging(): void
    {
        verify(PrivacyController::purge(90, true))->equals(['patients' => 1, 'subscriptions' => 1]);
        verify(Patient::findOne($this->old)->fname)->equals('ทดสอบ');
        verify((int)Sub::find()->count())->equals(2);
    }

    public function testOldPatientIsPseudonymizedButHistoryStaysCountable(): void
    {
        verify(PrivacyController::purge(90))->equals(['patients' => 1, 'subscriptions' => 1]);

        verify(Patient::findOne($this->old))->null();
        $visit = Visit::findOne('680801000001');
        verify($visit->hn)->stringStartsWith('X');
        $p = Patient::findOne($visit->hn);
        verify([$p->pname, $p->fname, $p->lname, $p->birthdate])->equals([null, '', null, null]);

        // คิวเก่ายังนับในรายงานได้
        $d = date('Y-m-d', strtotime('-120 days'));
        verify((new ReportService())->summary($d, $d)['all']['visits'])->equals(1);

        // ผู้ป่วยวันนี้ไม่ถูกแตะ, ช่องทางที่ยังไม่หมดอายุยังอยู่
        verify(Patient::findOne($this->recent)->fname)->notEquals('');
        verify(Sub::find()->select('endpoint')->column())->equals(['U1']);
    }

    public function testRunningTwiceChangesNothingMore(): void
    {
        PrivacyController::purge(90);
        verify(PrivacyController::purge(90))->equals(['patients' => 0, 'subscriptions' => 0]);
    }
}
