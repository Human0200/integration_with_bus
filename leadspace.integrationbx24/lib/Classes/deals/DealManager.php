<?

namespace IntegrationBx24\Classes\Deals;

use Bitrix\Crm\Integration\AI\Enum\GlobalSetting;
use Bitrix\Main\Config\Option;
use IntegrationBx24\Classes\Contacts\FindContact;
use IntegrationBx24\Classes\SendBitrixApi;
use IntegrationBx24\GlobalSettings;
use IntegrationBx24\Classes\Company\CompanyManager;
use Bitrix\Main\Loader;

class DealManager
{

    private static $orderIdField = 'UF_CRM_ID_ORDER_IN_BUS';
    private static $moduleId;


    public static function createDeal($domain, $orderData)
    {
        self::CheckSettings();

        $existingDealId = self::findDealIdByOrderId($domain, $orderData['order_id']);
        if ($existingDealId) {
            return ['result' => $existingDealId];
        }
        $orderData['properties']['USER_ID'] = $orderData['user_id'];
        if (isset($orderData['properties']['COMPANY'])) {
            $companyid = CompanyManager::findOrCreateCompany($domain, $orderData);
        }
        $orderData['properties']['COMPANY_ID'] = $companyid;

        $contactId = FindContact::findOrCreateContact($domain, $orderData);

        $categoryId = Option::get(self::$moduleId, 'funnel', null);

        $stagesMapping = json_decode(Option::get(self::$moduleId, 'stages_mapping', '{}'), true);
        $stageId = isset($orderData['status']) ? array_search($orderData['status'], $stagesMapping) : null;


        $titleDeal = Option::get(self::$moduleId, 'titledeal', 'Заказ из интернет-магазина');
        $mappedFields = json_decode(Option::get(self::$moduleId, 'fields_mapping', '{}'), true);
        $bitrixDealsFields = $mappedFields['bitrix_deals_fields'];

        foreach ($bitrixDealsFields as $bitrixField => $orderField) {
            // Проверяем наличие поля в orderData
            if (isset($orderData[$orderField])) {
                $fields[$bitrixField] = $orderData[$orderField];
            }
            // Если поля нет в корне orderData, проверяем в properties
            elseif (isset($orderData['properties'][$orderField])) {
                $fields[$bitrixField] = $orderData['properties'][$orderField];
            }
            elseif (isset($orderData['order_fields'][$orderField])) {
                $fields[$bitrixField] = $orderData['order_fields'][$orderField];
            }
        }
        if (!empty($fields)) {
            if ($stageId) {
                $fields += [
                    'STAGE_ID' => $stageId
                ];
            }
            $fields += [
                'TITLE' => $titleDeal,
                'IS_MANUAL_OPPORTUNITY' => 'Y',
                'CURRENCY_ID' => $orderData['currency'],
                'OPPORTUNITY' => $orderData['price'],
                'CATEGORY_ID' => $categoryId || null,
                self::$orderIdField => $orderData['order_id'],
            ];
        }else {
            $fields = [
                'TITLE' => $titleDeal,
                'IS_MANUAL_OPPORTUNITY' => 'Y',
                'CURRENCY_ID' => $orderData['currency'],
                'OPPORTUNITY' => $orderData['price'],
                'CATEGORY_ID' => $categoryId || null,
                self::$orderIdField => $orderData['order_id'],
            ];
        }

        if ($contactId) {
            $fields['CONTACT_ID'] = $contactId;
        }

        $createResult = SendBitrixApi::call('crm.deal.add', [
            'fields' => $fields
        ], $domain);

        if (empty($createResult['result'])) {
            throw new \Exception('Не удалось создать сделку: ' . json_encode($createResult));
        }

        $dealId = $createResult['result'];

        // 3. Добавляем товары через productrows.set
        if (!empty($orderData['items'])) {
            self::setDealProducts($domain, $dealId, $orderData['items']);
        }

        return $createResult;
    }


