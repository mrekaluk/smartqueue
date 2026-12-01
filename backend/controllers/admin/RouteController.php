<?php

namespace backend\controllers\admin;

use common\models\AdminAudit;
use common\models\QueueTicket as T;
use common\models\Route;
use common\models\RouteStep;
use common\models\ServicePoint;
use common\models\ServiceRoom;
use common\models\Visit;
use common\rbac\Rbac;
use Yii;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

/**
 * เส้นทางบริการ (route + route_step) — ลำดับจุดที่ผู้ป่วยต้องไป
 * แก้ขั้นตอนไม่ได้ระหว่างที่มีผู้ป่วยกำลังเดินตามเส้นทางนั้นอยู่ (step_no ของคิวที่ค้างจะไม่ตรง)
 */
class RouteController extends Controller
{
    public function behaviors(): array
    {
        return [
            'access' => ['class' => AccessControl::class, 'rules' => [['allow' => true, 'roles' => [Rbac::MASTER_MANAGE]]]],
            'verbs' => ['class' => VerbFilter::class, 'actions' => ['delete' => ['post']]],
        ];
    }

    public function actionIndex()
    {
        $routes = Route::find()->with('steps.servicePoint')->orderBy(['id' => SORT_ASC])->all();
        $inUse = [];
        foreach ($routes as $r) {
            $inUse[$r->id] = self::activeVisits($r->id);
        }
        return $this->render('@backend/views/admin/route/index', ['routes' => $routes, 'inUse' => $inUse, 'entryConflicts' => self::entryConflicts($routes)]);
    }

    public function actionCreate()
    {
        return $this->edit(new Route(['is_active' => 1]));
    }

    public function actionUpdate(int $id)
    {
        return $this->edit($this->find($id));
    }

    public function actionDelete(int $id)
    {
        $r = $this->find($id);
        if (Visit::find()->where(['route_id' => $r->id])->exists()) {
            Yii::$app->session->setFlash('error', "ลบเส้นทาง {$r->name} ไม่ได้ เพราะมี Visit ที่ใช้เส้นทางนี้แล้ว ให้ปิดใช้งานแทน");
            return $this->redirect(['index']);
        }
        $steps = self::stepRows($r);
        $r->delete();
        AdminAudit::record('delete', 'route', $id, "ลบเส้นทาง {$r->name}", ['steps' => [$steps, null]]);
        Yii::$app->session->setFlash('success', "ลบเส้นทาง {$r->name} แล้ว");
        return $this->redirect(['index']);
    }

    private function edit(Route $route)
    {
        $req = Yii::$app->request;
        $points = ServicePoint::find()->with('rooms')->orderBy('sort_order')->all();
        $steps = self::stepRows($route);
        $errors = [];

        if ($req->isPost) {
            $route->load($req->post());
            // ขั้นตอนถูกล็อก (ปิด input) ตอนมีผู้ป่วยใช้อยู่ → ไม่ถูกส่งมา = คงเดิม
            $posted = $req->post('steps');
            $steps = $posted === null && !$route->isNewRecord ? self::stepRows($route) : self::normalize((array)$posted);
            $errors = self::validateSteps($steps, $points);
            $stepsChanged = $steps !== self::stepRows($route);
            if (!$route->isNewRecord && $stepsChanged && ($n = self::activeVisits($route->id))) {
                $errors[] = "มีผู้ป่วยกำลังใช้เส้นทางนี้อยู่ {$n} ราย แก้ขั้นตอนได้หลังปิดคลินิก (หรือสร้างเส้นทางใหม่แล้วปิดเส้นทางนี้)";
            }
            if ($route->validate() && !$errors) {
                $isNew = $route->isNewRecord;
                $old = self::stepRows($route);
                $changes = AdminAudit::diff($route);
                $tx = Yii::$app->db->beginTransaction();
                $route->save(false);
                if ($stepsChanged || $isNew) {
                    RouteStep::deleteAll(['route_id' => $route->id]);
                    foreach ($steps as $i => $s) {
                        (new RouteStep($s + ['route_id' => $route->id, 'step_no' => $i + 1]))->save(false);
                    }
                    $changes['steps'] = [$old, $steps];
                }
                $tx->commit();
                if ($changes || $isNew) {
                    AdminAudit::record($isNew ? 'create' : 'update', 'route', $route->id, ($isNew ? 'เพิ่ม' : 'แก้ไข') . "เส้นทาง {$route->name}", $changes);
                }
                Yii::$app->session->setFlash('success', "บันทึกเส้นทาง {$route->name} แล้ว");
                return $this->redirect(['index']);
            }
        }

        return $this->render('@backend/views/admin/route/form', [
            'route' => $route, 'steps' => $steps, 'points' => $points, 'errors' => $errors,
            'inUse' => $route->isNewRecord ? 0 : self::activeVisits($route->id),
        ]);
    }

