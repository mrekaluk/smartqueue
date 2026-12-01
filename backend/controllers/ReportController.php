<?php

namespace backend\controllers;

use backend\components\ReportExcel;
use common\models\QueueEvent;
use common\models\ServicePoint;
use common\rbac\Rbac;
use common\services\Realtime;
use common\services\ReportService;
use Yii;
use yii\filters\AccessControl;
use yii\web\Controller;
use yii\web\Response;

/**
 * Dashboard (วันนี้ อัปเดตสด) และรายงานตามช่วงวันที่ + ส่งออก Excel — FR-12
 */
class ReportController extends Controller
{
    public function __construct($id, $module, private readonly ReportService $report, $config = [])
    {
        parent::__construct($id, $module, $config);
    }

    public function behaviors(): array
    {
        return ['access' => ['class' => AccessControl::class, 'rules' => [['allow' => true, 'roles' => [Rbac::REPORT_VIEW]]]]];
    }

    public static function channels(): array
    {
        return array_map([Realtime::class, 'pointChannel'], ServicePoint::find()->select('code')->where(['is_active' => 1])->column());
    }

    public function actionIndex()
    {
        return $this->render('index');
    }

    public function actionToday()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        return ['version' => (int)QueueEvent::find()->max('id')] + $this->report->today();
    }

    public function actionRtToken()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        return ['token' => Yii::$container->get(Realtime::class)->token(self::channels())];
    }

    public function actionRange(string $from = '', string $to = '', string $point = '')
    {
        [$from, $to, $pointId, $error] = $this->filters($from, $to, $point);
        $rows = $this->report->rows($from, $to, $pointId);
        $days = (int)round((strtotime($to) - strtotime($from)) / 86400) + 1;
        $workdays = count(array_unique(array_column($rows, 'queue_date')));
        return $this->render('range', [
            'from' => $from, 'to' => $to, 'pointId' => $pointId, 'error' => $error,
            'points' => ServicePoint::find()->orderBy('sort_order')->all(),
            'summary' => $this->report->summary($from, $to, $pointId),
            'daily' => $this->report->daily($from, $to, $pointId, $rows),
            'hourly' => $this->report->hourly($rows, max(1, $workdays)),
            'heatmap' => $this->report->heatmap($rows, $from, $to),
            'rooms' => $this->report->byRoom($rows, $pointId),
            'days' => $days, 'workdays' => $workdays,
        ]);
    }

    public function actionExport(string $from = '', string $to = '', string $point = '')
    {
        [$from, $to, $pointId] = $this->filters($from, $to, $point);
        $file = (new ReportExcel($this->report))->build($from, $to, $pointId);
        $name = "smartqueue-report-{$from}_{$to}" . ($pointId ? '-' . ServicePoint::findOne($pointId)?->code : '') . '.xlsx';
        return Yii::$app->response->sendFile($file, $name, [
            'mimeType' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->on(Response::EVENT_AFTER_SEND, fn() => @unlink($file));
    }

    /** ค่าเริ่มต้น 7 วันล่าสุด · ไม่เกิน ReportService::MAX_DAYS วัน */
    private function filters(string $from, string $to, string $point): array
    {
        $valid = fn($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
        $to = $valid($to) ? $to : date('Y-m-d');
        $from = $valid($from) ? $from : date('Y-m-d', strtotime($to . ' -6 days'));
        $error = null;
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $max = ReportService::MAX_DAYS;
        if ((strtotime($to) - strtotime($from)) / 86400 + 1 > $max) {
            $from = date('Y-m-d', strtotime($to . ' -' . ($max - 1) . ' days'));
            $error = "เลือกได้ไม่เกิน {$max} วัน — ปรับเป็น {$from} ถึง {$to}";
        }
        $pointId = ctype_digit($point) && ServicePoint::findOne((int)$point) ? (int)$point : null;
        return [$from, $to, $pointId, $error];
    }
}
