<?php

namespace IntegrationBx24\Handlers;

use IntegrationBx24\Classes\Deals\DealManager;
use Bitrix\Main\Config\Option;
use Bitrix\Sale\Order;
use Bitrix\Main\Event;

class OrderHandler
{
    private static $processedOrders = [];
    private static $lockFile;

    private static function logOrderChange($changeData)
    {
        $logEntry = [
            'id' => uniqid('change_', true),
            'timestamp' => date('Y-m-d H:i:s'),
            'unix_timestamp' => time(),
            'order_id' => $changeData['order_id'],
            'order_number' => $changeData['order_number'] ?? null,
            'old_status' => $changeData['old_status'],
            'new_status' => $changeData['new_status'],
            'deal_id' => $changeData['deal_id'],
            'deal_title' => $changeData['deal_title'] ?? null,
            'deal_stage' => $changeData['deal_stage'],
            'order_amount' => $changeData['order_amount'] ?? null,
            'order_currency' => $changeData['order_currency'] ?? null,
            'user_id' => $changeData['user_id'] ?? null,
            'success' => $changeData['success'],
            'error_message' => $changeData['error_message'] ?? null,
            'processing_time_ms' => $changeData['processing_time_ms'] ?? 0,
            'change_type' => $changeData['change_type'], // 'updated', 'error' 
            'from' => '1c_bus',
        ];

        $logFile = __DIR__ . '/../../journal/order_status_changes.json';

        $logDir = dirname($logFile);
        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }

        $existingLogs = [];
        if (file_exists($logFile)) {
            $content = file_get_contents($logFile);
            if (!empty($content)) {
                $existingLogs = json_decode($content, true) ?: [];
            }
        }

        $existingLogs[] = $logEntry;

        // Оставляем только последние 5000 записей
        if (count($existingLogs) > 5000) {
            $existingLogs = array_slice($existingLogs, -5000);
        }

