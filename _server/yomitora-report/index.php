<?php
declare(strict_types=1);
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' blob:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
session_set_cookie_params(['secure' => true, 'httponly' => true, 'samesite' => 'Lax', 'path' => dirname($_SERVER['SCRIPT_NAME']) . '/']);
session_start();
if (!isset($_SESSION['token'])) $_SESSION['token'] = bin2hex(random_bytes(24));
function escape(string $text): string { return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$homepage = ($_GET['app'] ?? '') === 'hp';
$english = ($_GET['lang'] ?? '') === 'en';
$appName = $homepage ? ($english ? 'Sayo’s website' : 'さよのHP') : ($english ? 'YomiTora' : 'よみトラ');
function msg(string $ja, string $en): string { global $english; return $english ? $en : $ja; }
$error = '';
$details = '';
$sent = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!is_string($_POST['token'] ?? null) || !hash_equals($_SESSION['token'], $_POST['token'])) {
            throw new RuntimeException(msg('受付できませんでした。ページを更新してもう一度お試しください。','Please reload the page and try again.'));
        }
        $details = is_string($_POST['details'] ?? null) ? trim($_POST['details']) : '';
        if ($details === '' || mb_strlen($details, 'UTF-8') > 3000) {
            throw new RuntimeException(msg('報告内容を1〜3000文字で入力してください。','Enter a description of 1–3000 characters.'));
        }
        $configPath = dirname($_SERVER['DOCUMENT_ROOT']) . '/yomitora-report-config.php';
        $config = is_readable($configPath) ? require $configPath : [];
        $recipient = $config['to'] ?? '';
        $from = $config['from'] ?? '';
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL) || !filter_var($from, FILTER_VALIDATE_EMAIL)
            || preg_match('/[\r\n]/', $from . $recipient)) {
            throw new RuntimeException(msg('現在メールを送れません。時間をおいてお試しください。','Email is currently unavailable. Please try again later.'));
        }
        $attachment = null;
        $upload = $_FILES['image'] ?? null;
        if ($upload && ($upload['error'] ?? null) !== UPLOAD_ERR_NO_FILE) {
            if ($upload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])
                || filesize($upload['tmp_name']) > 5 * 1024 * 1024) {
                throw new RuntimeException(msg('画像は5MB以内のものを選んでください。','Choose an image up to 5 MB.'));
            }
            $info = @getimagesize($upload['tmp_name']);
            $extensions = ['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'];
            $mime = $info['mime'] ?? '';
            if (!isset($extensions[$mime])) throw new RuntimeException(msg('PNG・JPEG・WebPの画像を選んでください。','Choose a PNG, JPEG or WebP image.'));
            $attachment = ['mime'=>$mime, 'name'=>'screenshot.' . $extensions[$mime], 'bytes'=>file_get_contents($upload['tmp_name'])];
            if ($attachment['bytes'] === false) throw new RuntimeException(msg('画像を読み込めませんでした。','The image could not be read.'));
        }
        // Private temporary files hold only a count and timestamp, never report contents.
        $lock = fopen(sys_get_temp_dir() . '/yomitora-mail-' . hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', $config['rate_key']), 'c+');
        if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException(msg('現在混み合っています。後ほどお試しください。','The service is busy. Please try again later.'));
        try {
            $window = json_decode(stream_get_contents($lock), true) ?: [0,0];
            if (time() - $window[0] >= 3600) $window = [time(),0];
            if ($window[1] >= 5) throw new RuntimeException(msg('送信回数の上限です。1時間ほどおいてお試しください。','Too many reports. Please try again in an hour.'));
            $boundary = 'yomi-' . bin2hex(random_bytes(16));
            $headers = "From: YomiTora <{$from}>\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"{$boundary}\"";
            $body = "--{$boundary}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($details));
            if ($attachment) {
                $body .= "--{$boundary}\r\nContent-Type: " . $attachment['mime'] . "\r\nContent-Disposition: attachment; filename=\"" . $attachment['name'] . "\"\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($attachment['bytes']));
            }
            $body .= "--{$boundary}--\r\n";
            if (!mail($recipient, '=?UTF-8?B?' . base64_encode($appName . '｜バグ報告') . '?=', $body, $headers)) {
                throw new RuntimeException(msg('送信できませんでした。時間をおいてお試しください。','Sending failed. Please try again later.'));
            }
            $window[1]++;
            rewind($lock); ftruncate($lock, 0); fwrite($lock, json_encode($window)); fflush($lock);
        } finally { flock($lock, LOCK_UN); fclose($lock); }
        $_SESSION['sent'] = true;
        $_SESSION['token'] = bin2hex(random_bytes(24));
        header('Location: ./?' . http_build_query(['app'=>$homepage ? 'hp' : 'yomitora','lang'=>$english ? 'en' : 'ja']), true, 303);
        exit;
    } catch (RuntimeException $exception) { $error = $exception->getMessage(); }
} else {
    $sent = !empty($_SESSION['sent']);
    unset($_SESSION['sent']);
}
?>
<!doctype html>
<html lang="<?= $english ? 'en' : 'ja' ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= msg('バグ報告','Report a bug') ?> | <?= escape($appName) ?></title><link rel="stylesheet" href="report.css"><script defer src="report.js"></script></head>
<body><main><p class="brand"><?= escape($appName) ?></p>
<?php if ($sent): ?><h1><?= msg('報告を受け付けました','Report received') ?></h1><p><?= msg('ご報告ありがとうございます。このウィンドウを閉じて元のページに戻れます。','Thank you. You can close this window to return to the original page.') ?></p>
<?php else: ?><h1><?= msg('バグ報告','Report a bug') ?></h1>
<form method="post" enctype="multipart/form-data">
<input type="hidden" name="token" value="<?= escape($_SESSION['token']) ?>">
<label for="details"><?= msg('どんな不具合がありましたか？','What went wrong?') ?></label>
<textarea id="details" name="details" rows="6" maxlength="3000" required placeholder="<?= msg('例：押したボタンと、そのあと表示された内容を教えてください。','For example, which button did you press and what happened next?') ?>"><?= escape($details) ?></textarea>
<label for="image"><?= msg('スクリーンショット','Screenshot') ?> <small><?= msg('任意','Optional') ?></small></label>
<div class="attachment"><p><?= msg('コピーした画像を貼り付けるか、ファイルを選んでください。','Paste a copied image or choose a file.') ?></p>
<input id="image" name="image" type="file" accept="image/png,image/jpeg,image/webp" aria-describedby="limits">
<button type="button" id="paste" hidden><?= msg('画像を貼り付ける','Paste an image') ?></button>
<small id="limits">PNG / JPEG / WebP · 5 MB</small>
<div id="selection" hidden><img id="preview" alt="<?= msg('添付する画像','Image to attach') ?>"><button type="button" id="remove"><?= msg('画像を外す','Remove image') ?></button></div>
<p id="image-message" role="status"></p></div>
<?php if ($error !== ''): ?><p class="error" role="alert"><?= escape($error) ?> <?= msg('画像を添付していた場合は再度選んでください。','Please reselect your image if you attached one.') ?></p><?php endif; ?>
<button id="submit" type="submit"><?= msg('報告を送る','Send report') ?></button>
</form><?php endif; ?></main></body></html>
