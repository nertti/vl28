<?php
// ПОДКЛЮЧАЕМ ФУНКЦИИ
if(file_exists($_SERVER['DOCUMENT_ROOT']. "/local/php_interface/include/functions.php"))
    require_once($_SERVER['DOCUMENT_ROOT'] . "/local/php_interface/include/functions.php");
// Подключаем класс события полной оплаты заказа
if(file_exists($_SERVER['DOCUMENT_ROOT']. "/local/php_interface/handlers/OrderHandler.php"))
    require_once($_SERVER['DOCUMENT_ROOT'] . "/local/php_interface/handlers/OrderHandler.php");
// Подключаем класс добавления новости
if(file_exists($_SERVER['DOCUMENT_ROOT']. "/local/php_interface/handlers/NewsHandler.php"))
    require_once($_SERVER['DOCUMENT_ROOT'] . "/local/php_interface/handlers/NewsHandler.php");
require_once __DIR__ . '/handlers/NewsPreview.php';
// ПОДКЛЮЧАЕМ СОБЫТИЯ
if(file_exists($_SERVER['DOCUMENT_ROOT']. "/local/php_interface/events.php"))
    require_once($_SERVER['DOCUMENT_ROOT'] . "/local/php_interface/events.php");
//запомнить авторизацию
if(file_exists($_SERVER['DOCUMENT_ROOT']."/local/php_interface/classes/RememberAuth.php"))
    require_once ($_SERVER['DOCUMENT_ROOT']."/local/php_interface/classes/RememberAuth.php");
if(file_exists($_SERVER['DOCUMENT_ROOT']."/local/php_interface/classes/OutUser.php"))
    require_once ($_SERVER['DOCUMENT_ROOT']."/local/php_interface/classes/OutUser.php");

if(file_exists($_SERVER['DOCUMENT_ROOT']."/local/php_interface/classes/PayKeeper.php"))
    require_once ($_SERVER['DOCUMENT_ROOT']."/local/php_interface/classes/PayKeeper.php");
if(file_exists($_SERVER['DOCUMENT_ROOT']."/local/php_interface/classes/BasketData.php"))
    require_once ($_SERVER['DOCUMENT_ROOT']."/local/php_interface/classes/BasketData.php");
