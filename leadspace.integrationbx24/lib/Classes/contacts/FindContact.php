<?php

namespace IntegrationBx24\Classes\Contacts;

use Bitrix\AI\Facade\File;
use IntegrationBx24\Classes\SendBitrixApi;
use Bitrix\Main\Config\Option;
use IntegrationBx24\GlobalSettings;
use Bitrix\Main\Loader;
use Bitrix\Sign\Controllers\V1\Document\Send;

class FindContact
{
    private const BUS_ID_FIELD = 'UF_CRM_ID_ORDER_IN_BUS';
    private static $moduleId;

    public static function findOrCreateContact($domain, $properties)
    {
        self::CheckSettings();

        $phone = $properties['properties']['PHONE'] ?? null;
        $email = $properties['properties']['EMAIL'] ?? null;
        $name = $properties['properties']['NAME'] ?? $properties['properties']['FIO'] ?? $properties['properties']['CONTACT_PERSON'] ?? 'Имя не указано';
        $lastName = $properties['properties']['LAST_NAME'] ?? '';
        $userId = $properties['properties']['USER_ID'] ?? null;

         //SendBitrixApi::FileLog($properties, 'create_contact_properties');

        if (!$phone && !$email) {
            return null;
        }

        // Ищем контакт по телефону или email
        $contactId = null;

        if ($phone) {
            $contactId = self::findContactByPhone($domain, $phone);
        }

        if (!$contactId && $email) {
            $contactId = self::findContactByEmail($domain, $email);
        }

        // Если контакт не найден - создаем новый
        if (!$contactId) {

            $mappedFields = json_decode(Option::get(self::$moduleId, 'fields_mapping', '{}'), true);

            if (!empty($mappedFields['bitrix_contact_fields'])) {
                $bitrixContactsFields = $mappedFields['bitrix_contact_fields'];

                foreach ($bitrixContactsFields as $bitrixField => $orderField) {

                    if (isset($properties[$orderField])) {
                        $contactFields[$bitrixField] = $properties[$orderField];
                    } elseif (isset($properties['properties'][$orderField])) {
                        $contactFields[$bitrixField] = $properties['properties'][$orderField];
                    } elseif (isset($properties['order_fields'][$orderField])) {
                        $contactFields[$bitrixField] = $properties['order_fields'][$orderField];
                    }
                }
                $contactFields += [
                    
                    'COMPANY_ID' => $properties['COMPANY_ID'] ?? '',
                    self::BUS_ID_FIELD => $userId,
                ];
                if($contactFields['NAME'] == '' || $contactFields['NAME'] == null){
                    $contactFields['NAME'] = $name;
                }
            } else {
                $contactFields = [
                    'NAME' => $name,
                    'LAST_NAME' => $lastName,
                    'COMPANY_ID' => $properties['COMPANY_ID'] ?? '',
                    self::BUS_ID_FIELD => $userId,
                ];
            }



            if ($phone) {
                $contactFields['PHONE'] = [['VALUE' => $phone, 'VALUE_TYPE' => 'WORK']];
            }

            if ($email) {
                $contactFields['EMAIL'] = [['VALUE' => $email, 'VALUE_TYPE' => 'WORK']];
            }

            $createResult = SendBitrixApi::call('crm.contact.add', [
                'fields' => $contactFields
            ], $domain);

            if (!empty($createResult['result'])) {
                $contactId = $createResult['result']['result'];
            }
            //self::requisitesAdd($domain, $properties, $contactId);
        }
        // SendBitrixApi::FileLog($userId, 'findOrCreateContact_contactId');
        if ($contactId && $userId) {
            // SendBitrixApi::FileLog($properties, 'update_contact_properties');
            $data = [];
            $data[self::BUS_ID_FIELD] = $userId;
            $data['COMPANY_ID'] = $properties['COMPANY_ID'] ?? '';
            self::updateContactFields($domain, $contactId, $data);
        }

        return $contactId;
    }

    public static function updateContactFields($domain, $contactId, $data)
    {
        self::CheckSettings();

        $updateResult = SendBitrixApi::call('crm.contact.update', [
            'id' => $contactId,
            'fields' => $data
        ], $domain);

        return $updateResult;
    }

    private static function findContactByPhone($domain, $phone)
    {
        self::CheckSettings();
        $formattedPhone = preg_replace('/\D/', '', $phone);

        // Поиск по приведенному номеру
        $result = SendBitrixApi::call('crm.contact.list', [
            'filter' => ['PHONE' => $formattedPhone],
            'select' => ['ID', 'PHONE'],
            'order' => ['ID' => 'DESC'],
        ], $domain);
        if (!empty($result['result']['result'])) {
            foreach ($result['result']['result'] as $contact) {
                if (!empty($contact['PHONE'])) {
                    foreach ($contact['PHONE'] as $phoneData) {
                        if (preg_replace('/\D/', '', $phoneData['VALUE']) == $formattedPhone) {
                            return $contact['ID'];
                        }
                    }
                }
            }

            return $result['result']['result'][0]['ID'];
        }

        return null;
    }

    private static function findContactByEmail($domain, $email)
    {
        self::CheckSettings();

        $result = SendBitrixApi::call('crm.contact.list', [
            'filter' => ['EMAIL' => $email],
            'select' => ['ID', 'EMAIL'],
            'order' => ['ID' => 'DESC'],
            'limit' => 1
        ], $domain);

        if (!empty($result['result'])) {
            foreach ($result['result'] as $contact) {
                if (!empty($contact['EMAIL'])) {
                    foreach ($contact['EMAIL'] as $emailData) {
                        if ($emailData['VALUE'] == $email) {
                            return $contact['ID'];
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
            'filter' => ['%NAME' => 'Физ']
        ], $domain);

        $data = [];
        $data['fields'] = [];
        $data['fields']['ENTITY_TYPE_ID'] = 3; // 3 - контакт
        $data['fields']['ENTITY_ID'] = (int)$entityid;
        $data['fields']['PRESET_ID'] = $getentityResult['result']['result'][0]['ID'];
        $data['fields']['ACTIVE'] = "Y";
        $data['fields']['SORT'] = 500;
        $data['fields']['NAME'] = $requisites['FIO'] ?? $requisites['NAME'] ?? '';

        $createResult = SendBitrixApi::call('crm.requisite.add', $data, $domain);
        self::addressAdd($domain, $requisites, $createResult['result']);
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
        $data['fields']['CITY'] = $requisites['CITY'];
        $data['fields']['ADDRESS_1'] = $requisites['ADDRESS'];
        $data['fields']['POSTAL_CODE'] = $requisites['ZIP'];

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
