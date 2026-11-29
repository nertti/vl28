<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

$blockParams = [
    'ELEMENT_ID' => $arResult['ID'],
    'IBLOCK_ID' => $arResult['IBLOCK_ID'],
    'PROPERTY_CODE' => 'CONTENT',
];
if (isset($newsPreviewContent)) {
    // An empty value means the editor removed all blocks.
    unset($blockParams['ELEMENT_ID']);
    $blockParams['JSON'] = $newsPreviewContent;
}
?>
<section class="default top0">
    <div class="container ">
        <span class="date"><?= $arResult['DISPLAY_ACTIVE_FROM'] ?></span>
        <div class="news-content">
            <?= FormatText($arResult['~DETAIL_TEXT'] ?? '', $arResult['DETAIL_TEXT_TYPE'] ?? 'text') ?>
            <?php $APPLICATION->IncludeComponent(
                "sprint.editor:blocks",
                ".default",
                $blockParams,
                $component,
            ); ?>
        </div>
    </div>
    <div class="container">
        <a href="/news/" class="default__link default__link_news">Читать другие статьи</a>
    </div>
</section>
