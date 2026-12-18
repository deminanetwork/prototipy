<?php
// Настройки оплаты картой (Т-Банк): терминал, пароль, налогообложение, НДС. Только для роли «Владелец».
// Сохраняется в tbank.json в закрытой папке вне сайта. Пароль терминала на странице не показывается.
declare(strict_types=1);

$priv = require dirname(__DIR__) . '/zayavki-put.php';
$cfg  = is_readable($priv . '/config.php') ? require $priv . '/config.php' : [];
require dirname(__DIR__) . '/zayavka-oplata.php';
require dirname(__DIR__) . '/admin/lib/boot.php';
require dirname(__DIR__) . '/admin/lib/auth.php';
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
$kto = current_user();
if (!$kto) { header('Location: ../admin/?next=zayavki', true, 302); exit; }
if (($kto['role'] ?? '') !== 'owner') { http_response_code(403); exit('Страница доступна только владельцу магазина.'); }
umask(0077);

$TAX = ['osn' => 'ОСН — общая система', 'usn_income' => 'УСН «доходы»', 'usn_income_outcome' => 'УСН «доходы минус расходы»',
        'patent' => 'Патент (ПСН)', 'esn' => 'ЕСХН'];
$NDS = ['none' => 'Без НДС', 'vat0' => 'НДС 0%', 'vat5' => 'НДС 5%', 'vat7' => 'НДС 7%', 'vat10' => 'НДС 10%', 'vat22' => 'НДС 22%'];
$FFD = ['1.05' => 'ФФД 1.05', '1.2' => 'ФФД 1.2'];
$SPOSOB = ['full_prepayment' => 'Полная предоплата — товар передаём позже, при доставке', 'full_payment' => 'Полный расчёт — товар передан в момент оплаты'];

