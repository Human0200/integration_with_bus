<?php

namespace IntegrationBx24\Classes\Company;

use IntegrationBx24\Classes\SendBitrixApi;
use Bitrix\Main\Config\Option;
use IntegrationBx24\GlobalSettings;
use Bitrix\Main\Loader;
use Bitrix\Sign\Controllers\V1\Document\Send;

class CompanyManager
{
    private const BUS_ID_FIELD = 'UF_CRM_ID_ORDER_IN_BUS';
    private static $moduleId;

    public static function findOrCreateCompany($domain, $properties)
    {
        self::CheckSettings();

        // SendBitrixApi::FileLog($properties, 'create_company_properties');
        $phone = $properties['PHONE'] ?? null;
        $email = $properties['EMAIL'] ?? null;
        $userId = $properties['USER_ID'] ?? null;

        if (!$phone && !$email) {
            return null;
        }

        // Ищем компанию по телефону или email
        $companyId = null;

        if ($phone) {
            $companyId = self::findCompanyByPhone($domain, $phone);
        }

        if (!$companyId && $email) {
            $companyId = self::findCompanyByEmail($domain, $email);
        }

        // Если компания не найдена - создаем новую
        if (!$companyId) {

            $mappedFields = json_decode(Option::get(self::$moduleId, 'fields_mapping', '{}'), true);

            if (!empty($mappedFields['bitrix_company_fields'])) {
                $bitrixCompanyFields = $mappedFields['bitrix_company_fields'];
                // SendBitrixApi::FileLog($bitrixCompanyFields, 'create_company_bitrix_company_fields');
                foreach ($bitrixCompanyFields as $bitrixField => $orderField) {
                    if (isset($properties[$orderField])) {
                        $companyFields[$bitrixField] = $properties[$orderField];

                    } elseif (isset($properties['properties'][$orderField])) {
                        $companyFields[$bitrixField] = $properties['properties'][$orderField];

                    } elseif (isset($properties['order_fields'][$orderField])) {
                        $companyFields[$bitrixField] = $properties['order_fields'][$orderField];
                    }
                }
                if ($companyFields['TITLE'] ?? null == null) {
                    $companyFields['TITLE'] = $properties['COMPANY'] ?? 'Компания из интернет-магазина';
                }

                $companyFields += [
                    self::BUS_ID_FIELD => $userId,
                ];
                // SendBitrixApi::FileLog($companyFields, 'create_company_mapped_fields');
            } else {
                $companyFields = [
                    'TITLE' => $properties['COMPANY'] ?? 'Компания из интернет-магазина',
                    'NAME' => $properties['COMPANY'] ?? 'Компания из интернет-магазина',
                    'PHONE' => [['VALUE' => $phone, 'VALUE_TYPE' => 'WORK']],
                    'EMAIL' => [['VALUE' => $email, 'VALUE_TYPE' => 'WORK']],
                    self::BUS_ID_FIELD => $userId,
                ];
            }

            if ($phone) {
                $companyFields['PHONE'] = [['VALUE' => $phone, 'VALUE_TYPE' => 'WORK']];
            }

            if ($email) {
                $companyFields['EMAIL'] = [['VALUE' => $email, 'VALUE_TYPE' => 'WORK']];
            }
            // SendBitrixApi::FileLog($companyFields, 'company_mapped_fields');
            $createResult = SendBitrixApi::call('crm.company.add', [
                'fields' => $companyFields
            ], $domain);

            if (!empty($createResult['result'])) {
                $companyId = $createResult['result']['result'];
            }
            //self::requisitesAdd($domain, $properties, $companyId);
        }


        if ($companyId && $userId) {
            self::updateCompanyField($domain, $companyId, self::BUS_ID_FIELD, $userId);
        }

        return $companyId;
    }

    private static function updateCompanyField($domain, $companyId, $fieldName, $fieldValue)
    {
        self::CheckSettings();

        $updateResult = SendBitrixApi::call('crm.company.update', [
            'id' => $companyId,
            'fields' => [
                $fieldName => $fieldValue
            ]
        ], $domain);

        return $updateResult;
    }

