<?php

require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_before.php");

use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Bitrix\Sale\Basket;
use Bitrix\Sale\Order;
use Bitrix\Sale\Delivery;
use Bitrix\Sale\PaySystem;
use Bitrix\Sale\DiscountCouponsManager;
use Bitrix\Sale\Internals\OrderPropsValueTable;
use Bitrix\Sale\Registry;

Loader::includeModule('sale');
Loader::includeModule('catalog');
Loader::includeModule('highloadblock');

$context = Application::getInstance()->getContext();
$request = $context->getRequest();
$postData = $request->getPostList()->toArray();
$getData = $request->getQueryList()->toArray();

// Визит браузера (редирект PayKeeper) — не обрабатываем как callback
if (!$request->isPost() || empty($postData['orderid'])) {
    $tmpOrderId = $getData['tmp_order_id'] ?? $getData['orderid'] ?? '';
    $redirectUrl = '/ajax/paySuccess.php';

    if (($getData['result'] ?? '') === 'fail') {
        LocalRedirect('/ajax/payError.php');
    }

    if ($tmpOrderId !== '') {
        $redirectUrl .= '?tmp_order_id=' . urlencode($tmpOrderId);
    } elseif (!empty($getData['payment_id'])) {
        $redirectUrl .= '?payment_id=' . urlencode($getData['payment_id']);
    }

    LocalRedirect($redirectUrl);
}

// Предупреждения PHP не должны попадать в ответ PayKeeper.
ini_set('display_errors', '0');

$orderTempId = $postData['orderid'];
$paymentId = $postData['id'] ?? '';
$sum = $postData['sum'] ?? '';
$clientId = $postData['clientid'] ?? '';
$signature = $postData['key'] ?? '';

if (!is_string($orderTempId) || !is_string($paymentId) || $paymentId === ''
    || !is_string($sum) || !is_numeric($sum) || !is_string($clientId) || !is_string($signature)
) {
    http_response_code(400);
    echo 'INVALID_PAYMENT_DATA';
    return;
}

require $_SERVER['DOCUMENT_ROOT'] . '/local/php_interface/include/alfa_auth.php';

if (!isset($alfaSecret) || $alfaSecret === '') {
    http_response_code(500);
    echo 'PAYKEEPER_SECRET_MISSING';
    return;
}

if (!hash_equals(md5($paymentId . $sum . $clientId . $orderTempId . $alfaSecret), $signature)) {
    http_response_code(403);
    echo 'INVALID_SIGNATURE';
    return;
}

$acknowledgement = 'OK ' . md5($paymentId . $alfaSecret);
header('Content-Type: text/plain; charset=UTF-8');

$connection = Application::getConnection();
$lockName = 'vl28.paykeeper.' . $orderTempId;
if (!$connection->lock($lockName, 15)) {
    http_response_code(503);
    echo 'PAYMENT_PROCESSING';
    return;
}

try {
    // Читаем статус только после получения блокировки.
    $pendingRows = getHLData('PendingPayments', ['=UF_ORDER_ID' => $orderTempId]);
    $pendingOrder = $pendingRows[0] ?? null;
    if (!$pendingOrder) {
        http_response_code(404);
        echo 'ORDER_NOT_FOUND';
        return;
    }

    if ($pendingOrder['UF_STATUS'] === 'PAID') {
        $recordedPaymentId = (string)($pendingOrder['UF_PAYKEEPER_ID'] ?? '');
        if ($recordedPaymentId !== '' && $recordedPaymentId !== $paymentId) {
            http_response_code(409);
            echo 'ORDER_ALREADY_PAID';
            return;
        }
        echo $acknowledgement;
        return;
    }

    $fields = json_decode($pendingOrder['UF_DATA'], true);
    if (!is_array($fields) || !$fields) {
        throw new RuntimeException('ORDER_DATA_EMPTY');
    }

    // Заказ мог сохраниться до сбоя при обновлении PendingPayments.
    $savedOrder = OrderPropsValueTable::getList([
        'select' => ['ORDER_ID'],
        'filter' => [
            '=ENTITY_TYPE' => Registry::ENTITY_ORDER,
            '=CODE' => 'PAYMENT_ID',
            '=VALUE' => $paymentId,
        ],
        'order' => ['ORDER_ID' => 'ASC'],
        'limit' => 1,
    ])->fetch();

    $fields['bitrixOrderId'] = $savedOrder
        ? (int)$savedOrder['ORDER_ID']
        : createPaidPayKeeperOrder($fields, (int)$pendingOrder['UF_USER_ID'], $orderTempId, $paymentId, (float)$sum);

    if (!updateHLData('PendingPayments', (int)$pendingOrder['ID'], [
        'UF_STATUS' => 'PAID',
        'UF_PAYKEEPER_ID' => $paymentId,
        'UF_DATA' => json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
    ])) {
        throw new RuntimeException('PENDING_PAYMENT_UPDATE_ERROR');
    }

    echo $acknowledgement;
} catch (Throwable $exception) {
    error_log('VL28 PayKeeper payment ' . $paymentId . ': ' . $exception->getMessage());
    http_response_code(500);
    echo 'PAYMENT_PROCESSING_ERROR';
} finally {
    $connection->unlock($lockName);
}

