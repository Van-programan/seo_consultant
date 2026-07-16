<?php

namespace App\Services;

class LocalModelService
{
    private string $apiUrl;
    private string $model;

    public function __construct()
    {
        $this->apiUrl = getenv('LOCAL_MODEL_URL');
        $this->model = getenv('LOCAL_MODEL');
    }

    public function generate(string $prompt): string
    {
        $ch = curl_init($this->apiUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 300);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);

        $payload = [
            'model' => $this->model,
            'prompt' => $prompt,
            'stream' => false,
            'options' => [
                'temperature' => 0.7,
                'num_predict' => 2048,
            ]
        ];

        $jsonPayload = json_encode($payload);

        curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonPayload);
        curl_setopt($ch, CURLOPT_VERBOSE, true);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($httpCode !== 200) {
            return "Ошибка модели: HTTP {$httpCode}" . ($error ? " ({$error})" : "") . ". Ответ: " . substr($response, 0, 500);
        }

        $data = json_decode($response, true);
        return $data['response'] ?? 'Не удалось получить ответ';
    }
}