$c = tbankCfg($priv, true);
$token = hash_hmac('sha256', 'oplata', (string)$_SESSION['csrf']);
$soobshenie = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!hash_equals($token, (string)($_POST['t'] ?? ''))) { http_response_code(400); exit('Ошибка формы'); }
    $novy = $c;
    $novy['terminal']   = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($_POST['terminal'] ?? ''));
    $pw = trim((string)($_POST['password'] ?? ''));
    if ($pw !== '') $novy['password'] = $pw;                       // пустое поле — пароль не меняем
    if (!empty($_POST['sbros_parolya'])) $novy['password'] = '';
    // сменили терминал (например, тестовый на рабочий), а пароль не вставили — старый пароль к новому терминалу не подойдёт
    $bezParolya = $novy['terminal'] !== $c['terminal'] && $pw === '';
    if ($bezParolya) $novy['password'] = '';
    $novy['taxation']   = isset($TAX[$_POST['taxation'] ?? '']) ? $_POST['taxation'] : $c['taxation'];
    $novy['tax']        = isset($NDS[$_POST['tax'] ?? '']) ? $_POST['tax'] : $c['tax'];
    $novy['ffd']        = isset($FFD[$_POST['ffd'] ?? '']) ? $_POST['ffd'] : $c['ffd'];
    $novy['sposob']     = isset($SPOSOB[$_POST['sposob'] ?? '']) ? $_POST['sposob'] : $c['sposob'];
    $novy['vklyucheno'] = !empty($_POST['vklyucheno']) && $novy['terminal'] !== '' && $novy['password'] !== '';
    file_put_contents($priv . '/tbank.json', json_encode($novy, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    chmod($priv . '/tbank.json', 0600);
    file_put_contents($priv . '/notify.log', date('Y-m-d H:i:s') . ' oplata nastroyki ' . ($novy['vklyucheno'] ? 'vkl' : 'vykl') . ' terminal ' . $novy['terminal'] . ' (' . ($kto['login'] ?? '') . ")\n", FILE_APPEND);
    header('Location: oplata.php?ok=' . ($bezParolya ? 2 : 1), true, 303);
    exit;
}
if (isset($_GET['ok'])) $soobshenie = $_GET['ok'] === '2' ? 'Терминал сохранён, но для нового терминала нужен его пароль. Вставьте пароль, поставьте «Включить» и сохраните ещё раз. Пока пароля нет, оплата картой выключена.' : 'Сохранено.';

$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$sayt = saytAdres($cfg);
$test = str_ends_with($c['terminal'], 'DEMO');
$opt = static function (array $spisok, string $tek) use ($e) {
    foreach ($spisok as $k => $t) echo '<option value="' . $e($k) . '"' . ($k === $tek ? ' selected' : '') . '>' . $e($t) . "</option>\n";
};
?><!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Оплата картой — настройки</title>
<style>
  :root{--ink:#1F2A24;--soft:#5E6A62;--bg:#F6F1E8;--card:#fff;--line:rgba(31,42,36,.12);--akcent:#254C3B;--ok:#2E7D4F;--warn:#9A5B12}
  *{box-sizing:border-box}
  body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.5 -apple-system,"Segoe UI",Roboto,Arial,sans-serif}
  .wrap{max-width:680px;margin:0 auto;padding:36px 16px 80px}
  h1{font-size:26px;font-weight:600;margin:0 0 6px}
  .sub{color:var(--soft);margin:0 0 20px}
  .nav-k{margin:0 0 10px;color:var(--soft)}.nav-k a{color:inherit}
  .card{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:20px;margin-bottom:16px}
  label{display:block;font-weight:600;margin:14px 0 6px}
  label:first-child{margin-top:0}
  input[type=text],input[type=password],select{width:100%;font:inherit;font-size:16px;padding:10px 12px;border-radius:10px;border:1px solid var(--line);background:#fff;color:var(--ink)}
  .hint{font-size:13.5px;color:var(--soft);margin:6px 0 0}
  .check{display:flex;gap:10px;align-items:flex-start;font-weight:600}
  .check input{width:20px;height:20px;margin-top:1px}
  .btn{display:inline-block;padding:12px 20px;border-radius:999px;background:var(--akcent);color:#fff;border:0;font:inherit;font-size:15px;cursor:pointer}
  .state{display:inline-block;font-size:13px;padding:3px 10px;border-radius:999px;background:#EDE6DA;color:var(--soft)}
  .state.on{background:#DCEFE2;color:var(--ok)}.state.test{background:#F7E7CF;color:var(--warn)}
  .ok{background:#DCEFE2;color:var(--ok);padding:10px 14px;border-radius:12px;margin-bottom:16px}
  .ok.warn{background:#F7E7CF;color:var(--warn)}
  code{background:#F1ECE2;padding:2px 6px;border-radius:6px;font-size:13.5px;overflow-wrap:anywhere}
</style>
</head>
<body>
<div class="wrap">
  <p class="nav-k"><a href="../admin/">← Кабинет</a> · <a href="./">Заказы</a></p>
  <h1>Оплата картой на сайте</h1>
  <p class="sub">Т-Банк, интернет-эквайринг.
    <?php if ($c['vklyucheno'] && $c['terminal'] !== '' && $c['password'] !== ''): ?><span class="state <?= $test ? 'test' : 'on' ?>"><?= $test ? 'Включена · тестовый терминал' : 'Включена' ?></span>
    <?php else: ?><span class="state">Выключена — заказы с оплатой картой принимаются без перехода к банку</span><?php endif; ?></p>
<?php if ($soobshenie): ?><div class="ok<?= ($_GET['ok'] ?? '') === '2' ? ' warn' : '' ?>"><?= $e($soobshenie) ?></div><?php endif; ?>
  <form method="post" autocomplete="off">
    <input type="hidden" name="t" value="<?= $e($token) ?>">
    <div class="card">
      <label for="terminal">Терминал (TerminalKey)</label>
      <input type="text" id="terminal" name="terminal" value="<?= $e($c['terminal']) ?>" placeholder="например, 1734567890123DEMO" spellcheck="false">
      <p class="hint">Т-Бизнес → Интернет-эквайринг → Магазины → ваш магазин → Терминалы. У тестового терминала в конце стоит DEMO.</p>
      <label for="password">Пароль терминала</label>
      <input type="password" id="password" name="password" value="" placeholder="<?= $c['password'] !== '' ? 'Пароль сохранён. Оставьте пустым, чтобы не менять' : 'Вставьте пароль из Т-Бизнеса' ?>" autocomplete="new-password">
      <p class="hint">Пароль хранится в закрытой папке на хостинге и на этой странице не показывается.<?php if ($c['password'] !== ''): ?> <label class="check" style="display:inline-flex;font-weight:400;margin:6px 0 0"><input type="checkbox" name="sbros_parolya" value="1"> Удалить сохранённый пароль</label><?php endif; ?></p>
    </div>
    <div class="card">
      <label for="taxation">Система налогообложения ИП</label>
      <select id="taxation" name="taxation"><?php $opt($TAX, $c['taxation']); ?></select>
      <label for="tax">НДС в чеке</label>
      <select id="tax" name="tax"><?php $opt($NDS, $c['tax']); ?></select>
      <p class="hint">Уточните у бухгалтера. На УСН и патенте обычно «Без НДС».</p>
      <label for="ffd">Формат чеков (ФФД) онлайн-кассы</label>
      <select id="ffd" name="ffd"><?php $opt($FFD, $c['ffd']); ?></select>
      <p class="hint">Указан в настройках онлайн-кассы, к которой банк передаёт чеки.</p>
      <label for="sposob">Признак расчёта в чеке</label>
      <select id="sposob" name="sposob"><?php $opt($SPOSOB, $c['sposob']); ?></select>
      <p class="hint">Покупатель платит заранее, а товар получает при доставке, поэтому обычно «Полная предоплата». Уточните у бухгалтера.</p>
    </div>
    <div class="card">
      <label class="check"><input type="checkbox" name="vklyucheno" value="1"<?= $c['vklyucheno'] ? ' checked' : '' ?>> Включить оплату картой на сайте</label>
      <p class="hint">Когда включено, покупатель после «Подтвердить заказ» переходит на защищённую страницу Т-Банка. Без терминала и пароля включить нельзя.</p>
    </div>
    <button class="btn">Сохранить</button>
  </form>
  <div class="card" style="margin-top:22px">
    <b>Адрес для уведомлений</b>
    <p class="hint" style="margin-top:4px">Если Т-Бизнес попросит указать его в настройках терминала:<br><code><?= $e($sayt) ?>/oplata-bank.php</code></p>
    <p class="hint">Сайт сам передаёт этот адрес банку при каждом платеже, поэтому обычно указывать его не нужно.</p>
  </div>
</div>
</body>
</html>
