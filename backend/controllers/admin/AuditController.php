<?php

namespace backend\controllers\admin;

use common\models\AdminAudit;
use common\rbac\Rbac;
use yii\data\ActiveDataProvider;
use yii\filters\AccessControl;
use yii\web\Controller;

class AuditController extends Controller
{
    public const ENTITIES = [
        'point' => 'จุดบริการ', 'room' => 'ห้อง', 'route' => 'เส้นทาง', 'announcement' => 'ประกาศ',
        'display' => 'จอทีวี', 'user' => 'ผู้ใช้', 'setting' => 'ตั้งค่าระบบ',
    ];

    public function behaviors(): array
    {
        return ['access' => ['class' => AccessControl::class, 'rules' => [['allow' => true, 'roles' => [Rbac::AUDIT_VIEW]]]]];
    }

    public function actionIndex(string $entity = '')
    {
        $q = AdminAudit::find()->with('user')->orderBy(['id' => SORT_DESC])
            ->andFilterWhere(['entity' => isset(self::ENTITIES[$entity]) ? $entity : null]);
        return $this->render('@backend/views/admin/audit/index', [
            'provider' => new ActiveDataProvider(['query' => $q, 'pagination' => ['pageSize' => 50], 'sort' => false]),
            'entity' => $entity,
        ]);
    }
}
