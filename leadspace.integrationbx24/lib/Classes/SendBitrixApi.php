<?php

namespace IntegrationBx24\Classes;

class SendBitrixApi
{
    private static $hookUrl = 'https://bitrix-connector.lead-space.ru/Bitrix/hook.php';

    public static function call($method, $params, $domain)
    {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => self::$hookUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode([
                'domain' => $domain,
                'method' => $method,
                'params' => $params,
            ]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT => 3,
        ]);

        $response = curl_exec($ch);
        if (curl_errno($ch)) {
            self::FileLog(['error' => curl_error($ch)], 'apierrorlog');
            throw new \Exception('Ошибка CURL: '.curl_error($ch));
        }
        curl_close($ch);

        $result = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            self::FileLog(['error' => json_last_error()], 'apierrorlog');
            throw new \Exception('Неверный JSON-ответ');
        }

        return $result;
    }

    public static function FileLog($data, $name)
    {
        $logDir = __DIR__.'/../logs';

        if (! file_exists($logDir) && ! mkdir($logDir, 0755, true)) {
            throw new \RuntimeException("Не удалось создать директорию для логов: {$logDir}");
        }

        if (preg_match('/[\/\\\\]/', $name)) {
            throw new \InvalidArgumentException('Имя файла содержит недопустимые символы');
        }

        $jsonData = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if ($jsonData === false) {
            $jsonData = 'Не удалось преобразовать данные в JSON: '.json_last_error_msg();
        }

        $filePath = $logDir.'/'.$name.'.txt';
        $result = file_put_contents($filePath, $jsonData.PHP_EOL, FILE_APPEND | LOCK_EX);

        if ($result === false) {
            throw new \RuntimeException("Не удалось записать в файл лога: {$filePath}");
        }

        return true;
    }
}