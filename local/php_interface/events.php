<?php
$eventManager = \Bitrix\Main\EventManager::getInstance();

$eventManager->addEventHandler('sale', 'OnOrderUpdate', 'onOrderPaid');
$eventManager->addEventHandler('sale', 'OnOrderAdd', 'onOrderPaid');
//$eventManager->addEventHandler('sale', 'OnSaleOrderSaved', 'onOrderCreate');
$eventManager->addEventHandler('sale', 'OnSaleOrderSaved', 'afterOrderCreate');
$eventManager->addEventHandler('sale', 'OnSaleOrderSaved', 'onOrderCancel');
$eventManager->addEventHandler('sale', 'OnOrderUpdate', 'onOrderPaidHandler');

// после регистрации считаем какая карта лояльности и скидка
$eventManager->addEventHandler("main", "OnAfterUserRegister", "onAfterUserUpdateHandler");
// при изменении свойств карт лояльности пересчитываем карты у пользователей
$eventManager->addEventHandler("iblock", "OnAfterIBlockElementUpdate", "OnLoyaltyCardChanged");

AddEventHandler("main", "OnAfterUserAuthorize", Array("RememberAuth", "OnAfterUserAuthorize"));
AddEventHandler("main", "OnUserLogout", Array("OutUser", "OnAfterUserExit"));

AddEventHandler('iblock', 'OnBeforeIBlockElementAdd', [NewsPublication::class, 'beforeAdd']);
AddEventHandler('iblock', 'OnBeforeIBlockElementUpdate', [NewsPublication::class, 'beforeUpdate']);
AddEventHandler('iblock', 'OnAfterIBlockElementAdd', [NewsPublication::class, 'afterAdd']);
AddEventHandler('iblock', 'OnAfterIBlockElementUpdate', [NewsPublication::class, 'afterUpdate']);
AddEventHandler('iblock', 'OnAfterIBlockElementDelete', [NewsPublication::class, 'afterDelete']);

AddEventHandler('main', 'OnAdminTabControlBegin', 'addNewsPreviewButton');