    public static function setDealProducts($domain, $dealId, $items)
    {
        self::CheckSettings();

        $logData = [
            'timestamp' => date('Y-m-d H:i:s'),
            'deal_id' => $dealId,
            'domain' => $domain,
            'items_count' => count($items),
            'items_sample' => array_slice($items, 0, 3)
        ];

        try {
            $rows = array_map(function ($item) {
                return [
                    'PRODUCT_NAME' => $item['name'],
                    'PRICE' => (float) $item['price'],
                    'QUANTITY' => (float) $item['quantity'],
                    'MEASURE_CODE' => $item['measure_code'] ?? 796,
                    'TAX_RATE' => $item['vat_rate'] ?? 0,
                    'TAX_INCLUDED' => isset($item['vat_included']) ? 'Y' : 'N',
                    'DISCOUNT_TYPE_ID' => 2,
                    'DISCOUNT_RATE' => $item['discount_percent'] ?? 0
                ];
            }, $items);

            $request = [
                'id' => $dealId['result'],
                'rows' => $rows
            ];
            $logData['dealId'] = $dealId;
            $logData['request'] = $request;
            $response = SendBitrixApi::call('crm.deal.productrows.set', $request, $domain);
            $logData['response'] = $response;

            return $response;
        } catch (\Exception $e) {
            $logData['error'] = $e->getMessage();
            file_put_contents(
                __DIR__ . '/deal_products_errors.txt',
                json_encode($logData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL,
                FILE_APPEND
            );
            throw $e;
        }
    }
    public static function findDealIdByOrderId($domain, $orderId)
    {
        self::CheckSettings();

        $logData = [
            'timestamp' => date('Y-m-d H:i:s'),
            'method' => 'crm.deal.list',
            'domain' => $domain,
            'orderId' => $orderId,
            'filter_field' => self::$orderIdField
        ];

        try {
            $result = SendBitrixApi::call('crm.deal.list', [
                'filter' => [self::$orderIdField => $orderId],
                'select' => ['ID'],
                'order' => ['ID' => 'DESC'],
                'limit' => 1
            ], $domain);

            $dealId = false;
            if (!empty($result['result']['result'])) {
                $dealId = $result['result']['result'][0]['ID'];
            }

            $logData['result'] = $result;
            $logData['found_deal_id'] = $dealId;

            return $dealId;
        } catch (\Exception $e) {
            $logData['error'] = $e->getMessage();
            file_put_contents(
                __DIR__ . '/../../deal_search_errors.txt',
                json_encode($logData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL,
                FILE_APPEND
            );
            return false;
        }
    }
public static function updateDeal($domain, $dealId, $orderData)
{
    self::CheckSettings();

    try {
        // Получаем маппинг статусов
        $stagesMappingRaw = json_decode(Option::get(self::$moduleId, 'stages_mapping', '{}'), true);
        
        $stagesMapping = [];
        foreach ($stagesMappingRaw as $item) {
            if (is_array($item)) {
                $stagesMapping = array_merge($stagesMapping, $item);
            }
        }
        
        // Ищем соответствующую стадию сделки для статуса заказа
        $stageId = null;
        if (isset($orderData['status'])) {
            $stageId = array_search($orderData['status'], $stagesMapping);
        }
        
        if (!$stageId) {
            return ['error' => 'No stage mapping found for order status: ' . ($orderData['status'] ?? 'null')];
        }

        // Получаем текущие данные сделки для сравнения
        $currentDeal = SendBitrixApi::call('crm.deal.get', [
            'id' => $dealId
        ], $domain);
        
        $currentStageId = $currentDeal['result']['STAGE_ID'] ?? null;

        // Проверяем, нужно ли обновление
        if ($currentStageId === $stageId) {
            return ['success' => true, 'no_changes' => true, 'message' => 'Stage already matches'];
        }

        // Обновляем сделку
        $updateFields = ['STAGE_ID' => $stageId];
        
        // Добавляем дополнительные поля если они есть в маппинге
        $mappedFields = json_decode(Option::get(self::$moduleId, 'fields_mapping', '{}'), true);
        $bitrixDealsFields = $mappedFields['bitrix_deals_fields'] ?? [];
        
        foreach ($bitrixDealsFields as $bitrixField => $orderField) {
            if (isset($orderData[$orderField])) {
                $updateFields[$bitrixField] = $orderData[$orderField];
            } elseif (isset($orderData['properties'][$orderField])) {
                $updateFields[$bitrixField] = $orderData['properties'][$orderField];
            } elseif (isset($orderData['order_fields'][$orderField])) {
                $updateFields[$bitrixField] = $orderData['order_fields'][$orderField];
            }
        }
        
        $result = SendBitrixApi::call('crm.deal.update', [
            'id' => $dealId,
            'fields' => $updateFields
        ], $domain);

        return $result;
        
    } catch (\Exception $e) {
        throw $e;
    }
}
    public static function GetListDeals()
    {
        self::CheckSettings();

        $domain = Option::get(self::$moduleId, 'portal_domain');
        $bitrixStatuses = json_decode(Option::get(self::$moduleId, 'stages_mapping', ''), true);


        $bitrixStatusesKeys = [];
        foreach ($bitrixStatuses as $statusItem) {
            if (is_array($statusItem)) {
                $bitrixStatusesKeys = array_merge($bitrixStatusesKeys, array_keys($statusItem));
            }
        }

        //SendBitrixApi::FileLog($bitrixStatusesKeys, 'bitrix_statuses_keys');
        $funnelId = Option::get(self::$moduleId, 'funnel');

        return SendBitrixApi::call('crm.deal.list', [
            'SELECT' => ['TITLE', 'STAGE_ID', 'ID', self::$orderIdField, "CATEGORY_ID"],
            'FILTER' => ['>' . self::$orderIdField => 0, "STAGE_ID" => $bitrixStatusesKeys, "CATEGORY_ID" => $funnelId]
        ], $domain);
    }

    private static function CheckSettings()
    {
        if (!Loader::includeModule('leadspace.integrationbx24')) {
            throw new \Exception("Модуль " . self::$moduleId . " не подключён!");
        }
        self::$moduleId = GlobalSettings::getId();
    }
}
