<?php
namespace IntegrationBx24\Classes\Cron;

use Bitrix\Main\Loader;
use Bitrix\Main\Config\Option;
use Bitrix\Sign\Controllers\V1\Document\Send;
use IntegrationBx24\Classes\Deals\DealManager;
use IntegrationBx24\Classes\SendBitrixApi;
use IntegrationBx24\GlobalSettings;

class CronDealSync
{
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
        'change_type' => $changeData['change_type'],
        'from' => 'bitrix24',
    ];

    $logFile = __DIR__ . '/../../../journal/order_status_changes.json';
    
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

    // Проверяем на дублирование и заменяем записи из других источников на bitrix24
    $duplicateIndex = -1;
    $shouldReplace = false;
    
    foreach ($existingLogs as $index => $existingLog) {
        // Проверяем дублирование по ключевым полям (без учета источника)
        if ($existingLog['order_id'] == $logEntry['order_id'] &&
            $existingLog['old_status'] == $logEntry['old_status'] &&
            $existingLog['new_status'] == $logEntry['new_status'] &&
            $existingLog['change_type'] == $logEntry['change_type'] &&
            abs($existingLog['unix_timestamp'] - $logEntry['unix_timestamp']) < 5) { // в течение 5 секунд
            
            $duplicateIndex = $index;
            
            // Если текущая запись из bitrix24, а существующая из другого источника - заменяем
            if ($logEntry['from'] === 'bitrix24' && $existingLog['from'] !== 'bitrix24') {
                $shouldReplace = true;
            }
            // Если обе записи из одного источника - это дубликат, не добавляем
            elseif ($existingLog['from'] === $logEntry['from']) {
                return $logEntry; // Выходим без сохранения
            }
            
            break;
        }
    }
    
    if ($shouldReplace && $duplicateIndex >= 0) {
        // Заменяем существующую запись на запись из bitrix24
        $existingLogs[$duplicateIndex] = $logEntry;
    } elseif ($duplicateIndex === -1) {
        // Нет дубликатов - добавляем новую запись
        $existingLogs[] = $logEntry;
    }
    // Если duplicateIndex >= 0 но shouldReplace = false, то ничего не делаем (не добавляем дубликат)

    // Оставляем только последние 5000 записей
    if (count($existingLogs) > 5000) {
        $existingLogs = array_slice($existingLogs, -5000);
    }

    file_put_contents($logFile, json_encode($existingLogs, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    return $logEntry;
}

    public static function execute()
    {
        if (!Loader::includeModule('leadspace.integrationbx24')) {
            return __METHOD__ . '();';
        }

        $result = DealManager::GetListDeals();
        
        if (empty($result['result']['result'])) {
            return __METHOD__ . '();';
        }

        $stagesMappingRaw = json_decode(Option::get(GlobalSettings::getId(), 'stages_mapping', '{}'), true);
        
        $stagesMapping = [];
        foreach ($stagesMappingRaw as $item) {
            if (is_array($item)) {
                $stagesMapping = array_merge($stagesMapping, $item);
            }
        }

        $ordersToUpdate = [];

        foreach ($result['result']['result'] as $deal) {
            if (!empty($deal['UF_CRM_ID_ORDER_IN_BUS'])) {
                $orderId = $deal['UF_CRM_ID_ORDER_IN_BUS'];
                $stageId = $deal['STAGE_ID'];
                
                if (isset($stagesMapping[$stageId])) {
                    $ordersToUpdate[] = [
                        'order_id' => $orderId,
                        'status' => $stagesMapping[$stageId],
                        'deal_data' => $deal
                    ];
                }
            }
        }

        if (!empty($ordersToUpdate)) {
            self::updateOrdersInBus($ordersToUpdate);
        }

        return __METHOD__ . '();';
    }

    public static function updateOrdersInBus(array $ordersToUpdate)
    {
        if (!Loader::includeModule('sale')) {
            return [
                'total' => 0,
                'success' => 0,
                'errors' => 0,
                'details' => [],
                'message' => 'Module sale not installed'
            ];
        }

        $results = [];
        $successCount = 0;
        $errorCount = 0;

        foreach ($ordersToUpdate as $orderData) {
            $startTime = microtime(true);
            $orderId = $orderData['order_id'];
            $newStatus = $orderData['status'];
            $dealData = $orderData['deal_data'];
            
            try {
                $order = \Bitrix\Sale\Order::load($orderId);
                if (!$order) {
                    throw new \Exception("Order not found");
                }

                $oldStatus = $order->getField('STATUS_ID');
                $orderNumber = $order->getField('ACCOUNT_NUMBER');
                $orderAmount = $order->getPrice();
                $orderCurrency = $order->getCurrency();
                $orderUserId = $order->getUserId();

                $changeData = [
                    'order_id' => $orderId,
                    'order_number' => $orderNumber,
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus,
                    'deal_id' => $dealData['ID'] ?? null,
                    'deal_title' => $dealData['TITLE'] ?? null,
                    'deal_stage' => $dealData['STAGE_ID'] ?? null,
                    'order_amount' => $orderAmount,
                    'order_currency' => $orderCurrency,
                    'user_id' => $orderUserId,
                    'processing_time_ms' => 0
                ];

                // Проверяем, нужно ли обновление
                if ($oldStatus === $newStatus) {
                    // НЕ логируем если изменений нет
                    $results[] = [
                        'order_id' => $orderId,
                        'status' => $newStatus,
                        'success' => true,
                        'message' => 'No changes needed - status already up to date',
                        'old_status' => $oldStatus
                    ];
                    $successCount++;
                    continue;
                }

                $order->setField('STATUS_ID', $newStatus);
                $saveResult = $order->save();

                if (!$saveResult->isSuccess()) {
                    throw new \Exception(implode(", ", $saveResult->getErrorMessages()));
                }

                // Успешное обновление
                $changeData['success'] = true;
                $changeData['change_type'] = 'updated';
                $changeData['processing_time_ms'] = round((microtime(true) - $startTime) * 1000, 2);
                
                self::logOrderChange($changeData);

                $results[] = [
                    'order_id' => $orderId,
                    'status' => $newStatus,
                    'success' => true,
                    'message' => 'Status updated successfully',
                    'old_status' => $oldStatus
                ];
                $successCount++;
                
            } catch (\Exception $e) {
                // Ошибка обновления
                $changeData = [
                    'order_id' => $orderId,
                    'order_number' => $orderNumber ?? null,
                    'old_status' => $oldStatus ?? null,
                    'new_status' => $newStatus,
                    'deal_id' => $dealData['ID'] ?? null,
                    'deal_title' => $dealData['TITLE'] ?? null,
                    'deal_stage' => $dealData['STAGE_ID'] ?? null,
                    'order_amount' => $orderAmount ?? null,
                    'order_currency' => $orderCurrency ?? null,
                    'user_id' => $orderUserId ?? null,
                    'success' => false,
                    'error_message' => $e->getMessage(),
                    'change_type' => 'error',
                    'processing_time_ms' => round((microtime(true) - $startTime) * 1000, 2)
                ];
                
                self::logOrderChange($changeData);

                $results[] = [
                    'order_id' => $orderId,
                    'status' => $newStatus,
                    'success' => false,
                    'message' => $e->getMessage()
                ];
                $errorCount++;
            }
        }

        return [
            'total' => count($ordersToUpdate),
            'success' => $successCount,
            'errors' => $errorCount,
            'details' => $results
        ];
    }

    // Методы для работы с логами для отображения в таблице на сайте
    public static function getChangesForTable($limit = 100, $orderId = null, $dateFrom = null, $dateTo = null)
    {
        $logFile = __DIR__ . '/../../../journal/order_status_changes.json';
        
        if (!file_exists($logFile)) {
            return [];
        }

        $content = file_get_contents($logFile);
        if (empty($content)) {
            return [];
        }

        $logs = json_decode($content, true) ?: [];
        
        // Фильтрация
        $filteredLogs = array_filter($logs, function($log) use ($orderId, $dateFrom, $dateTo) {
            // Фильтр по заказу
            if ($orderId && $log['order_id'] != $orderId) {
                return false;
            }
            
            // Фильтр по дате
            if ($dateFrom && strtotime($log['timestamp']) < strtotime($dateFrom)) {
                return false;
            }
            
            if ($dateTo && strtotime($log['timestamp']) > strtotime($dateTo . ' 23:59:59')) {
                return false;
            }
            
            return true;
        });
        
        // Сортируем по времени (новые сверху)
        usort($filteredLogs, function($a, $b) {
            return $b['unix_timestamp'] - $a['unix_timestamp'];
        });
        
        // Возвращаем последние записи
        return array_slice($filteredLogs, 0, $limit);
    }

    public static function getStatistics($days = 7)
    {
        $logs = self::getChangesForTable(10000);
        $cutoffTime = time() - ($days * 24 * 60 * 60);
        
        $recentLogs = array_filter($logs, function($log) use ($cutoffTime) {
            return $log['unix_timestamp'] >= $cutoffTime;
        });
        
        $stats = [
            'total_operations' => count($recentLogs),
            'successful_updates' => 0,
            'no_changes_needed' => 0,
            'errors' => 0,
            'unique_orders' => [],
            'unique_deals' => [],
            'avg_processing_time' => 0,
            'status_changes' => []
        ];
        
        $totalProcessingTime = 0;
        
        foreach ($recentLogs as $log) {
            $stats['unique_orders'][$log['order_id']] = true;
            $stats['unique_deals'][$log['deal_id']] = true;
            $totalProcessingTime += $log['processing_time_ms'];
            
            switch ($log['change_type']) {
                case 'updated':
                    $stats['successful_updates']++;
                    $changeKey = $log['old_status'] . ' → ' . $log['new_status'];
                    $stats['status_changes'][$changeKey] = ($stats['status_changes'][$changeKey] ?? 0) + 1;
                    break;
                case 'no_change':
                    $stats['no_changes_needed']++;
                    break;
                case 'error':
                    $stats['errors']++;
                    break;
            }
        }
        
        $stats['unique_orders_count'] = count($stats['unique_orders']);
        $stats['unique_deals_count'] = count($stats['unique_deals']);
        $stats['avg_processing_time'] = count($recentLogs) > 0 ? round($totalProcessingTime / count($recentLogs), 2) : 0;
        
        unset($stats['unique_orders'], $stats['unique_deals']);
        
        return $stats;
    }

    public static function clearOldLogs($daysToKeep = 30)
    {
        $logFile = __DIR__ . '/../../../journal/order_status_changes.json';
        
        if (!file_exists($logFile)) {
            return;
        }

        $content = file_get_contents($logFile);
        if (empty($content)) {
            return;
        }

        $logs = json_decode($content, true) ?: [];
        $cutoffTime = time() - ($daysToKeep * 24 * 60 * 60);
        
        $filteredLogs = array_filter($logs, function($log) use ($cutoffTime) {
            return $log['unix_timestamp'] > $cutoffTime;
        });

        file_put_contents($logFile, json_encode(array_values($filteredLogs), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        
        return [
            'removed' => count($logs) - count($filteredLogs),
            'remaining' => count($filteredLogs)
        ];
    }
}