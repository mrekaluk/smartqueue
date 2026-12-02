<?php

namespace backend\controllers\admin;

use common\rbac\Rbac;
use yii\filters\AccessControl;
use yii\web\Controller;

/** หน้าแรกของการตั้งค่า — แสดงเฉพาะเมนูที่มีสิทธิ์ */
class DefaultController extends Controller
{
    public function behaviors(): array
    {
        return ['access' => ['class' => AccessControl::class, 'rules' => [[
            'allow' => true,
            'roles' => [Rbac::MASTER_MANAGE, Rbac::ANNOUNCEMENT_MANAGE, Rbac::USER_MANAGE, Rbac::AUDIT_VIEW, Rbac::SYSTEM_MANAGE],
        ]]]];
    }

    public function actionIndex()
    {
        return $this->render('@backend/views/admin/index');
    }
}
