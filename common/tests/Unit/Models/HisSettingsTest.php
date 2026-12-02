<?php

declare(strict_types=1);

namespace common\tests\Unit\Models;

use Codeception\Test\Unit;
use common\models\AdminAudit;
use common\models\HisSettings;
use common\services\his\HosxpAdapter;
use common\services\his\LocalHisAdapter;
use console\controllers\HisController;
use Yii;

/**
 * ตั้งค่า HOSxP จากหน้าเว็บ: ค่าเริ่มจากไฟล์ config, บันทึกแบบเข้ารหัส, ทดสอบก่อนบันทึก (ฐานจำลอง hosxp_test)
 */
final class HisSettingsTest extends Unit
{
    protected function _before(): void
    {
        Yii::$app->params = array_merge(Yii::$app->params, ['qrSecret' => 'unit-test-secret', 'his.driver' => 'local', 'his.hnLength' => 9]);
        Yii::$app->db->createCommand()->delete('{{%app_setting}}')->execute();
        $mock = HisController::writableMock(Yii::$app->get('hosxp'));
        HisController::createMockSchema($mock);
        $mock->createCommand('DELETE FROM ovst')->execute();
        $mock->createCommand('DELETE FROM patient')->execute();
        $mock->createCommand()->insert('patient', ['hn' => '000012345', 'pname' => 'ด.ญ.', 'fname' => 'ปิยดา', 'lname' => 'สุขใจ', 'birthday' => '2026-01-01'])->execute();
        $mock->createCommand()->insert('ovst', ['vn' => '691202081502', 'hn' => '000012345', 'vstdate' => date('Y-m-d'), 'vsttime' => '08:15:02'])->execute();
    }

    protected function _after(): void
    {
        Yii::$app->db->createCommand()->delete('{{%app_setting}}')->execute();
    }

    private function fromComponent(): HisSettings
    {
        $s = HisSettings::current();
        $s->driver = 'hosxp';
        return $s;
    }

    public function testDefaultsComeFromConfigFile(): void
    {
        $s = HisSettings::current();
        verify($s->isStored())->false();
        verify($s->driver)->equals('local');
        verify($s->dbname)->equals('hosxp_test');
        verify($s->mode)->equals('socket');
        verify(HisSettings::adapter())->instanceOf(LocalHisAdapter::class);
    }

    public function testConnectionTestPassesAndMasksName(): void
    {
        $steps = $this->fromComponent()->test('691202081502');
        verify(in_array('fail', array_column($steps, 'status'), true))->false();
        $last = end($steps);
        verify($last['detail'])->stringContainsString('HN 000012345');
        verify($last['detail'])->stringContainsString('ปิ***');
        verify($last['detail'])->stringNotContainsString('ปิยดา');
    }

    public function testWrongDatabaseFailsWithHint(): void
    {
        $s = $this->fromComponent();
        $s->dbname = 'no_such_db_x';
        $steps = $s->test();
        $last = end($steps);
        verify($last['status'])->equals('fail');
        verify($last['step'])->equals('เข้าสู่ระบบฐานข้อมูล');
    }

    public function testUnreachableHostStopsAtNetworkStep(): void
    {
        $s = $this->fromComponent();
        $s->mode = 'tcp';
        $s->socket = '';
        $s->host = '127.0.0.1';
        $s->port = 1;   // ไม่มีบริการ
        $s->timeout = 2;
        $steps = $s->test();
        verify(count($steps))->equals(1);
        verify($steps[0]['status'])->equals('fail');
    }

    public function testValidation(): void
    {
        $s = new HisSettings(['driver' => 'hosxp', 'mode' => 'tcp', 'host' => '', 'dbname' => 'hos; DROP', 'username' => '', 'charset' => 'latin9']);
        verify($s->validate())->false();
        $keys = array_keys($s->errors);
        sort($keys);
        verify($keys)->equals(['charset', 'dbname', 'host', 'username']);
        // โหมด tcp ล้าง socket ทิ้ง
        $s = new HisSettings(['driver' => 'hosxp', 'mode' => 'tcp', 'host' => '10.0.0.5', 'socket' => '/tmp/x.sock', 'dbname' => 'hos', 'username' => 'ro']);
        verify($s->validate())->true();
        verify($s->socket)->equals('');
        verify($s->dsn())->equals('mysql:host=10.0.0.5;port=3306;dbname=hos');
    }

    public function testSaveEncryptsPasswordKeepsItWhenBlankAndAudits(): void
    {
        $s = $this->fromComponent();
        $s->password = 'S3cret-pass';
        verify($s->save())->true();

        $raw = (string)(new \yii\db\Query())->select('value')->from('{{%app_setting}}')->where(['name' => 'his'])->scalar();
        verify($raw)->stringNotContainsString('S3cret-pass');
        verify(json_decode($raw, true)['password'])->notEmpty();

        $cur = HisSettings::current();
        verify($cur->isStored())->true();
        verify($cur->driver)->equals('hosxp');
        verify($cur->hasPassword())->true();
        verify($cur->password)->equals('');               // ไม่ส่งรหัสกลับไปที่ฟอร์ม
        verify($cur->connection()->password)->equals('S3cret-pass');

        $cur->charset = 'utf8';
        verify($cur->save())->true();                     // รหัสผ่านว่าง = ใช้รหัสเดิม
        verify(HisSettings::current()->connection()->password)->equals('S3cret-pass');

        $audit = AdminAudit::find()->where(['entity' => 'setting'])->orderBy(['id' => SORT_DESC])->one();
        verify($audit->changes)->arrayHasKey('charset');
        verify(json_encode($audit->changes))->stringNotContainsString('S3cret');
    }

    public function testStoredSettingsDriveTheAdapterAndResetRestoresConfig(): void
    {
        $s = $this->fromComponent();
        $s->hnLength = 7;
        verify($s->save())->true();
        verify(HisSettings::adapter())->instanceOf(HosxpAdapter::class);
        verify(HisSettings::adapter()->findVisit('691202081502')['hn'])->equals('000012345');

        HisSettings::reset();
        verify(HisSettings::current()->isStored())->false();
        verify(HisSettings::adapter())->instanceOf(LocalHisAdapter::class);
    }

    public function testChangedSecretKeyIsDetected(): void
    {
        $s = $this->fromComponent();
        $s->password = 'abc';
        $s->save();
        Yii::$app->params['qrSecret'] = 'rotated-secret';
        $cur = HisSettings::current();
        verify($cur->isPasswordBroken())->true();
        verify($cur->hasPassword())->false();
    }
}
