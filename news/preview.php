<?php

use Bitrix\Main\Application;
use Bitrix\Main\Loader;

define('STOP_STATISTICS', true);
define('NO_AGENT_CHECK', true);
define('SITE_TEMPLATE_ID', 'public');
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$request = Application::getInstance()->getContext()->getRequest();
if (!$request->isPost()) {
    http_response_code(405);
    header('Allow: POST');
    exit('Откройте предпросмотр из формы редактирования новости.');
}

$id = filter_var($request->getPost('ID') ?: '0', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
if ($id === false || !$USER->IsAuthorized() || !check_bitrix_sessid() || !Loader::includeModule('iblock') || !canPreviewNews($id)) {
    http_response_code(403);
    exit('Предпросмотр доступен пользователям с правом редактирования новости.');
}

$newsPreviewContent = $request->getPost('CONTENT');
if ($newsPreviewContent !== null && (!is_string($newsPreviewContent) || !isNewsPreviewContentValid($newsPreviewContent))) {
    http_response_code(422);
    exit('В новости есть блоки, которые нельзя открыть в предпросмотре.');
}

$title = $request->getPost('NAME');
$title = is_string($title) && trim($title) !== '' ? $title : 'Предпросмотр новости';
$date = $request->getPost('ACTIVE_FROM');
$timestamp = is_string($date) && $date !== '' ? MakeTimeStamp($date, CSite::GetDateFormat()) : false;
$detailText = $request->getPost('DETAIL_TEXT');
$arResult = [
    'ID' => $id,
    'IBLOCK_ID' => 3,
    'DISPLAY_ACTIVE_FROM' => $timestamp ? CIBlockFormatProperties::DateFormat('d.m.Y', $timestamp) : '',
    '~DETAIL_TEXT' => is_string($detailText) ? $detailText : '',
    'DETAIL_TEXT_TYPE' => $request->getPost('DETAIL_TEXT_TYPE') === 'html' ? 'html' : 'text',
];

$component = false;
$articlePath = SITE_TEMPLATE_PATH . '/components/bitrix/news/news/bitrix/news.detail/.default';
$blocksPath = SITE_TEMPLATE_PATH . '/components/sprint.editor/blocks/.default';
$nonce = bin2hex(random_bytes(16));
header("Content-Security-Policy: script-src 'nonce-{$nonce}'; object-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="<?= htmlspecialcharsbx(LANG_CHARSET) ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Предпросмотр · <?= htmlspecialcharsbx($title) ?></title>
    <link rel="stylesheet" href="<?= SITE_TEMPLATE_PATH ?>/assets/css/swiper-bundle.min.css">
    <link rel="stylesheet" href="<?= SITE_TEMPLATE_PATH ?>/assets/css/main.min.css">
    <link rel="stylesheet" href="<?= $blocksPath ?>/_style.css">
    <link rel="stylesheet" href="<?= $articlePath ?>/style.css">
    <script nonce="<?= $nonce ?>" src="<?= SITE_TEMPLATE_PATH ?>/assets/js/swiper-bundle.min.js" defer></script>
    <script nonce="<?= $nonce ?>" src="<?= $blocksPath ?>/_script.js" defer></script>
</head>
<body>
<main>
    <div class="container top40">
        <p>Предпросмотр новости</p>
        <p class="h2"><?= htmlspecialcharsbx($title) ?></p>
    </div>
    <?php require $_SERVER['DOCUMENT_ROOT'] . $articlePath . '/article.php'; ?>
</main>
</body>
</html>
