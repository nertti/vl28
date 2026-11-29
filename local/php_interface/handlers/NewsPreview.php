<?php

function addNewsPreviewButton($form): void
{
    global $APPLICATION;

    if (
        !$form instanceof CAdminForm
        || $form->GetName() !== 'form_element_3'
        || $APPLICATION->GetCurPage(false) !== '/bitrix/admin/iblock_element_edit.php'
    ) {
        return;
    }

    $property = CIBlockProperty::GetList([], [
        'IBLOCK_ID' => 3,
        'CODE' => 'CONTENT',
        'USER_TYPE' => 'sprint_editor',
    ])->Fetch();
    $propertyId = (int) ($property['ID'] ?? 0);

    $form->sButtonsContent .= '<button type="button" class="adm-btn" data-news-preview="' . $propertyId
        . '">Предпросмотр</button>'
        . '<script src="/local/admin/news-preview.js" defer></script>';
}

function canPreviewNews(int $id): bool
{
    if ($id === 0) {
        return CIBlockRights::UserHasRightTo(3, 3, 'section_element_bind');
    }

    $element = CIBlockElement::GetList([], ['ID' => $id, 'IBLOCK_ID' => 3, 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID'])->Fetch();

    return $element && (
        CIBlockElementRights::UserHasRightTo(3, $id, 'element_edit')
        || CIBlockElementRights::UserHasRightTo(3, $id, 'element_edit_any_wf_status')
    );
}

function isNewsPreviewContentValid(string $json): bool
{
    if ($json === '') {
        return true;
    }

    $data = json_decode($json, true, 64);
    if (!is_array($data)) {
        return false;
    }

    // Sprint uses block names to resolve PHP templates, including inside nested blocks.
    $values = new RecursiveIteratorIterator(new RecursiveArrayIterator($data), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($values as $key => $value) {
        if ($key === 'name' && (
            !is_string($value)
            || !preg_match('/\A[a-z][a-z0-9_]*\z/', $value)
            || in_array($value, ['component', 'snippet', 'dump'], true)
        )) {
            return false;
        }
    }

    return true;
}
