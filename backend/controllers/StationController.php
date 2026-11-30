<?php

namespace backend\controllers;

use common\models\QueueTicket;
use common\models\ServicePoint;
use common\models\ServiceRoom;
use common\models\StaffAssignment;
use common\models\User;
use common\services\BoardService;
use common\services\QueueException;
use common\services\QueueService;
use common\services\Realtime;
use Yii;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * หน้าจอเรียกคิวของเจ้าหน้าที่/แพทย์ประจำห้อง — FR-02, FR-04, FR-05
 */
class StationController extends Controller
{
    public function __construct(
        $id,
        $module,
        private readonly QueueService $queue,
        private readonly BoardService $board,
        $config = [],
    ) {
        parent::__construct($id, $module, $config);
    }

    public function behaviors(): array
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [[
                    'allow' => true,
                    'roles' => ['@'],
                    'matchCallback' => fn() => Yii::$app->user->identity->role !== User::ROLE_EXECUTIVE,
                ]],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => ['checkin' => ['post'], 'op' => ['post'], 'toggle' => ['post']],
            ],
        ];
    }

    /** เลือกห้องที่ประจำวันนี้ */
    public function actionIndex()
    {
        $assigned = StaffAssignment::find()->where(['user_id' => Yii::$app->user->id, 'work_date' => date('Y-m-d')])->one();
        if ($assigned && !Yii::$app->request->get('change')) {
            return $this->redirect(['room', 'id' => $assigned->service_room_id]);
        }
        return $this->render('index', [
            'points' => ServicePoint::find()->with('rooms')->where(['is_active' => 1])->orderBy('sort_order')->all(),
        ]);
    }

    public function actionRoom(int $id)
    {
        $room = $this->findRoom($id);
        $a = StaffAssignment::findOne(['user_id' => Yii::$app->user->id, 'work_date' => date('Y-m-d')])
            ?? new StaffAssignment(['user_id' => Yii::$app->user->id, 'work_date' => date('Y-m-d')]);
        $a->service_room_id = $room->id;
        $a->save(false);

        return $this->render('room', [
            'room' => $room,
            'transferTargets' => ServiceRoom::find()->with('servicePoint')->where(['is_open' => 1])
                ->andWhere(['<>', 'id', $room->id])->orderBy(['service_point_id' => SORT_ASC, 'sort_order' => SORT_ASC])->all(),
        ]);
    }

    public function actionState(int $id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        return $this->board->room($this->findRoom($id));
    }

    /** สแกน Barcode/QR ใบนำทาง หรือพิมพ์ VN/HN เพื่อเข้าคิวที่จุดของห้องนี้ */
    public function actionCheckin(int $id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $room = $this->findRoom($id);
        try {
            $r = $this->queue->checkin((string)Yii::$app->request->post('input'), $room->servicePoint, Yii::$app->user->id);
            $t = $r['ticket'];
            $ahead = (int)($this->board->patient($t->vn)['ticket']['ahead'] ?? 0);
            return [
                'ok' => true,
                'message' => ($r['existing'] ? 'มีคิวอยู่แล้ว ' : 'ออกคิว ') . $t->queue_no . ' · ' . $t->visit->patient->getFullname()
                    . ($t->status === QueueTicket::WAITING ? ' · ลำดับที่ ' . ($ahead + 1) : ' · ' . $t->getStatusLabel()),
                'queue_no' => $t->queue_no,
            ];
        } catch (QueueException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /** ทุกปุ่มบนหน้าจอเรียกคิว */
    public function actionOp(int $id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $room = $this->findRoom($id);
        $req = Yii::$app->request;
        $op = (string)$req->post('op');
        $uid = Yii::$app->user->id;

        try {
            if ($op === 'next') {
                $t = $this->queue->callNext($room, $uid);
                return $t ? ['ok' => true, 'message' => "เรียก {$t->queue_no} เข้า {$room->name}"] : ['ok' => false, 'error' => 'ไม่มีคิวรอ'];
            }

            $ticket = QueueTicket::findOne((int)$req->post('ticket_id'));
            if (!$ticket || (int)$ticket->service_point_id !== (int)$room->service_point_id) {
                return ['ok' => false, 'error' => 'ไม่พบคิวนี้ในจุดบริการของคุณ'];
            }

            switch ($op) {
                case 'call':
                    $this->queue->callTicket($ticket, $room, $uid);
                    return ['ok' => true, 'message' => "เรียก {$ticket->queue_no} เข้า {$room->name}"];
                case 'recall':
                    $this->queue->recall($ticket, $uid);
                    return ['ok' => true, 'message' => "เรียกซ้ำ {$ticket->queue_no} (ครั้งที่ {$ticket->call_count})"];
                case 'serve':
                    $this->queue->serve($ticket, $uid);
                    return ['ok' => true, 'message' => "{$ticket->queue_no} เข้ารับบริการ"];
                case 'skip':
                    $this->queue->skip($ticket, $uid);
                    return ['ok' => true, 'message' => "ข้าม {$ticket->queue_no}"];
                case 'requeue':
                    $this->queue->requeue($ticket, $uid);
                    return ['ok' => true, 'message' => "{$ticket->queue_no} กลับเข้าคิว (ลำดับถัดไป)"];
                case 'hold':
                    $this->queue->hold($ticket, $req->post('note') ?: null, $uid);
                    return ['ok' => true, 'message' => "พักคิว {$ticket->queue_no}"];
                case 'cancel':
                    $this->queue->cancel($ticket, $uid);
                    return ['ok' => true, 'message' => "ยกเลิกคิว {$ticket->queue_no}"];
                case 'finish':
                    $next = $this->queue->finish($ticket, (bool)$req->post('skip_optional'), $uid);
                    return ['ok' => true, 'message' => "{$ticket->queue_no} เสร็จสิ้น" . ($next ? " → ส่งต่อ {$next->servicePoint->name} คิว {$next->queue_no}" : ' · จบการรับบริการ')];
                case 'transfer':
                    $to = $this->findRoom((int)$req->post('to_room_id'));
                    $new = $this->queue->transfer($ticket, $to, $uid);
                    return ['ok' => true, 'message' => "ส่งต่อ {$ticket->queue_no} → {$to->name}" . ($new->queue_no !== $ticket->queue_no ? " (คิว {$new->queue_no})" : '')];
            }
            return ['ok' => false, 'error' => 'คำสั่งไม่ถูกต้อง'];
        } catch (QueueException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    public function actionRtToken(int $id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $room = $this->findRoom($id);
        return ['token' => Yii::$container->get(Realtime::class)->token([Realtime::pointChannel($room->servicePoint->code)])];
    }

    /** เปิด/ปิดห้อง */
    public function actionToggle(int $id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $room = $this->findRoom($id);
        $room->is_open = $room->is_open ? 0 : 1;
        $room->save(false);
        // เปิด/ปิดห้องไม่สร้าง queue_event — แจ้งจอทีวี/เจ้าหน้าที่ของจุดนี้ให้ดึงข้อมูลใหม่
        $code = $room->servicePoint->code;
        Yii::$container->get(Realtime::class)->publish([Realtime::pointChannel($code) => ['p' => $code, 'v' => $this->board->version($room->service_point_id), 'a' => 'room']]);
        return ['ok' => true, 'message' => $room->name . ($room->is_open ? ' เปิดให้บริการ' : ' ปิดให้บริการ'), 'is_open' => (bool)$room->is_open];
    }

    private function findRoom(int $id): ServiceRoom
    {
        return ServiceRoom::find()->with('servicePoint')->where(['id' => $id])->one()
            ?? throw new NotFoundHttpException('ไม่พบห้อง');
    }
}
