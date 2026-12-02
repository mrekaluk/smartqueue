<?php

/** @var yii\web\View $this */
/** @var common\models\HisSettings $model */
/** @var array|null $steps ผลทดสอบตอนกดบันทึก */

use common\helpers\Icon;
use common\models\HisSettings;
use yii\bootstrap5\ActiveForm;
use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'เชื่อมต่อ HOSxP · ตั้งค่า';
$this->registerCss(<<<CSS
.drv{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:10px;margin-bottom:6px}
.drv label{display:flex;gap:10px;align-items:flex-start;padding:12px 14px;border:1px solid var(--stroke);border-radius:14px;background:var(--glass-strong);cursor:pointer}
.drv label:has(input:checked){border-color:var(--teal);box-shadow:0 0 0 3px rgba(14,165,164,.18)}
.drv input{margin-top:4px}
.drv b{display:block;font-family:'Prompt'}
.drv small{color:var(--muted)}
.steps{list-style:none;padding:0;margin:10px 0 0}
.steps li{display:flex;gap:10px;align-items:flex-start;padding:8px 0;border-bottom:1px solid rgba(15,42,61,.06)}
.steps li:last-child{border-bottom:0}
.steps .st{width:20px;text-align:center;margin-top:2px}
.steps .ok{color:var(--green)} .steps .warn{color:var(--amber)} .steps .fail{color:var(--red)} .steps .info{color:var(--sky)}
.steps b{font-family:'Prompt';font-weight:600;min-width:170px}
.steps .ms{margin-left:auto;color:var(--muted);font-size:13px;white-space:nowrap}
.src{font-size:14px;color:var(--ink2)}
pre.sql{background:rgba(15,42,61,.06);border-radius:12px;padding:12px;font-size:13px;white-space:pre-wrap;margin:6px 0 0}
CSS);

$renderSteps = static function (array $steps): string {
    $icon = ['ok' => 'circle-check', 'warn' => 'triangle-exclamation', 'fail' => 'circle-xmark', 'info' => 'circle-info'];
    $h = '';
    foreach ($steps as $s) {
        $h .= '<li><span class="st ' . $s['status'] . '">' . Icon::i($icon[$s['status']] ?? 'circle') . '</span><b>' . Html::encode($s['step'])
            . '</b><span>' . Html::encode($s['detail']) . '</span><span class="ms">' . (int)$s['ms'] . ' ms</span></li>';
    }
    return $h;
};
?>
<?= $this->render('../_head', ['icon' => 'plug', 'title' => 'เชื่อมต่อ HOSxP',
    'action' => Html::a(Icon::i('stethoscope') . ' ทดสอบการเชื่อมต่อทั้งหมด', ['index'], ['class' => 'btn-sq ghost'])]) ?>