    private static function findCompanyByPhone($domain, $phone)
    {
        self::CheckSettings();
        // SendBitrixApi::FileLog($phone, 'find_company_by_phone');
        $formattedPhone = preg_replace('/\D/', '', $phone);

        // Поиск по приведенному номеру
        $result = SendBitrixApi::call('crm.company.list', [
            'filter' => ['PHONE' => $formattedPhone],
            'select' => ['ID', 'PHONE'],
            'order' => ['ID' => 'DESC'],
        ], $domain);

        if (!empty($result['result']['result'])) {
            foreach ($result['result']['result'] as $company) {
                if (!empty($company['PHONE'])) {
                    foreach ($company['PHONE'] as $phoneData) {
                        if (preg_replace('/\D/', '', $phoneData['VALUE']) == $formattedPhone) {
                            return $company['ID'];
                        }
                    }
                }
            }

            return $result['result']['result'][0]['ID'];
        }

        return null;
    }

    private static function findCompanyByEmail($domain, $email)
    {
        self::CheckSettings();

        $result = SendBitrixApi::call('crm.company.list', [
            'filter' => ['EMAIL' => $email],
            'select' => ['ID', 'EMAIL'],
            'order' => ['ID' => 'DESC'],
            'limit' => 1
        ], $domain);

        if (!empty($result['result'])) {
            foreach ($result['result'] as $company) {
                if (!empty($company['EMAIL'])) {
                    foreach ($company['EMAIL'] as $emailData) {
                        if ($emailData['VALUE'] == $email) {
                            return $company['ID'];
                        }
                    }
                }
            }
            return $result['result']['result'][0]['ID'];
        }
        return null;
    }

    private static function requisitesAdd($domain, $requisites, $entityid)
    {
        self::CheckSettings();

        $getentityResult = SendBitrixApi::call('crm.requisite.preset.list', [
            'filter' => ['%NAME' => 'Юр']
        ], $domain);

        $data = [];
        $data['fields'] = [];
        $data['fields']['ENTITY_TYPE_ID'] = 4; // 4 - компания
        $data['fields']['ENTITY_ID'] = (int)$entityid;
        $data['fields']['PRESET_ID'] = $getentityResult['result']['result'][0]['ID'];
        $data['fields']['ACTIVE'] = "Y";
        $data['fields']['SORT'] = 500;
        $data['fields']['RQ_COMPANY_FULL_NAME'] = $requisites['COMPANY'] ?? 'ОБЩЕСТВО С ОГРАНИЧЕННОЙ ОТВЕТСТВЕННОСТЬЮ "Компания"';
        $data['fields']['RQ_COMPANY_REG_DATE'] = $requisites['REG_DATE'] ?? date('d.m.Y');
        $data['fields']['RQ_DIRECTOR'] = $requisites['DIRECTOR'] ?? 'Иванов Иван Иванович';

        $createResult = SendBitrixApi::call('crm.requisite.add', $data, $domain);
        // self::addressAdd($domain, $requisites, $createResult['result']);
        SendBitrixApi::FileLog($createResult, 'create_requisites');
        return $createResult;
    }

    private static function addressAdd($domain, $requisites, $entityid)
    {
        self::CheckSettings();

        $data = [];
        $data['fields'] = [];

        $data['fields']['ENTITY_TYPE_ID'] = 8;
        $data['fields']['TYPE_ID'] = 1;
        $data['fields']['ENTITY_ID'] = $entityid;
        $data['fields']['CITY'] = $requisites['CITY'] ?? '';
        $data['fields']['ADDRESS_1'] = $requisites['ADDRESS'] ?? '';
        $data['fields']['POSTAL_CODE'] = $requisites['ZIP'] ?? '';

        $createResult = SendBitrixApi::call('crm.address.add', $data, $domain);
        SendBitrixApi::FileLog($createResult, 'create_result_address');
        return $createResult;
    }
    private static function CheckSettings()
    {
        if (!Loader::includeModule('leadspace.integrationbx24')) {
            throw new \Exception("Модуль " . self::$moduleId . " не подключён!");
        }
        self::$moduleId = GlobalSettings::getId();
    }
}