function createPaidPayKeeperOrder(
    array $fields,
    int $userId,
    string $orderTempId,
    string $paymentId,
    float $amount
): int {
    $siteId = $fields['siteId'];
    $fUserId = $fields['fUserId'];
    $bonusWithdraw = (float)($fields['bonusWithdraw'] ?? 0);
    $expectedAmount = (float)($fields['payAmount'] ?? 0);

    $basket = Basket::loadItemsForFUser($fUserId, $siteId);

    if ($basket->isEmpty()) {
        throw new RuntimeException('BASKET_EMPTY');
    }

    // Callback PayKeeper не содержит сессию покупателя: используем владельца заказа.
    DiscountCouponsManager::reInit(
        DiscountCouponsManager::MODE_CLIENT,
        ['userId' => (int)$userId],
        true
    );
    if (!empty($fields['promocode'])) {
        DiscountCouponsManager::add($fields['promocode']);
    }
    $basket->refreshData(['PRICE', 'COUPONS']);

    $order = Order::create($siteId, $userId);
    $order->setPersonTypeId(1);
    $order->setBasket($basket);
    $order->setField('USER_DESCRIPTION', $fields['comment'] ?? '');

    $shipmentCollection = $order->getShipmentCollection();
    $shipment = $shipmentCollection->createItem();
    $shipmentItemCollection = $shipment->getShipmentItemCollection();

    foreach ($basket as $basketItem) {
        $shipmentItem = $shipmentItemCollection->createItem($basketItem);
        $shipmentItem->setQuantity($basketItem->getQuantity());
    }

    $deliveryId = (int)($fields['delivery'] ?? 1);
    $service = Delivery\Services\Manager::getById($deliveryId);
    $deliveryService = Delivery\Services\Manager::getObjectById($deliveryId);

    if ($deliveryService) {
        $shipment->setDeliveryService($deliveryService);
    }

    $shipment->setFields([
        'DELIVERY_ID' => $service['ID'],
        'DELIVERY_NAME' => $service['NAME'],
        'BASE_PRICE_DELIVERY' => $fields['deliveryPrice'],
        'PRICE_DELIVERY' => $fields['deliveryPrice'],
        'CUSTOM_PRICE_DELIVERY' => 'Y',
    ]);

    $order->doFinalAction(true);

    $orderPrice = (float)$order->getPrice();
    $cardAmount = $amount > 0 ? $amount : max(0, $orderPrice - $bonusWithdraw);

    if ($expectedAmount > 0 && abs($cardAmount - $expectedAmount) > 0.02) {
        file_put_contents(
            $_SERVER['DOCUMENT_ROOT'] . '/local/payInfoLog.txt',
            date('Y-m-d H:i:s') . " AMOUNT_MISMATCH tmp={$orderTempId} paid={$cardAmount} expected={$expectedAmount} order={$orderPrice}\n",
            FILE_APPEND
        );
    }

    $paymentCollection = $order->getPaymentCollection();
    $paySystemService = PaySystem\Manager::getObjectById(8);

    if ($bonusWithdraw > 0) {
        $bonusPayment = $paymentCollection->createItem();
        $bonusPayment->setFields([
            'PAY_SYSTEM_ID' => 6,
            'PAY_SYSTEM_NAME' => PaySystem\Manager::getObjectById(6)->getField('NAME'),
            'SUM' => $bonusWithdraw,
        ]);
        $bonusPayment->setField('PAID', 'Y');
    }

    $cardPayment = $paymentCollection->createItem();
    $cardPayment->setFields([
        'PAY_SYSTEM_ID' => $paySystemService->getField('PAY_SYSTEM_ID'),
        'PAY_SYSTEM_NAME' => $paySystemService->getField('NAME'),
        'SUM' => $cardAmount,
        'PAID' => 'Y',
    ]);

    $propertyCollection = $order->getPropertyCollection();

    $paymentIdProperty = $propertyCollection->getItemByOrderPropertyCode('PAYMENT_ID');
    if (!$paymentIdProperty) {
        throw new RuntimeException('PAYMENT_ID_PROPERTY_MISSING');
    }
    $paymentIdProperty->setValue($paymentId);

    if ($prop = $propertyCollection->getItemByOrderPropertyCode('EMAIL')) {
        $prop->setValue($fields['email']);
    }

    if ($prop = $propertyCollection->getItemByOrderPropertyCode('PHONE')) {
        $prop->setValue($fields['phone']);
    }

    if ($prop = $propertyCollection->getItemByOrderPropertyCode('NAME')) {
        $prop->setValue($fields['name']);
    }

    if ($prop = $propertyCollection->getItemByOrderPropertyCode('SURNAME')) {
        $prop->setValue($fields['surname']);
    }

    if ($prop = $propertyCollection->getItemByOrderPropertyCode('CITY')) {
        $prop->setValue($fields['city']);
    }

    if ($prop = $propertyCollection->getItemByOrderPropertyCode('STREET')) {
        $prop->setValue($fields['street']);
    }

    if ($prop = $propertyCollection->getItemByOrderPropertyCode('HOUSE')) {
        $prop->setValue($fields['dom']);
    }

    if ($prop = $propertyCollection->getItemByOrderPropertyCode('APARTMENT')) {
        $prop->setValue($fields['kvartira']);
    }

    if ($prop = $propertyCollection->getItemByOrderPropertyCode('BONUS')) {
        $prop->setValue($fields['bonusPoints']);
    }

    if ($prop = $propertyCollection->getItemByOrderPropertyCode('ADDRESS')) {
        $prop->setValue($fields['address_cdek']);
    }

    if ($prop = $propertyCollection->getItemByOrderPropertyCode('UTM_SOURCE')) {
        $prop->setValue($fields['utmSource']);
    }

    if ($prop = $propertyCollection->getItemByOrderPropertyCode('UTM_CAMPAIGN')) {
        $prop->setValue($fields['utmCampaign']);
    }

    if ($prop = $propertyCollection->getItemByOrderPropertyCode('UTM_PARTNER')) {
        $prop->setValue($fields['utmPartner']);
    }

    $order->doFinalAction(true);

    // Сохраняем только реально применённые купоны, а не введённый клиентом текст.
    // COMMENTS виден менеджеру в карточке заказа и не зависит от текущей сессии.
    $discountData = $order->getDiscount()->getApplyResult(true);
    $appliedPromoCodes = [];
    foreach (($discountData['COUPON_LIST'] ?? []) as $couponCode => $coupon) {
        if (($coupon['APPLY'] ?? 'N') === 'Y') {
            $appliedPromoCodes[] = (string)($coupon['COUPON'] ?? $couponCode);
        }
    }
    if ($appliedPromoCodes) {
        $order->setField('COMMENTS', 'Промокод: ' . implode(', ', array_unique($appliedPromoCodes)));
    }

    $orderId = $order->getId();

    if ($fields['cdek'] === 'Y') {
        require_once $_SERVER['DOCUMENT_ROOT'] . '/ajax/cdek/create_cdek_order.php';

        $cdekOrderData = [
            'order_number' => $orderId . '-' . time(),
            'tariff_code' => $fields['tariff_cdek'],
            'recipient_name' => $fields['surname'] . ' ' . $fields['name'],
            'recipient_phone' => $fields['phone'],
            'weight' => 1000,
            'items' => [
                [
                    'name' => 'Товар из заказа #' . $orderId,
                    'ware_key' => 'BX-' . $orderId,
                    'amount' => 1,
                    'cost' => $basket->getPrice(),
                    'weight' => 1200,
                    'payment' => [
                        'value' => 0,
                    ],
                ]
            ]
        ];

        if (!empty($fields['pvz_code_cdek'])) {
            $cdekOrderData['pvz_code'] = $fields['pvz_code_cdek'];
        } else {
            $cdekOrderData['to_location'] = [
                'city' => $fields['city_cdek'],
                'address' => $fields['address_cdek'],
                'postal_code' => $fields['postal_code_cdek'],
            ];
        }

        $cdekResult = createCdekOrder($cdekOrderData);
        $cdekResultInfo = getCdekInfo($cdekResult['entity']['uuid']);


        if (!empty($cdekResult['entity']['uuid'])) {
            $propertyCollection = $order->getPropertyCollection();

            if ($cdekProp = $propertyCollection->getItemByOrderPropertyCode('CDEK_UUID')) {
                $cdekProp->setValue($cdekResult['entity']['uuid']);
            }
            if ($cdekNumberProp = $propertyCollection->getItemByOrderPropertyCode('CDEK_NUMBER')) {
                $cdekNumberProp->setValue($cdekResultInfo['entity']['number']);
            }
        }
    }

    $connection = Application::getConnection();
    $connection->startTransaction();
    try {
        $saveResult = $order->save();
        if (!$saveResult->isSuccess() || !$order->getId()) {
            throw new RuntimeException('ORDER_SAVE_ERROR');
        }
    } catch (Throwable $exception) {
        $connection->rollbackTransaction();
        throw $exception;
    }
    $connection->commitTransaction();

    return (int)$order->getId();
}
