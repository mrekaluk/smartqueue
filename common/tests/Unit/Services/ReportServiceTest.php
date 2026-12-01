<?php

declare(strict_types=1);

namespace common\tests\Unit\Services;

use Codeception\Test\Unit;
use common\models\QueueTicket as T;
use common\models\ServicePoint;
use common\models\ServiceRoom;
use common\services\his\LocalHisAdapter;
use common\services\QueueService;
use common\services\ReportService;
use console\controllers\SeedController;
use Yii;

final class ReportServiceTest extends Unit
{
    private QueueService $q;
    private ReportService $r;
    private string $today;
    private string $vnPrefix;

    protected function _before(): void
    {
        Yii::$app->params = array_merge(Yii::$app->params, ['qrSecret' => 'unit-test-secret', 'publicBaseUrl' => 'http://test', 'queue.maxCalls' => 3]);
        $seed = new SeedController('seed', Yii::$app);
        ob_start();
        $seed->actionMaster();
        $seed->actionDemo(6);
        ob_end_clean();
        T::deleteAll();
        $this->q = new QueueService(new LocalHisAdapter());
        $this->r = new ReportService();
        $this->today = date('Y-m-d');
        $this->vnPrefix = sprintf('%02d', ((int)date('Y') + 543) % 100) . date('md');
    }

    private function vn(int $i): string
    {
        return $this->vnPrefix . sprintf('%06d', $i);
    }

    private function scr(): ServiceRoom
    {
        return ServiceRoom::findOne(['service_point_id' => ServicePoint::findOne(['code' => 'PED'])->id, 'code' => 'SCR']);
    }

    /** ตั้งเวลาของคิวและ event ให้แน่นอน (วินาทีนับจาก 08:00) */
    private function times(T $t, int $checkin, ?int $call, ?int $finish): void
    {
        $at = fn(?int $s) => $s === null ? null : $this->today . ' ' . gmdate('H:i:s', 8 * 3600 + $s);
        $t->updateAttributes(['checkin_at' => $at($checkin), 'called_at' => $at($call), 'finished_at' => $at($finish)]);
        Yii::$app->db->createCommand()->update('{{%queue_event}}', ['created_at' => $at($call)], ['queue_ticket_id' => $t->id, 'action' => 'call'])->execute();
    }

    public function testStatsUseInterpolatedMedianAndP90InMinutes(): void
    {
        verify(ReportService::stats([60, 120, 180, 240, null]))->equals(['n' => 4, 'mean' => 2.5, 'median' => 2.5, 'p90' => 3.7, 'max' => 4.0]);
        verify(ReportService::stats([]))->equals(['n' => 0, 'mean' => null, 'median' => null, 'p90' => null, 'max' => null]);
        // ค่าผิดปกติตัวเดียวไม่ดึงมัธยฐาน
        verify(ReportService::stats([300, 300, 300, 300, 36000])['median'])->equals(5.0);
    }

    public function testWaitIsMeasuredToFirstCallEvenAfterSkipAndRecall(): void
    {
        $ped = ServicePoint::findOne(['code' => 'PED']);
        $t = $this->q->checkin($this->vn(1), $ped)['ticket'];
        $this->q->callTicket($t, $this->scr());
        $t->refresh();
        $this->times($t, 0, 600, null);   // เข้าคิว 08:00 เรียกครั้งแรก 08:10
        $this->q->skip($t);
        $t->refresh();
        $this->q->requeue($t);
        $t->refresh();
        $this->q->callTicket($t, $this->scr());
        $t->refresh();
        $t->updateAttributes(['called_at' => $this->today . ' 08:40:00']);   // เรียกซ้ำ 08:40
        $this->q->finish($t, true);
        $t->refresh();
        $t->updateAttributes(['finished_at' => $this->today . ' 08:45:00']);

        $row = array_values(array_filter($this->r->rows($this->today, $this->today), fn($x) => (int)$x['id'] === (int)$t->id))[0];
        verify($row['wait'])->equals(600);       // ไม่ใช่ 40 นาที
        verify($row['service'])->equals(300);    // เรียกล่าสุด → เสร็จ
        verify($row['hour'])->equals(8);
    }

    public function testSummaryCountsVisitsOnceAndNoShows(): void
    {
        $ped = ServicePoint::findOne(['code' => 'PED']);
        foreach ([1, 2, 3] as $i) {
            $this->q->checkin($this->vn($i), $ped);
        }
        $a = $this->q->callNext($this->scr());
        $this->q->finish($a, false);                 // คัดกรองเสร็จ → ได้คิวห้องตรวจ (คนเดิม)
        $b = $this->q->callNext($this->scr());
        $this->q->skip($b);                          // ไม่มาตามเรียก

        $s = $this->r->summary($this->today, $this->today, (int)$ped->id);
        verify($s['all']['visits'])->equals(3);
        verify($s['all']['tickets'])->equals(4);
        verify($s['all']['completed'])->equals(1);
        verify($s['all']['noshow'])->equals(1);
        verify($s['points'][0]['point']->code)->equals('PED');
    }

    public function testDailyFillsEmptyDaysAndHasNoPatientIdentifiers(): void
    {
        $this->q->checkin($this->vn(1), ServicePoint::findOne(['code' => 'PED']));
        $from = date('Y-m-d', strtotime('-2 days'));
        $daily = $this->r->daily($from, $this->today);
        verify(array_column($daily, 'date'))->equals([$from, date('Y-m-d', strtotime('-1 day')), $this->today]);
        verify(array_column($daily, 'visits'))->equals([0, 0, 1]);

        $json = json_encode([$daily, $this->r->summary($from, $this->today), $this->r->today()], JSON_UNESCAPED_UNICODE);
        foreach (['vn', 'hn', 'fname', 'lname', $this->vn(1)] as $k) {
            verify($json)->stringNotContainsString('"' . $k . '"');
        }
        verify($json)->stringNotContainsString($this->vn(1));
    }

    public function testTodayShowsWaitingAndLongestCurrentWait(): void
    {
        $ped = ServicePoint::findOne(['code' => 'PED']);
        $t = $this->q->checkin($this->vn(1), $ped)['ticket'];
        $this->q->checkin($this->vn(2), $ped);
        $t->updateAttributes(['checkin_at' => date('Y-m-d H:i:s', time() - 35 * 60)]);

        $p = array_values(array_filter($this->r->today()['points'], fn($x) => $x['point']['code'] === 'PED'))[0];
        verify($p['waiting'])->equals(2);
        verify($p['longestWaitMin'])->equals(35);
        verify($p['roomsTotal'])->equals(4);
    }

    public function testHeatmapAveragesPerWeekday(): void
    {
        $rows = [
            ['queue_date' => '2026-11-23', 'hour' => 9],   // จันทร์
            ['queue_date' => '2026-11-23', 'hour' => 9],
            ['queue_date' => '2026-11-30', 'hour' => 9],   // จันทร์ถัดไป
        ];
        $h = $this->r->heatmap($rows, '2026-11-23', '2026-11-30');
        verify($h[1][9])->equals(1.5);   // 3 คิว / 2 วันจันทร์
        verify($h[2][9])->equals(0.0);
        verify(array_keys($h[1]))->equals(ReportService::HOURS);
    }
}