        file_put_contents($logFile, json_encode($existingLogs, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return $logEntry;
    }

    private static function logOrderCreation($orderData)
    {
        $logEntry = [
            'id' => uniqid('order_created_', true),
            'timestamp' => date('Y-m-d H:i:s'),
            'unix_timestamp' => time(),
            'order_id' => $orderData['order_id'],
            'order_number' => $orderData['order_number'] ?? null,
            'old_status' => null, // при создании старого статуса нет
            'new_status' => $orderData['order_status'],
            'deal_id' => $orderData['deal_id'] ?? null,
            'deal_title' => $orderData['deal_title'] ?? null,
            'deal_stage' => null, // при создании заказа сделки может еще не быть
            'order_amount' => $orderData['order_amount'] ?? null,
            'order_currency' => $orderData['order_currency'] ?? null,
            'user_id' => $orderData['user_id'] ?? null,
            'success' => $orderData['success'],
            'error_message' => $orderData['error_message'] ?? null,
            'processing_time_ms' => $orderData['processing_time_ms'] ?? 0,
            'change_type' => 'order_created' // отличаем от изменений статуса
        ];

        $logFile = __DIR__ . '/../../journal/order_status_changes.json';

        $logDir = dirname($logFile);
        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }

        $existingLogs = [];
        if (file_exists($logFile)) {
            $content = file_get_contents($logFile);
            if (!empty($content)) {
                $existingLogs = json_decode($content, true) ?: [];
            }
        }

        $existingLogs[] = $logEntry;

        // Оставляем только последние 5000 записей
        if (count($existingLogs) > 5000) {
            $existingLogs = array_slice($existingLogs, -5000);
        }

        file_put_contents($logFile, json_encode($existingLogs, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return $logEntry;
    }

    public static function onOrderCreateOrUpdate($event)
    {
        $startTime = microtime(true);

        try {
            if (!\Bitrix\Main\Loader::includeModule('sale')) {
                return;
            }

            $order = ($event instanceof Order) ? $event : $event->getParameter("ENTITY");
            $isNew = ($event instanceof Order) ? true : $event->getParameter("IS_NEW");

            if (!($order instanceof Order)) {
                return;
            }

            $orderId = $order->getId();
            if (!$orderId) {
                return;
            }

            // Получаем данные о событии
            $oldValues = $event->getParameter("VALUES");
            $isStatusChanged = isset($oldValues['STATUS_ID']) &&
                $oldValues['STATUS_ID'] != $order->getField('STATUS_ID');

            // Логируем создание заказов или изменение статуса
            if (!$isNew && !$isStatusChanged) {
                return; // Пропускаем если это не новый заказ и статус не изменился
            }

            // Блокировка
            self::$lockFile = __DIR__ . '/../../lockorders/lock_order_' . $orderId . '.lock';

            // Проверяем/создаем директорию для блокировок
            $lockDir = dirname(self::$lockFile);
            if (!is_dir($lockDir)) {
                if (!mkdir($lockDir, 0755, true)) {
                    // Если не удалось создать директорию, логируем и выходим
                    self::logError(new \RuntimeException('Failed to create lock directory: ' . $lockDir), [
                        'order_id' => $orderId,
                        'lock_dir' => $lockDir
                    ]);
                    return;
                }
            }

            $lockHandle = fopen(self::$lockFile, 'w+');
            if ($lockHandle === false) {
                // Если не удалось создать файл блокировки, логируем и выходим
                self::logError(new \RuntimeException('Failed to create lock file: ' . self::$lockFile), [
                    'order_id' => $orderId,
                    'lock_file' => self::$lockFile
                ]);
                return;
            }

            if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
                fclose($lockHandle);
                return;
            }

            // Проверка по статическому массиву
            $orderKey = $orderId . '_' . ($isNew ? 'new' : 'update');
            if (isset(self::$processedOrders[$orderKey])) {
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
                return;
            }
            self::$processedOrders[$orderKey] = true;

            $portalDomain = Option::get('leadspace.integrationbx24', 'portal_domain');
            if (empty($portalDomain)) {
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
                return;
            }

            $orderLogData = [
                'order_id' => $orderId,
                'order_number' => $order->getField('ACCOUNT_NUMBER'),
                'order_status' => $order->getField('STATUS_ID'),
                'order_amount' => $order->getPrice(),
                'order_currency' => $order->getCurrency(),
                'user_id' => $order->getUserId(),
                'processing_time_ms' => 0
            ];

            try {
                $orderData = self::prepareOrderData($order);
                if (empty($orderData) || !is_array($orderData)) {
                    throw new \RuntimeException('Empty or invalid order data');
                }

                if ($isNew) {
                    // Создаем новую сделку
                    $dealData = is_array($orderData) ? $orderData : [];
                    $newDealId = DealManager::createDeal($portalDomain, $dealData);

                    $orderLogData['deal_id'] = $newDealId['result']['result'] ?? null;
                    $orderLogData['deal_title'] = 'Заказ #' . $orderLogData['order_number'];
                    $orderLogData['success'] = true;
                    $orderLogData['processing_time_ms'] = round((microtime(true) - $startTime) * 1000, 2);

                    self::logOrderCreation($orderLogData);
                } else {
                    // Обновляем существующую сделку при изменении статуса
                    $dealId = DealManager::findDealIdByOrderId($portalDomain, $orderId);

                    // Логируем поиск сделки
                    $searchLogData = [
                        'action' => 'search_deal',
                        'order_id' => $orderId,
                        'portal_domain' => $portalDomain,
                        'found_deal_id' => $dealId,
                        'timestamp' => date('Y-m-d H:i:s')
                    ];

                    if ($dealId) {
                        // Получаем маппинг статусов для логирования
                        $stagesMappingRaw = json_decode(Option::get('leadspace.integrationbx24', 'stages_mapping', '{}'), true);
                        $stagesMapping = [];
                        foreach ($stagesMappingRaw as $item) {
                            if (is_array($item)) {
                                $stagesMapping = array_merge($stagesMapping, $item);
                            }
                        }

                        $newDealStage = array_search($orderData['status'], $stagesMapping);

                        $updateLogData = [
                            'action' => 'update_deal',
                            'deal_id' => $dealId,
                            'order_status' => $orderData['status'],
                            'mapped_deal_stage' => $newDealStage,
                            'stages_mapping' => $stagesMapping,
                            'timestamp' => date('Y-m-d H:i:s')
                        ];

                        $updateResult = DealManager::updateDeal($portalDomain, $dealId, $orderData);
                        $updateLogData['update_result'] = $updateResult;

                        // Логируем обновление статуса
                        $statusChangeData = [
                            'order_id' => $orderId,
                            'order_number' => $orderLogData['order_number'],
                            'old_status' => $oldValues['STATUS_ID'],
                            'new_status' => $orderLogData['order_status'],
                            'deal_id' => $dealId,
                            'deal_title' => 'Заказ #' . $orderLogData['order_number'],
                            'deal_stage' => $newDealStage,
                            'order_amount' => $orderLogData['order_amount'],
                            'order_currency' => $orderLogData['order_currency'],
                            'user_id' => $orderLogData['user_id'],
                            'success' => !empty($updateResult) && !isset($updateResult['error']),
                            'change_type' => 'updated',
                            'processing_time_ms' => round((microtime(true) - $startTime) * 1000, 2)
                        ];

                        self::logOrderChange($statusChangeData);
                    } else {
                        // Сделка не найдена
                        file_put_contents(
                            $_SERVER['DOCUMENT_ROOT'] . '/local/logs/deal_update_debug.json',
                            json_encode([$searchLogData], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL,
                            FILE_APPEND
                        );

                        $statusChangeData = [
                            'order_id' => $orderId,
                            'order_number' => $orderLogData['order_number'],
                            'old_status' => $oldValues['STATUS_ID'],
                            'new_status' => $orderLogData['order_status'],
                            'deal_id' => null,
                            'deal_title' => null,
                            'deal_stage' => null,
                            'order_amount' => $orderLogData['order_amount'],
                            'order_currency' => $orderLogData['order_currency'],
                            'user_id' => $orderLogData['user_id'],
                            'success' => false,
                            'error_message' => 'Deal not found for order ID: ' . $orderId,
                            'change_type' => 'error',
                            'processing_time_ms' => round((microtime(true) - $startTime) * 1000, 2)
                        ];

                        self::logOrderChange($statusChangeData);
                    }
                }
            } catch (\Throwable $e) {
                if ($isNew) {
                    $orderLogData['success'] = false;
                    $orderLogData['error_message'] = 'Deal creation failed: ' . $e->getMessage();
                    $orderLogData['processing_time_ms'] = round((microtime(true) - $startTime) * 1000, 2);

                    self::logOrderCreation($orderLogData);
                } else {
                    // Логируем ошибку обновления статуса
                    $statusChangeData = [
                        'order_id' => $orderId,
                        'order_number' => $orderLogData['order_number'],
                        'old_status' => $oldValues['STATUS_ID'],
                        'new_status' => $orderLogData['order_status'],
                        'deal_id' => null,
                        'deal_title' => null,
                        'deal_stage' => null,
                        'order_amount' => $orderLogData['order_amount'],
                        'order_currency' => $orderLogData['order_currency'],
                        'user_id' => $orderLogData['user_id'],
                        'success' => false,
                        'error_message' => $e->getMessage(),
                        'change_type' => 'error',
                        'processing_time_ms' => round((microtime(true) - $startTime) * 1000, 2)
                    ];

                    self::logOrderChange($statusChangeData);
                }

                self::logError($e, [
                    'order_id' => $orderId,
                    'action' => $isNew ? 'create' : 'update',
                    'order_data' => $orderData ?? null
                ]);
            } finally {
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
                @unlink(self::$lockFile);
            }
        } catch (\Throwable $e) {
            self::logError($e);
            if (isset($lockHandle)) {
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
                @unlink(self::$lockFile);
            }
            return true;
        }

        return null;
    }

    private static function prepareOrderData(Order $order): array
    {
        try {
            // Получаем основные поля заказа
            $orderFields = $order->getFieldValues();

            // Получаем свойства заказа
            $properties = [];
            $propertyCollection = $order->getPropertyCollection();
            $propertyValues = $propertyCollection ? $propertyCollection->getArray() : [];

            foreach ($order->getPropertyCollection() as $property) {
                if ($property) {
                    $properties[$property->getField('CODE')] = $property->getValue();
                }
            }

            // Получаем данные о доставке
            $deliveryId = '';
            $deliveryName = '';
            $deliveryIdList = $order->getDeliveryIdList();
            if (!empty($deliveryIdList)) {
                $deliveryId = implode(', ', $deliveryIdList);
                $deliveryName = self::getDeliveryName($deliveryIdList);
            }

            // Получаем данные об оплате
            $paymentId = '';
            $paymentName = '';
            $paymentIdList = $order->getPaySystemIdList();
            if (!empty($paymentIdList)) {
                $paymentId = implode(', ', $paymentIdList);
                $paymentName = self::getPaymentName($paymentIdList);
            }

            // Получаем статус оплаты
            $paid = $order->isPaid() ? 'Y' : 'N';

            // Получаем адрес доставки из свойств заказа
            $address = '';
            if (isset($properties['ADDRESS'])) {
                $address = $properties['ADDRESS'];
            } elseif (isset($properties['STREET'])) {
                $addressParts = [];
                if (isset($properties['CITY'])) $addressParts[] = $properties['CITY'];
                if (isset($properties['STREET'])) $addressParts[] = $properties['STREET'];
                if (isset($properties['HOUSE'])) $addressParts[] = $properties['HOUSE'];
                if (isset($properties['FLAT'])) $addressParts[] = 'кв. ' . $properties['FLAT'];
                $address = implode(', ', $addressParts);
            }

            // Получаем товары в заказе
            $items = [];
            $basket = $order->getBasket();
            if ($basket) {
                foreach ($basket as $item) {
                    if ($item) {
                        $items[] = [
                            'name' => $item->getField('NAME'),
                            'price' => $item->getPrice(),
                            'quantity' => $item->getQuantity(),
                            'product_id' => $item->getProductId(),
                            'xml_id' => $item->getField('XML_ID'),
                            'measure_code' => $item->getField('MEASURE_CODE'),
                            'measure_name' => $item->getField('MEASURE_NAME'),
                            'vat_rate' => $item->getVatRate(),
                            'vat_included' => $item->isVatInPrice(),
                            'discount_percent' => $item->getDiscountPrice() > 0 ?
                                round(($item->getDiscountPrice() / $item->getBasePrice()) * 100, 2) : 0
                        ];
                    }
                }
            }

            // Получаем данные о доставках
            $shipments = [];
            $shipmentCollection = $order->getShipmentCollection();
            if ($shipmentCollection) {
                foreach ($shipmentCollection as $shipment) {
                    if ($shipment) {
                        $shipments[] = $shipment->getFieldValues();
                    }
                }
            }

            // Получаем данные об оплатах
            $payments = [];
            $paymentCollection = $order->getPaymentCollection();
            if ($paymentCollection) {
                foreach ($paymentCollection as $payment) {
                    if ($payment) {
                        $payments[] = $payment->getFieldValues();
                    }
                }
            }

            return [
                'order_id' => $order->getId(),
                'status' => $order->getField('STATUS_ID'),
                'price' => $order->getPrice(),
                'currency' => $order->getCurrency(),
                'delivery' => $deliveryId,
                'delivery_name' => $deliveryName,
                'payment' => $paymentId,
                'payment_name' => $paymentName,
                'paid' => $paid,
                'address' => $address,
                'items' => $items,
                'properties' => $properties,
                'property_collection' => $propertyValues,
                'user_id' => $order->getUserId(),
                'date_insert' => $order->getDateInsert() ? $order->getDateInsert()->toString() : '',
                'order_fields' => $orderFields,
                'shipments' => $shipments,
                'payments' => $payments,
            ];
        } catch (\Throwable $e) {
            self::logError($e, ['method' => 'prepareOrderData']);
            return [];
        }
    }

    private static function getDeliveryName(array $deliveryIds): string
    {
        if (!\Bitrix\Main\Loader::includeModule('sale')) {
            return '';
        }

        $names = [];
        foreach ($deliveryIds as $id) {
            try {
                if ($delivery = \Bitrix\Sale\Delivery\Services\Manager::getById($id)) {
                    $names[] = $delivery['NAME'];
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return implode(', ', $names);
    }

    private static function getPaymentName(array $paymentIds): string
    {
        if (!\Bitrix\Main\Loader::includeModule('sale')) {
            return '';
        }

        $names = [];
        foreach ($paymentIds as $id) {
            try {
                if ($payment = \Bitrix\Sale\PaySystem\Manager::getById($id)) {
                    $names[] = $payment['NAME'];
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return implode(', ', $names);
    }

    private static function logError(\Throwable $e, array $context = []): void
    {
        $logDir = __DIR__ . '/../../logs';
        if (!file_exists($logDir)) {
            mkdir($logDir, 0755, true);
        }

        file_put_contents(
            $logDir . '/order_errors.txt',
            sprintf(
                "[%s] Error: %s\nContext: %s\nTrace:\n%s\n\n",
                date('Y-m-d H:i:s'),
                $e->getMessage(),
                json_encode($context, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
                $e->getTraceAsString()
            ),
            FILE_APPEND
        );
    }
}
