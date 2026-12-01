<?php

namespace backend\controllers;

use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use common\helpers\QrToken;
use common\models\Visit;
use Picqer\Barcode\BarcodeGeneratorSVG;
use Yii;
use yii\filters\AccessControl;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

/**
 * ใบนำทางตัวอย่าง (ทดสอบระบบก่อนเชื่อม HIS)
 * ระบบจริง: เพิ่ม QR (URL จาก QrToken::url) ลงฟอร์มใบนำทางเดิมของ HIS, Barcode Code128 = VN
 */
class SlipController extends Controller
{
    public function behaviors(): array
    {
        return ['access' => ['class' => AccessControl::class, 'rules' => [['allow' => true, 'roles' => [\common\rbac\Rbac::SLIP_VIEW]]]]];
    }

    public function actionIndex(): string
    {
        return $this->render('index', [
            'visits' => Visit::find()->with('patient')->where(['visit_date' => date('Y-m-d')])->orderBy('vn')->all(),
        ]);
    }

    public function actionPrint(string $vn): string
    {
        $visit = Visit::find()->with('patient')->where(['vn' => $vn])->one() ?? throw new NotFoundHttpException();
        $this->layout = 'blank';
        $url = QrToken::url($vn);
        $qr = (new QRCode(new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64' => false,
            'svgAddXmlHeader' => false,
            'addQuietzone' => true,
        ])))->render($url);
        $barcode = (new BarcodeGeneratorSVG())->getBarcode($vn, BarcodeGeneratorSVG::TYPE_CODE_128, 2, 60);
        return $this->render('print', ['visit' => $visit, 'qr' => $qr, 'barcode' => $barcode, 'url' => $url]);
    }
}
