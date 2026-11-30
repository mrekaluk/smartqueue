<?php

declare(strict_types=1);

namespace common\tests\Unit\Services;

use Codeception\Test\Unit;
use common\helpers\NameMasker;
use common\helpers\QrToken;
use common\models\QueueEvent;
use common\models\QueueTicket as T;
use common\models\ServicePoint;
use common\models\ServiceRoom;
use common\services\BoardService;
use common\services\QueueException;
use common\services\QueueService;
use console\controllers\SeedController;
use Yii;

final class QueueServiceTest extends Unit
{
    private QueueService $q;
    private BoardService $board;
    private string $vnPrefix;

    protected function _before(): void
    {
        Yii::$app->params = array_merge(Yii::$app->params, [
            'qrSecret' => 'unit-test-secret',
            'publicBaseUrl' => 'http://test',
            'queue.maxCalls' => 3,
            'queue.notifyBefore' => 3,
        ]);
        $seed = new SeedController('seed', Yii::$app);
        ob_start();
        $seed->actionMaster();
        $seed->actionDemo(10);
        ob_end_clean();
        $this->q = Yii::$container->get(QueueService::class);
        $this->board = Yii::$container->get(BoardService::class);
        $this->vnPrefix = sprintf('%02d', ((int)date('Y') + 543) % 100) . date('md');
    }

    private function vn(int $i): string
    {
        return $this->vnPrefix . sprintf('%06d', $i);
    }

    private function point(string $code): ServicePoint
    {
        return ServicePoint::findOne(['code' => $code]);
    }

    private function room(string $point, string $code): ServiceRoom
    {
        return ServiceRoom::findOne(['service_point_id' => $this->point($point)->id, 'code' => $code]);
    }

    public function testCheckinIssuesSequentialNumbersWithPrefix(): void
    {
        $a = $this->q->checkin($this->vn(1), $this->point('PED'))['ticket'];
        $b = $this->q->checkin($this->vn(2), $this->point('PED'))['ticket'];
        $w = $this->q->checkin($this->vn(3), $this->point('WCC'))['ticket'];

        $this->assertMatchesRegularExpression('/^K\d{3}$/', $a->queue_no);
        $this->assertSame((int)substr($a->queue_no, 1) + 1, (int)substr($b->queue_no, 1));
        $this->assertSame('W', $w->queue_no[0]);
        $this->assertSame('screen', $a->room_type, 'เด็กป่วยเริ่มที่คัดกรอง');
        $this->assertSame(1, (int)$a->step_no);
    }

    public function testRescanSameVnReturnsExistingTicket(): void
    {
        $first = $this->q->checkin($this->vn(1), $this->point('PED'));
        $again = $this->q->checkin($this->vn(1), $this->point('PED'));
        $this->assertFalse($first['existing']);
        $this->assertTrue($again['existing']);
        $this->assertSame($first['ticket']->id, $again['ticket']->id);
    }

    public function testCheckinByHnAndByQrToken(): void
    {
        $hn = (string)Yii::$app->db->createCommand('SELECT hn FROM visit WHERE vn=:v', [':v' => $this->vn(4)])->queryScalar();
        $byHn = $this->q->checkin($hn, $this->point('PED'))['ticket'];
        $this->assertSame($this->vn(4), $byHn->vn);

        $url = QrToken::url($this->vn(5));
        $byQr = $this->q->checkin($url, $this->point('WCC'))['ticket'];
        $this->assertSame($this->vn(5), $byQr->vn);
    }

    public function testUnknownVnAndForgedTokenAreRejected(): void
    {
        $this->expectException(QueueException::class);
        $this->q->checkin('999999999999', $this->point('PED'));
    }

    public function testForgedQrTokenRejected(): void
    {
        $token = QrToken::make($this->vn(1));
        $this->assertSame($this->vn(1), QrToken::verify($token));
        $this->assertNull(QrToken::verify($token . 'x'));
        $this->assertNull(QrToken::verify(QrToken::make($this->vn(1), '20000101')), 'หมดอายุเมื่อข้ามวัน');
    }

    public function testCallNextFollowsPriorityThenArrival(): void
    {
        $t1 = $this->q->checkin($this->vn(1), $this->point('PED'))['ticket'];
        $t2 = $this->q->checkin($this->vn(2), $this->point('PED'))['ticket'];
        $t2->priority = T::PRIORITY_URGENT;
        $t2->save(false);
        $t1->priority = T::PRIORITY_NORMAL;
        $t1->save(false);

        $scr = $this->room('PED', 'SCR');
        $called = $this->q->callNext($scr);
        $this->assertSame($t2->id, $called->id, 'คิวเร่งด่วนถูกเรียกก่อน');
        $this->assertSame(T::CALLED, $called->status);
        $this->assertSame($scr->id, (int)$called->service_room_id);
    }

    public function testRoomCannotCallNextWhileBusy(): void
    {
        $this->q->checkin($this->vn(1), $this->point('PED'));
        $this->q->checkin($this->vn(2), $this->point('PED'));
        $scr = $this->room('PED', 'SCR');
        $this->q->callNext($scr);
        $this->expectException(QueueException::class);
        $this->q->callNext($scr);
    }

    public function testRecallLimitedToMaxCalls(): void
    {
        $this->q->checkin($this->vn(1), $this->point('PED'));
        $t = $this->q->callNext($this->room('PED', 'SCR'));
        $this->q->recall($t);
        $this->q->recall($t);
        $this->assertSame(3, (int)$t->call_count);
        $this->expectException(QueueException::class);
        $this->q->recall($t);
    }

