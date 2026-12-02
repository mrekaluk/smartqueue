<?php

namespace backend\components;

use common\models\AdminAudit;
use common\models\ServicePoint;
use common\rbac\Rbac;
use common\services\BoardService;
use common\services\Realtime;
use Yii;
use yii\data\ActiveDataProvider;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\db\IntegrityException;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

/**
 * CRUD กลางของหน้าตั้งค่า: สิทธิ์ (RBAC), audit trail, ลบไม่ได้เมื่อมีข้อมูลอ้างอิง,
 * และแจ้งจอทีวีของจุดที่เกี่ยวข้องให้ดึงค่าใหม่ทันที (realtime "config")
 */
abstract class CrudController extends Controller
{
    /** @var class-string<ActiveRecord> */
    public string $modelClass;
    public string $permission = Rbac::MASTER_MANAGE;
    public string $title;          // ชื่อหน้า เช่น "จุดบริการ"
    public string $noun;           // คำเรียกรายการ เช่น "จุดบริการ"
    /** ชื่อไอคอน Font Awesome */
    public string $icon = 'gear';

    /** @return array<string|int,array{0:string|\Closure,1:string}> คอลัมน์ในตาราง: [ค่า, หัวคอลัมน์] */
    abstract public function columns(): array;

    /** @return array<string,array> attribute => ['type' => text|number|color|select|checkbox|textarea, 'label', 'items', 'hint', ...] */
    abstract public function fields(): array;

    public function behaviors(): array
    {
        return [
            'access' => ['class' => AccessControl::class, 'rules' => [['allow' => true, 'roles' => [$this->permission]]]],
            'verbs' => ['class' => VerbFilter::class, 'actions' => ['delete' => ['post']]],
        ];
    }

    /** ชื่อ entity ใน audit เช่น admin/point → point */
    public function entity(): string
    {
        return basename(str_replace('/', DIRECTORY_SEPARATOR, $this->id));
    }

    public function query(): ActiveQuery
    {
        return ($this->modelClass)::find();
    }

    /** ป้ายกำกับใน audit/flash */
    public function label(ActiveRecord $m): string
    {
        return (string)($m->name ?? $m->id);
    }

    /** ข้อความเหตุผลถ้าลบไม่ได้ (null = ลบได้) */
    public function deleteBlocker(ActiveRecord $m): ?string
    {
        return null;
    }

    /** จุดบริการที่จอทีวีควรรีเฟรชเมื่อรายการนี้เปลี่ยน */
    public function affectedPoints(ActiveRecord $m): array
    {
        return isset($m->service_point_id) ? [(int)$m->service_point_id] : [];
    }

    /** ข้อความแจ้งเตือนด้านบนหน้ารายการ (null = ไม่มี) */
    public function notice(): ?string
    {
        return null;
    }

    /** เรียกหลังเพิ่ม/แก้/ลบสำเร็จ */
    protected function afterChange(?ActiveRecord $m): void
    {
    }

    public function newModel(): ActiveRecord
    {
        return new $this->modelClass();
    }

    public function actionIndex()
    {
        return $this->render('@backend/views/admin/crud/index', [
            'c' => $this,
            'provider' => new ActiveDataProvider(['query' => $this->query(), 'pagination' => ['pageSize' => 50], 'sort' => false]),
        ]);
    }

    public function actionCreate()
    {
        return $this->edit($this->newModel());
    }

    public function actionUpdate(int $id)
    {
        return $this->edit($this->find($id));
    }

    public function actionDelete(int $id)
    {
        $m = $this->find($id);
        $label = $this->label($m);
        if ($why = $this->deleteBlocker($m)) {
            Yii::$app->session->setFlash('error', "ลบ {$label} ไม่ได้: {$why}");
            return $this->redirect(['index']);
        }
        $points = $this->affectedPoints($m);
        try {
            $snapshot = array_map(fn($v) => [$v, null], $m->getAttributes());
            $m->delete();
            AdminAudit::record('delete', $this->entity(), $id, "ลบ{$this->noun} {$label}", $snapshot);
            $this->notifyDisplays($points);
            $this->afterChange(null);
            Yii::$app->session->setFlash('success', "ลบ {$label} แล้ว");
        } catch (IntegrityException) {
            Yii::$app->session->setFlash('error', "ลบ {$label} ไม่ได้ เพราะมีข้อมูลอื่นอ้างอิงอยู่ ให้ปิดใช้งานแทน");
        }
        return $this->redirect(['index']);
    }

    protected function edit(ActiveRecord $m)
    {
        $req = Yii::$app->request;
        if ($req->isPost && $m->load($req->post()) && $m->validate()) {
            $isNew = $m->isNewRecord;
            $before = [];
            if (!$isNew) {
                // จุดเดิมก่อนแก้ (เช่น ย้ายห้องไปอีกจุด → จอทั้งสองจุดต้องรีเฟรช)
                $old = clone $m;
                $old->setAttributes($m->getOldAttributes(), false);
                $before = $this->affectedPoints($old);
            }
            $changes = AdminAudit::diff($m);
            $m->save(false);
            if ($changes || $isNew) {
                AdminAudit::record($isNew ? 'create' : 'update', $this->entity(), $m->primaryKey, ($isNew ? 'เพิ่ม' : 'แก้ไข') . "{$this->noun} {$this->label($m)}", $changes);
                $this->notifyDisplays(array_merge($before, $this->affectedPoints($m)));
                $this->afterChange($m);
            }
            Yii::$app->session->setFlash('success', ($isNew ? 'เพิ่ม ' : 'บันทึก ') . $this->label($m) . ' แล้ว');
            return $this->redirect(['index']);
        }
        return $this->render('@backend/views/admin/crud/form', ['c' => $this, 'model' => $m]);
    }

    protected function find(int $id): ActiveRecord
    {
        return ($this->modelClass)::findOne($id) ?? throw new NotFoundHttpException("ไม่พบ{$this->noun}");
    }

    /** ส่งสัญญาณ "config" ให้จอ/หน้าจอเจ้าหน้าที่ของจุดดึงข้อมูลใหม่ (ห้องเปลี่ยนชื่อ ประกาศใหม่ ฯลฯ) */
    protected function notifyDisplays(array $pointIds): void
    {
        $pointIds = array_values(array_unique(array_filter(array_map('intval', $pointIds))));
        if (!$pointIds) {
            $pointIds = array_map('intval', ServicePoint::find()->select('id')->column());   // เช่น ประกาศทุกจุด
        }
        $rt = Yii::$container->get(Realtime::class);
        $board = Yii::$container->get(BoardService::class);
        $msgs = [];
        foreach (ServicePoint::find()->where(['id' => $pointIds])->all() as $p) {
            $msgs[Realtime::pointChannel($p->code)] = ['p' => $p->code, 'v' => $board->version($p->id), 'a' => 'config'];
        }
        $rt->publish($msgs);
    }
}