<div class="row g-3">
<div class="col-xl-8">
<section class="glass admin-card">
  <p class="src"><?= Icon::i('circle-info') ?>
    ค่าที่ใช้อยู่ตอนนี้มาจาก <b><?= $model->isStored() ? 'หน้าตั้งค่านี้' : 'ไฟล์ config (params / main-local.php)' ?></b>
    <?= $model->isStored() ? ' · บันทึกล่าสุด ' . Html::encode($model->updatedInfo()) : '' ?>
  </p>
  <?php if ($model->isPasswordBroken()): ?>
    <div class="admin-flash err"><?= Icon::i('triangle-exclamation') ?> ถอดรหัสรหัสผ่านที่บันทึกไว้ไม่ได้ (กุญแจ settings.secretKey / qrSecret ถูกเปลี่ยน) — กรอกรหัสผ่านใหม่แล้วบันทึก</div>
  <?php endif ?>

  <?php $f = ActiveForm::begin(['id' => 'his-form', 'options' => ['autocomplete' => 'off']]); ?>
  <label class="form-label"><?= $model->getAttributeLabel('driver') ?></label>
  <div class="drv">
    <?php foreach (HisSettings::DRIVERS as $k => $label): ?>
      <label><input type="radio" name="<?= Html::getInputName($model, 'driver') ?>" value="<?= $k ?>" <?= $model->driver === $k ? 'checked' : '' ?>>
        <span><b><?= $k === 'hosxp' ? Icon::i('hospital') . ' HOSxP' : Icon::i('vial') . ' ข้อมูลตัวอย่าง' ?></b><small><?= Html::encode($label) ?></small></span></label>
    <?php endforeach ?>
  </div>

  <fieldset id="hosxp-fields" style="margin-top:12px">
    <?= $f->field($model, 'mode')->inline()->radioList(['tcp' => 'ผ่านเครือข่าย (IP / พอร์ต)', 'socket' => 'Unix socket (ฐานอยู่เครื่องเดียวกัน)']) ?>
    <div class="row" data-mode="tcp">
      <div class="col-md-8"><?= $f->field($model, 'host')->textInput(['placeholder' => 'เช่น 192.168.10.5', 'inputmode' => 'url']) ?></div>
      <div class="col-md-4"><?= $f->field($model, 'port')->input('number', ['min' => 1, 'max' => 65535]) ?></div>
    </div>
    <div data-mode="socket"><?= $f->field($model, 'socket')->textInput(['placeholder' => '/tmp/mysql.sock']) ?></div>
    <div class="row">
      <div class="col-md-4"><?= $f->field($model, 'dbname')->textInput(['placeholder' => 'hos']) ?></div>
      <div class="col-md-4"><?= $f->field($model, 'username')->textInput(['placeholder' => 'smartqueue_ro', 'autocomplete' => 'off']) ?></div>
      <div class="col-md-4"><?= $f->field($model, 'password')->passwordInput([
          'autocomplete' => 'new-password', 'value' => '',
          'placeholder' => $model->hasPassword() ? '•••••• (เว้นว่าง = ใช้รหัสเดิม)' : 'ยังไม่ได้ตั้ง',
      ]) ?></div>
    </div>
    <div class="row">
      <div class="col-md-4"><?= $f->field($model, 'charset')->dropDownList(HisSettings::CHARSETS) ?></div>
      <div class="col-md-4"><?= $f->field($model, 'timeout')->dropDownList(HisSettings::TIMEOUTS) ?></div>
      <div class="col-md-4"><?= $f->field($model, 'hnLength')->dropDownList(HisSettings::HN_LENGTHS)->hint('HN 1234 → 000001234 เมื่อเลือก 9 หลัก') ?></div>
    </div>
  </fieldset>

  <div class="glass" style="padding:14px 16px;margin:14px 0;background:var(--glass-strong)">
    <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
      <b style="font-family:'Prompt'"><?= Icon::i('flask') ?> ทดสอบก่อนบันทึก</b>
      <input class="form-control" id="lookup" style="max-width:260px" placeholder="VN หรือ HN ตัวอย่าง (ไม่บังคับ)" inputmode="numeric">
      <button type="button" class="btn-sq c-sky" id="btn-test"><?= Icon::i('plug-circle-check') ?> ทดสอบการเชื่อมต่อ</button>
    </div>
    <ul class="steps" id="steps"><?= $steps ? $renderSteps($steps) : '' ?></ul>
  </div>

  <label style="display:flex;gap:8px;align-items:center;margin-bottom:10px"><input type="checkbox" name="force" value="1"> บันทึกแม้ทดสอบไม่ผ่าน (เช่น ตั้งล่วงหน้าก่อนเปิด firewall)</label>
  <div style="display:flex;gap:10px;flex-wrap:wrap">
    <button class="btn-sq c-teal"><?= Icon::i('floppy-disk') ?> ทดสอบแล้วบันทึก</button>
    <?= Html::a('ยกเลิก', ['/admin/default/index'], ['class' => 'btn-sq ghost']) ?>
  </div>
  <?php ActiveForm::end(); ?>

  <?php if ($model->isStored()): ?>
    <?= Html::beginForm(['his-reset'], 'post', ['style' => 'margin-top:14px', 'onsubmit' => "return confirm('ลบค่าที่บันทึกจากหน้านี้ แล้วกลับไปใช้ค่าจากไฟล์ config?')"]) ?>
      <button class="btn-sq ghost mini danger"><?= Icon::i('rotate-left') ?> กลับไปใช้ค่าจากไฟล์ config</button>
    <?= Html::endForm() ?>
  <?php endif ?>
