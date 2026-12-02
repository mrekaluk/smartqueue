<?php

namespace backend\controllers\admin;

use common\models\HisSettings;
use common\rbac\Rbac;
use common\services\SystemCheck;
use Yii;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\Response;

/**
 * ตั้งค่าการเชื่อมต่อ HOSxP + ทดสอบการเชื่อมต่อทุกส่วนของระบบ (เฉพาะผู้มีสิทธิ์ system.manage)
 */
class SystemController extends Controller
{
    public function behaviors(): array
    {
        return [
            'access' => ['class' => AccessControl::class, 'rules' => [['allow' => true, 'roles' => [Rbac::SYSTEM_MANAGE]]]],
            'verbs' => ['class' => VerbFilter::class, 'actions' => ['his-test' => ['POST'], 'his-reset' => ['POST'], 'check' => ['POST']]],
        ];
    }

    /** ฟอร์มตั้งค่า HOSxP — บันทึกเมื่อทดสอบผ่าน (หรือติ๊ก "บันทึกแม้ทดสอบไม่ผ่าน") */
    public function actionHis()
    {
        $model = HisSettings::current();
        $steps = null;
        if ($model->load(Yii::$app->request->post())) {
            if ($model->validate()) {
                $steps = $model->test();
                $failed = in_array('fail', array_column($steps, 'status'), true);
                if ($failed && !Yii::$app->request->post('force')) {
                    Yii::$app->session->setFlash('error', 'ยังไม่ได้บันทึก: ทดสอบการเชื่อมต่อไม่ผ่าน (ดูผลด้านล่าง) — แก้ค่าแล้วลองใหม่ หรือติ๊ก "บันทึกแม้ทดสอบไม่ผ่าน"');
                } elseif ($model->save()) {
                    Yii::$app->session->setFlash('success', 'บันทึกการเชื่อมต่อแล้ว — มีผลกับการลงทะเบียนคิวครั้งถัดไปทันที');
                    return $this->redirect(['his']);
                }
            }
        }
        return $this->render('@backend/views/admin/system/his', ['model' => $model, 'steps' => $steps]);
    }

    /** ทดสอบค่าที่กรอก (ยังไม่บันทึก) */
    public function actionHisTest()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $model = HisSettings::current();
        $model->load(Yii::$app->request->post());
        if (!$model->validate()) {
            return ['ok' => false, 'error' => implode(' · ', $model->getErrorSummary(true))];
        }
        return ['ok' => true, 'steps' => $model->test((string)Yii::$app->request->post('lookup', ''))];
    }

    public function actionHisReset()
    {
        HisSettings::reset();
        Yii::$app->session->setFlash('success', 'กลับไปใช้ค่าจากไฟล์ config (params / component hosxp) แล้ว');
        return $this->redirect(['his']);
    }

    /** หน้าทดสอบการเชื่อมต่อทั้งหมด — แต่ละรายการโหลดผ่าน actionCheck แยกกัน รายการที่ช้าไม่บังรายการอื่น */
    public function actionIndex()
    {
        return $this->render('@backend/views/admin/system/index');
    }

    public function actionCheck(string $key)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        if (!isset(SystemCheck::CHECKS[$key])) {
            return ['ok' => false, 'error' => 'ไม่รู้จักรายการนี้'];
        }
        return ['ok' => true] + (new SystemCheck())->run($key);
    }
}