    public function testSkipThenRequeueGoesToFrontOfLine(): void
    {
        $this->q->checkin($this->vn(1), $this->point('PED'));
        $this->q->checkin($this->vn(2), $this->point('PED'));
        $this->q->checkin($this->vn(3), $this->point('PED'));
        $scr = $this->room('PED', 'SCR');
        $first = $this->q->callNext($scr);
        $this->q->skip($first);
        $this->assertSame(T::SKIPPED, $first->status);

        $this->q->requeue($first);
        $again = $this->q->callNext($scr);
        $this->assertSame($first->id, $again->id, 'คิวที่กลับมาแทรกเป็นลำดับถัดไป');
    }

    public function testFinishAdvancesAlongRouteKeepingNumberWithinPointAndNewNumberAtCashier(): void
    {
        $t = $this->q->checkin($this->vn(1), $this->point('PED'))['ticket'];
        $t = $this->q->callNext($this->room('PED', 'SCR'));
        $exam = $this->q->finish($t);
        $this->assertSame('exam', $exam->room_type);
        $this->assertSame($t->queue_no, $exam->queue_no, 'เลขเดิมภายในจุดเดียวกัน');
        $this->assertSame(T::WAITING, $exam->status);

        $called = $this->q->callNext($this->room('PED', 'EX2'));
        $this->assertSame($exam->id, $called->id);
        $fin = $this->q->finish($called);
        $this->assertSame('cashier', $fin->room_type);
        $this->assertSame('F', $fin->queue_no[0], 'ได้เลขคิวการเงินอัตโนมัติ ไม่ต้องสแกนซ้ำ');

        $done = $this->q->finish($this->q->callNext($this->room('FIN', 'C1')));
        $this->assertNull($done, 'จบเส้นทาง');
    }

    public function testFinishSkippingOptionalCashierEndsVisit(): void
    {
        $this->q->checkin($this->vn(1), $this->point('PED'));
        $exam = $this->q->finish($this->q->callNext($this->room('PED', 'SCR')));
        $next = $this->q->finish($this->q->callNext($this->room('PED', 'EX1')), true);
        $this->assertNull($next, 'ไม่มีค่าใช้จ่าย → ไม่ต้องไปการเงิน');
    }

    public function testWccRouteGoesExamThenVaccine(): void
    {
        $this->q->checkin($this->vn(1), $this->point('WCC'));
        $exam = $this->q->finish($this->q->callNext($this->room('WCC', 'SCR')));
        $vac = $this->q->finish($this->q->callNext($this->room('WCC', 'EX1')));
        $this->assertSame('vaccine', $vac->room_type);
        $this->assertSame($exam->queue_no, $vac->queue_no);
    }

    public function testTransferToSpecificRoomOnlyThatRoomCanCall(): void
    {
        $this->q->checkin($this->vn(1), $this->point('PED'));
        $exam = $this->q->finish($this->q->callNext($this->room('PED', 'SCR')));
        $this->q->transfer($exam, $this->room('PED', 'EX3'));
        $this->assertNull($this->q->callNext($this->room('PED', 'EX1')), 'ห้องอื่นเรียกคิวที่ระบุห้องไม่ได้');
        $this->assertSame($exam->id, $this->q->callNext($this->room('PED', 'EX3'))->id);
    }

    public function testInvalidTransitionThrows(): void
    {
        $t = $this->q->checkin($this->vn(1), $this->point('PED'))['ticket'];
        $this->expectException(QueueException::class);
        $this->q->finish($t); // WAITING → finish ไม่ได้
    }

    public function testEveryActionIsAudited(): void
    {
        $t = $this->q->checkin($this->vn(1), $this->point('PED'))['ticket'];
        $c = $this->q->callNext($this->room('PED', 'SCR'));
        $this->q->recall($c);
        $actions = QueueEvent::find()->select('action')->where(['queue_ticket_id' => $t->id])->orderBy('id')->column();
        $this->assertSame(['checkin', 'call', 'recall'], $actions);
    }

    public function testPatientStatusShowsPositionAndEta(): void
    {
        $this->q->checkin($this->vn(1), $this->point('PED'));
        $this->q->checkin($this->vn(2), $this->point('PED'));
        $third = $this->q->checkin($this->vn(3), $this->point('PED'))['ticket'];
        foreach ([1, 2] as $i) {
            $tk = T::findOne(['vn' => $this->vn($i), 'service_point_id' => $this->point('PED')->id]);
            $tk->priority = 0;
            $tk->save(false);
        }
        $third->priority = 0;
        $third->save(false);

        $s = $this->board->patient($this->vn(3));
        $this->assertSame($third->queue_no, $s['ticket']['queue_no']);
        $this->assertSame(2, $s['ticket']['ahead']);
        $this->assertGreaterThan(0, $s['ticket']['eta_minutes']);
        $this->assertSame('current', $s['journey'][1]['state']);
    }

    public function testDisplayMasksNames(): void
    {
        $this->q->checkin($this->vn(1), $this->point('PED'));
        $this->q->callNext($this->room('PED', 'SCR'));
        $d = $this->board->display($this->point('PED'));
        $called = array_values(array_filter($d['rooms'], fn($r) => $r['queue_no']))[0];
        $this->assertStringContainsString('***', $called['name_masked']);
        $this->assertNotNull($d['lastCall']);
    }

    public function testNameMaskerKeepsThaiVowelWithConsonant(): void
    {
        $this->assertSame('ด.ญ. ปิ*** สุ***', NameMasker::mask('ด.ญ.', 'ปิยดา', 'สุขใจ'));
        $this->assertSame('ด.ช. ภู*** ว***', NameMasker::mask('ด.ช.', 'ภูมิ', 'วงศ์ไทย'));
    }
}