</section>
</div>

<div class="col-xl-4">
<section class="glass admin-card">
  <h3 style="font-size:17px"><?= Icon::i('shield-halved') ?> บัญชีอ่านอย่างเดียวบน HOSxP</h3>
  <p class="src">ให้ DBA สร้างบัญชีที่ SELECT ได้แค่ 2 ตาราง และจำกัด IP ของเซิร์ฟเวอร์ SmartQueue (เปลี่ยน IP และรหัสผ่าน)</p>
  <pre class="sql">CREATE USER 'smartqueue_ro'@'10.0.20.15'
  IDENTIFIED BY 'รหัสผ่านยาว';
GRANT SELECT ON hos.ovst    TO 'smartqueue_ro'@'10.0.20.15';
GRANT SELECT ON hos.patient TO 'smartqueue_ro'@'10.0.20.15';</pre>
  <ul class="src" style="margin:12px 0 0;padding-left:18px">
    <li>เปิด firewall จาก VLAN เซิร์ฟเวอร์ไปพอร์ต 3306 ของ HOSxP</li>
    <li>ระบบตั้ง <code>READ ONLY</code> ทุกครั้งที่เชื่อม และรอไม่เกินเวลาที่ตั้ง ถ้า HOSxP ล่มจะใช้ข้อมูลที่เคยดึงไว้</li>
    <li>รหัสผ่านเก็บแบบเข้ารหัส ไม่แสดงกลับบนหน้านี้</li>
    <li>ตรวจจาก command line: <code>php yii his/check [VN]</code></li>
  </ul>
</section>
</div>
</div>

<?php
$testUrl = Url::to(['his-test']);
$js = <<<JS
(function(){
  const form = document.getElementById('his-form');
  const name = n => '[name="HisSettings[' + n + ']"]';
  function sync(){
    const hosxp = form.querySelector(name('driver') + ':checked')?.value === 'hosxp';
    document.getElementById('hosxp-fields').style.display = hosxp ? '' : 'none';
    const mode = form.querySelector(name('mode') + ':checked')?.value || 'tcp';
    form.querySelectorAll('[data-mode]').forEach(el => el.style.display = el.dataset.mode === mode ? '' : 'none');
  }
  form.addEventListener('change', sync); sync();

  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
  const ICON = {ok:'circle-check', warn:'triangle-exclamation', fail:'circle-xmark', info:'circle-info'};
  const list = document.getElementById('steps'), btn = document.getElementById('btn-test');
  btn.addEventListener('click', async () => {
    btn.disabled = true;
    list.innerHTML = '<li><span class="st info"><i class="fa-solid fa-spinner fa-spin"></i></span><span>กำลังทดสอบ…</span></li>';
    const data = Object.fromEntries(new FormData(form));
    data.lookup = document.getElementById('lookup').value;
    try {
      const r = await SQ.post('{$testUrl}', data);
      list.innerHTML = r.steps.map(s => '<li><span class="st ' + s.status + '"><i class="fa-solid fa-' + (ICON[s.status] || 'circle') + '"></i></span><b>'
        + esc(s.step) + '</b><span>' + esc(s.detail) + '</span><span class="ms">' + s.ms + ' ms</span></li>').join('');
    } catch (e) {
      list.innerHTML = '<li><span class="st fail"><i class="fa-solid fa-circle-xmark"></i></span><span>' + esc(e.message) + '</span></li>';
    } finally { btn.disabled = false; }
  });
})();
JS;
$this->registerJs($js);
