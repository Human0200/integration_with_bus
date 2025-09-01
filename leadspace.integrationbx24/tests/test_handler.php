<?php
require_once($_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/main/include/prolog_admin_before.php');


use Bitrix\Main\Loader;
use Bitrix\Sale\Order;
use IntegrationBx24\Handlers\OrderHandler;

// Подключаем модуль
if (!Loader::includeModule('leadspace.integrationbx24')) {
    die('Модуль leadspace.integrationbx24 не установлен!');
}
// $loader = new \Bitrix\Main\Loader();
// $reflection = new \ReflectionClass($loader);
// $property = $reflection->getProperty('autoLoadClasses');
// $property->setAccessible(true);
// $classes = $property->getValue($loader);

// echo '<pre>'; print_r($classes); echo '</pre>';

// 1. Проверяем, что класс существует
if (!class_exists(OrderHandler::class)) {
    die('Ошибка: Класс OrderHandler не найден! Проверьте автозагрузку.');
}

// 2. Создаем тестовый заказ (имитация события)
Loader::includeModule('sale');
$order = Order::create('ru');
$order->setPersonTypeId(1); // ID типа плательщика
$order->setField('USER_ID', 1); // ID пользователя

// Добавляем товар в корзину
$basket = \Bitrix\Sale\Basket::create('ru');
$item = $basket->createItem('catalog', 1); // ID товара
$item->setFields([
    'QUANTITY' => 2,
    'CURRENCY' => 'RUB',
    'LID' => 's1',
    'PRICE' => 1000,
    'NAME' => 'Тестовый товар'
]);
$order->setBasket($basket);

// 3. Создаем тестовое событие
$event = new \Bitrix\Main\Event(
    'sale',
    'OnSaleOrderSaved',
    ['ENTITY' => $order, 'VALUES' => null, 'IS_NEW' => true]
);

// 4. Вызываем обработчик напрямую
echo "<h3>Тестирование OrderHandler</h3>";
echo "<pre>";
try {
    OrderHandler::onOrderCreateOrUpdate($event);
    echo "Обработчик выполнен успешно!\n";
    
    // Проверяем логи
    $logFile = __DIR__.'/logs/order_handler.log';
    if (file_exists($logFile)) {
        echo "\nСодержимое лога:\n";
        echo file_get_contents($logFile);
    } else {
        echo "\nЛог-файл не создан! Проверьте права на запись.\n";
    }
} catch (Exception $e) {
    echo "Ошибка в обработчике: ".$e->getMessage()."\n";
    echo $e->getTraceAsString();
}
echo "</pre>";

require_once($_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/main/include/epilog_admin_after.php');