    /** ผู้ป่วยวันนี้ที่ยังเดินตามเส้นทางนี้ไม่จบ */
    public static function activeVisits(int $routeId): int
    {
        return (int)T::find()->alias('t')->innerJoin(Visit::tableName() . ' v', 'v.vn = t.vn')
            ->where(['v.route_id' => $routeId, 't.queue_date' => date('Y-m-d'), 't.status' => T::ACTIVE])
            ->select('t.vn')->distinct()->count();
    }

    /** เส้นทางที่เปิดอยู่และเริ่มที่จุดเดียวกัน — ระบบเลือกเส้นทางแรก (id น้อยสุด) ตอนเข้าคิว */
    public static function entryConflicts(array $routes): array
    {
        $byPoint = [];
        foreach ($routes as $r) {
            if ($r->is_active && $r->steps) {
                $byPoint[$r->steps[0]->service_point_id][] = $r;
            }
        }
        return array_filter($byPoint, fn($rs) => count($rs) > 1);
    }

    public static function stepRows(Route $r): array
    {
        if ($r->isNewRecord) {
            return [];
        }
        return array_map(fn(RouteStep $s) => [
            'service_point_id' => (int)$s->service_point_id,
            'room_type' => $s->room_type,
            'label' => $s->label,
            'is_optional' => (int)$s->is_optional,
        ], RouteStep::find()->where(['route_id' => $r->id])->orderBy('step_no')->all());
    }

    public static function normalize(array $rows): array
    {
        $out = [];
        foreach ($rows as $s) {
            if (!is_array($s) || (($s['service_point_id'] ?? '') === '' && trim((string)($s['label'] ?? '')) === '')) {
                continue;   // แถวว่าง
            }
            $out[] = [
                'service_point_id' => (int)($s['service_point_id'] ?? 0),
                'room_type' => (string)($s['room_type'] ?? ''),
                'label' => trim((string)($s['label'] ?? '')),
                'is_optional' => empty($s['is_optional']) ? 0 : 1,
            ];
        }
        return $out;
    }

    /** @param ServicePoint[] $points */
    public static function validateSteps(array $steps, array $points): array
    {
        if (!$steps) {
            return ['ต้องมีอย่างน้อย 1 ขั้นตอน'];
        }
        $byId = [];
        foreach ($points as $p) {
            $byId[$p->id] = $p;
        }
        $errors = [];
        foreach ($steps as $i => $s) {
            $n = $i + 1;
            $p = $byId[$s['service_point_id']] ?? null;
            if (!$p) {
                $errors[] = "ขั้นที่ {$n}: เลือกจุดบริการ";
                continue;
            }
            if (!isset(ServiceRoom::TYPES[$s['room_type']])) {
                $errors[] = "ขั้นที่ {$n}: เลือกประเภทห้อง";
            } elseif (!array_filter($p->rooms, fn($r) => $r->room_type === $s['room_type'])) {
                $errors[] = "ขั้นที่ {$n}: {$p->name} ไม่มีห้องประเภท " . ServiceRoom::TYPES[$s['room_type']];
            }
            if ($s['label'] === '' || mb_strlen($s['label']) > 100) {
                $errors[] = "ขั้นที่ {$n}: ใส่ชื่อขั้นตอน (ไม่เกิน 100 ตัวอักษร) — แสดงบนหน้าผู้ปกครอง";
            }
        }
        if ($steps[0]['is_optional']) {
            $errors[] = 'ขั้นแรกต้องไม่ใช่ขั้น "ถ้ามี" (เป็นจุดที่ผู้ป่วยเข้าคิวครั้งแรก)';
        }
        return $errors;
    }

    private function find(int $id): Route
    {
        return Route::findOne($id) ?? throw new NotFoundHttpException('ไม่พบเส้นทาง');
    }
}
