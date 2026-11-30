<?php

declare(strict_types=1);

namespace common\tests\Unit\Services;

use Codeception\Test\Unit;
use common\models\Patient;
use common\models\ServicePoint;
use common\models\Visit;
use common\services\his\HosxpAdapter;
use common\services\his\LocalHisAdapter;
use common\services\QueueException;
use common\services\QueueService;
use console\controllers\HisController;
use console\controllers\SeedController;
use Yii;
use yii\db\Connection;

/**
 * HosxpAdapter กับฐาน HOSxP จำลอง (hosxp_test) ที่มีโครงสร้างตาราง ovst / patient แบบ HOSxP
 */
final class HosxpAdapterTest extends Unit
{
    private Connection $mock;
    private HosxpAdapter $his;
    private string $vn;
    private string $today;

    protected function _before(): void
    {
        Yii::$app->params = array_merge(Yii::$app->params, ['qrSecret' => 'unit-test-secret', 'publicBaseUrl' => 'http://test']);
        $seed = new SeedController('seed', Yii::$app);
        ob_start();
        $seed->actionMaster();
        ob_end_clean();

        $this->mock = HisController::writableMock(Yii::$app->get('hosxp'));
        HisController::createMockSchema($this->mock);
        $this->mock->createCommand('DELETE FROM ovst')->execute();
        $this->mock->createCommand('DELETE FROM patient')->execute();

        $this->today = date('Y-m-d');
        $yymmdd = sprintf('%02d', ((int)date('Y') + 543) % 100) . date('md');
        $this->vn = $yymmdd . '081502';
        $this->mock->createCommand()->batchInsert('patient', ['hn', 'pname', 'fname', 'lname', 'birthday'], [
            ['000012345', 'ด.ญ.', ' ปิยดา ', 'สุขใจ ', date('Y-m-d', strtotime('-8 months'))],
            ['000077777', 'ด.ช.', 'ภูมิ', '', '0000-00-00'],
        ])->execute();
        $this->mock->createCommand()->batchInsert('ovst', ['vn', 'hn', 'vstdate', 'vsttime'], [
            [$this->vn, '000012345', $this->today, '08:15:02'],
            [$yymmdd . '070000', '000012345', $this->today, '07:00:00'],                       // visit แรกของวัน
            ['671231090000', '000012345', '2024-12-31', '09:00:00'],                            // visit เก่า
            [$yymmdd . '093000', '000077777', $this->today, '09:30:00'],
        ])->execute();

        $this->his = new HosxpAdapter(Yii::$app->get('hosxp'), new LocalHisAdapter(), 9);
    }

    public function testFindVisitMapsHosxpColumnsAndTrimsPadding(): void
    {
        $row = $this->his->findVisit($this->vn);
        verify($row)->equals([
            'vn' => $this->vn,
            'hn' => '000012345',
            'visit_date' => $this->today,
            'pname' => 'ด.ญ.',
            'fname' => 'ปิยดา',
            'lname' => 'สุขใจ',
            'birthdate' => date('Y-m-d', strtotime('-8 months')),
        ]);
    }

    public function testEmptyNamesAndZeroDatesBecomeNull(): void
    {
        $row = $this->his->findTodayVisitByHn('77777');
        verify($row['lname'])->null();
        verify($row['birthdate'])->null();
    }

    public function testHnIsZeroPaddedAndLatestVisitTodayWins(): void
    {
        verify($this->his->findTodayVisitByHn('12345')['vn'])->equals($this->vn);
        verify($this->his->findTodayVisitByHn('000012345')['vn'])->equals($this->vn);
    }

    public function testUnknownOrMalformedInputReturnsNullWithoutQuerying(): void
    {
        verify($this->his->findVisit('999999999999'))->null();
        verify($this->his->findVisit("1' OR '1'='1"))->null();
        verify($this->his->findTodayVisitByHn('1234567890'))->null();   // ยาวเกิน HN
    }

    public function testConnectionIsReadOnly(): void
    {
        $this->expectException(\yii\db\Exception::class);
        Yii::$app->get('hosxp')->createCommand('DELETE FROM ovst WHERE 1=0')->execute();
    }

    public function testCheckinThroughHosxpSyncsPatientAndVisitLocally(): void
    {
        $q = new QueueService($this->his);
        $r = $q->checkin('12345', ServicePoint::findOne(['code' => 'PED']), null);

        verify($r['ticket']->vn)->equals($this->vn);
        verify($r['ticket']->priority)->equals(1);   // อายุ < 1 ปี
        verify(Patient::findOne('000012345')->fname)->equals('ปิยดา');
        verify(Visit::findOne($this->vn)->synced_at)->notNull();
    }

    public function testOldVisitIsRejected(): void
    {
        $this->expectException(QueueException::class);
        (new QueueService($this->his))->checkin('671231090000', ServicePoint::findOne(['code' => 'PED']), null);
    }

    public function testFallsBackToSyncedCopyWhenHosxpIsDown(): void
    {
        $point = ServicePoint::findOne(['code' => 'PED']);
        (new QueueService($this->his))->checkin($this->vn, $point, null);   // sync ไว้แล้ว

        $down = new HosxpAdapter(new Connection([
            'dsn' => 'mysql:unix_socket=/tmp/no-such.sock;dbname=hosxp_test',
            'attributes' => [\PDO::ATTR_TIMEOUT => 1],
        ]), new LocalHisAdapter(), 9);

        verify($down->findVisit($this->vn)['hn'])->equals('000012345');
        $r = (new QueueService($down))->checkin($this->vn, $point, null);
        verify($r['existing'])->true();
    }

    public function testNewPatientWhenHosxpIsDownGetsClearMessage(): void
    {
        $down = new HosxpAdapter(new Connection(['dsn' => 'mysql:unix_socket=/tmp/no-such.sock;dbname=hosxp_test']), new LocalHisAdapter(), 9);
        $this->expectException(QueueException::class);
        $this->expectExceptionMessage('เชื่อมต่อ HOSxP ไม่ได้');
        $down->findVisit($this->vn);
    }
}
