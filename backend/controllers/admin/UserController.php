<?php

namespace backend\controllers\admin;

use backend\models\UserForm;
use common\models\User;
use common\rbac\Rbac;
use Yii;
use yii\filters\AccessControl;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

/** ผู้ใช้และบทบาท — ไม่มีการลบ (ปิดใช้งานแทน เพื่อเก็บประวัติว่าใครเรียกคิว) */
class UserController extends Controller
{
    public function behaviors(): array
    {
        return ['access' => ['class' => AccessControl::class, 'rules' => [['allow' => true, 'roles' => [Rbac::USER_MANAGE]]]]];
    }

    public function actionIndex(string $role = '')
    {
        $auth = Yii::$app->authManager;
        $q = User::find()->orderBy(['status' => SORT_DESC, 'username' => SORT_ASC]);
        if ($role !== '' && isset(Rbac::ROLES[$role])) {
            $q->andWhere(['id' => $auth->getUserIdsByRole($role) ?: [0]]);
        }
        $users = $q->all();
        $roles = [];
        foreach ($users as $u) {
            $roles[$u->id] = array_key_first($auth->getRolesByUser($u->id));
        }
        return $this->render('@backend/views/admin/user/index', ['users' => $users, 'roles' => $roles, 'filter' => $role]);
    }

    public function actionCreate()
    {
        return $this->edit(new UserForm(new User(['status' => User::STATUS_ACTIVE])));
    }

    public function actionUpdate(int $id)
    {
        $u = User::findOne($id) ?? throw new NotFoundHttpException('ไม่พบผู้ใช้');
        return $this->edit(new UserForm($u));
    }

    private function edit(UserForm $form)
    {
        if ($form->load(Yii::$app->request->post()) && $form->save()) {
            Yii::$app->session->setFlash('success', 'บันทึกผู้ใช้ ' . $form->username . ' แล้ว');
            return $this->redirect(['index']);
        }
        $form->password = $form->password_repeat = null;
        return $this->render('@backend/views/admin/user/form', ['model' => $form]);
    }
}
