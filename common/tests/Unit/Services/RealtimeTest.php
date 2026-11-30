<?php

declare(strict_types=1);

namespace common\tests\Unit\Services;

use Codeception\Test\Unit;
use common\models\ServicePoint;
use common\services\his\LocalHisAdapter;
use common\services\QueueService;
use common\services\Realtime;
use console\controllers\SeedController;
use Yii;
use yii\db\Connection;

/** จับข้อความที่จะส่งไป Centrifugo แทนการเรียก HTTP จริง */
final class SpyRealtime extends Realtime
{
    public array $sent = [];

    public function __construct()
    {
        parent::__construct(true, 'http://unused', 'k', 'secret-for-test', 'ws://x');
    }

    public function publish(array $messages): bool
    {
        $this->sent[] = $messages;
        return true;
    }
}

final class RealtimeTest extends Unit
{
    private string $vnPrefix;

    protected function _before(): void
    {
        Yii::$app->params = array_merge(Yii::$app->params, ['qrSecret' => 'unit-test-secret', 'publicBaseUrl' => 'http://test']);
        $seed = new SeedController('seed', Yii::$app);
        ob_start();
        $seed->actionMaster();
        $seed->actionDemo(5);
        ob_end_clean();
        $this->vnPrefix = sprintf('%02d', ((int)date('Y') + 543) % 100) . date('md');
    }

    public function testTokenIsHs256JwtLimitedToGivenChannels(): void
    {
        $rt = new Realtime(true, '', '', 'secret-for-test', 'ws://x');
        [$h, $p, $sig] = explode('.', $rt->token(['point:PED'], 600));
        $dec = static fn(string $s) => json_decode(base64_decode(strtr($s, '-_', '+/')), true);

        verify($dec($h))->equals(['alg' => 'HS256', 'typ' => 'JWT']);
        verify($dec($p)['channels'])->equals(['point:PED']);
        verify($dec($p)['sub'])->equals('');
        verify($dec($p)['exp'])->greaterThan(time() + 590);
        $expected = rtrim(strtr(base64_encode(hash_hmac('sha256', "{$h}.{$p}", 'secret-for-test', true)), '+/', '-_'), '=');
        verify($sig)->equals($expected);
    }

    public function testDisabledRealtimeMeansPollingOnly(): void
    {
        $rt = new Realtime(false);
        verify($rt->clientConfig(['point:PED'], '/t'))->null();
        verify($rt->publish(['point:PED' => ['v' => 1]]))->false();
    }

    public function testPublishFailureIsSwallowedQuickly(): void
    {
        $rt = new Realtime(true, 'http://127.0.0.1:1', 'k', 's', 'ws://x', 0.5);
        $t = microtime(true);
        verify($rt->publish(['point:PED' => ['v' => 1]]))->false();
        verify(microtime(true) - $t)->lessThan(2.0);
    }

    public function testSignalIsSentOnlyAfterOuterCommitWithoutPatientData(): void
    {
        $spy = new SpyRealtime();
        $q = new QueueService(new LocalHisAdapter(), null, $spy);
        $q->checkin($this->vnPrefix . '000001', ServicePoint::findOne(['code' => 'PED']), null);

        verify($spy->sent)->empty();   // ยังอยู่ใน transaction ของ test
        Yii::$app->db->trigger(Connection::EVENT_COMMIT_TRANSACTION);

        verify($spy->sent)->arrayCount(1);
        $msg = $spy->sent[0]['point:PED'];
        verify(array_keys($msg))->equals(['p', 'v', 'a']);
        verify($msg['p'])->equals('PED');
        verify($msg['a'])->equals('checkin');
        verify($msg['v'])->equals((int)\common\models\QueueEvent::find()->max('id'));
    }

    public function testRouteAdvanceSignalsBothPoints(): void
    {
        $spy = new SpyRealtime();
        $q = new QueueService(new LocalHisAdapter(), null, $spy);
        $ped = ServicePoint::findOne(['code' => 'PED']);
        $q->checkin($this->vnPrefix . '000002', $ped, null);
        $t = \common\models\QueueTicket::findOne(['vn' => $this->vnPrefix . '000002']);
        $scr = \common\models\ServiceRoom::findOne(['service_point_id' => $ped->id, 'code' => 'SCR']);
        $q->callTicket($t, $scr, null);
        $t->refresh();
        $q->finish($t, false, null);                         // คัดกรอง → ห้องตรวจ (จุดเดิม)
        $t2 = \common\models\QueueTicket::find()->where(['vn' => $this->vnPrefix . '000002'])->orderBy(['id' => SORT_DESC])->one();
        $ex = \common\models\ServiceRoom::findOne(['service_point_id' => $ped->id, 'code' => 'EX1']);
        $q->callTicket($t2, $ex, null);
        $q->finish($t2, false, null);                        // ห้องตรวจ → การเงิน

        Yii::$app->db->trigger(Connection::EVENT_COMMIT_TRANSACTION);
        verify(array_keys($spy->sent[0]))->equals(['point:PED', 'point:FIN']);
    }

    public function testRollbackDropsPendingSignals(): void
    {
        $spy = new SpyRealtime();
        $q = new QueueService(new LocalHisAdapter(), null, $spy);
        $q->checkin($this->vnPrefix . '000003', ServicePoint::findOne(['code' => 'PED']), null);

        Yii::$app->db->trigger(Connection::EVENT_ROLLBACK_TRANSACTION);
        Yii::$app->db->trigger(Connection::EVENT_COMMIT_TRANSACTION);
        verify($spy->sent)->empty();
    }
}
