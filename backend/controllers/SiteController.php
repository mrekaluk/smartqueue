<?php

declare(strict_types=1);

namespace backend\controllers;

use common\models\LoginForm;
use Yii;
use yii\filters\AccessControl;
use common\rbac\Rbac;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\ErrorAction;
use yii\web\Response;

/**
 * Site controller
 */
class SiteController extends Controller
{
    /**
     * {@inheritdoc}
     */
    public function behaviors(): array
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    [
                        'actions' => ['login', 'error'],
                        'allow' => true,
                    ],
                    [
                        'actions' => ['logout', 'index'],
                        'allow' => true,
                        'roles' => ['@'],
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'logout' => ['post'],
                ],
            ],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function actions(): array
    {
        return [
            'error' => [
                'class' => ErrorAction::class,
            ],
        ];
    }

    /**
     * Displays homepage.
     *
     * @return string
     */
    /** หน้าแรกตามสิทธิ์: เรียกคิว → ตั้งค่า → หน้ารอ (เช่น ผู้บริหารก่อนมี Dashboard) */
    public function actionIndex()
    {
        $u = Yii::$app->user;
        if ($u->can(Rbac::QUEUE_OPERATE)) {
            return $this->redirect(['station/index']);
        }
        if ($u->can(Rbac::REPORT_VIEW)) {
            return $this->redirect(['report/index']);
        }
        if ($u->can(Rbac::MASTER_MANAGE) || $u->can(Rbac::ANNOUNCEMENT_MANAGE) || $u->can(Rbac::USER_MANAGE)) {
            return $this->redirect(['admin/default/index']);
        }
        return $this->render('home');
    }

    /**
     * Login action.
     *
     * @return string|Response
     */
    public function actionLogin(): string|Response
    {
        if (!Yii::$app->user->isGuest) {
            return $this->goHome();
        }

        $this->layout = 'blank';

        $model = new LoginForm();
        if ($model->load(Yii::$app->request->post()) && $model->login()) {
            return $this->goBack();
        }

        $model->password = '';

        return $this->render('login', [
            'model' => $model,
        ]);
    }

    /**
     * Logout action.
     *
     * @return Response
     */
    public function actionLogout(): Response
    {
        Yii::$app->user->logout();

        return $this->goHome();
    }
}
