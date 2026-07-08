<?php
namespace App\Modules\AI\Providers;

require_once __DIR__ . '/AIProviderInterface.php';

class GeminiProvider implements AIProviderInterface {
    private string $apiKey = '';
    private string $model = 'gemini-1.5-flash';

    public function setApiKey(string $apiKey): void {
        $this->apiKey = $apiKey;
    }

    public function setModel(string $model): void {
        $this->model = $model;
    }

    public function generateText(string $systemPrompt, string $userPrompt, array $options = []): string {
        if (empty($this->apiKey) || $this->apiKey === 'YOUR_GEMINI_API_KEY') {
            throw new \Exception("La clave de API de Gemini no está configurada.");
        }

        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . $this->model . ':generateContent?key=' . $this->apiKey;

        $postData = [
            'contents' => [
                [
                    'parts' => [
                        ['text' => $userPrompt]
                    ]
                ]
            ],
            'systemInstruction' => [
                'parts' => [
                    ['text' => $systemPrompt]
                ]
            ],
            'generationConfig' => [
                'temperature' => $options['temperature'] ?? 0.3,
            ]
        ];

        // Solicitar formato JSON si se indica
        if ($options['json_mode'] ?? true) {
            $postData['generationConfig']['responseMimeType'] = 'application/json';
        }

        $headers = [
            'Content-Type: application/json'
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new \Exception("Error de conexión cURL con Gemini: " . $error);
        }

        if ($httpCode !== 200) {
            $errData = json_decode($response, true);
            $msg = $errData['error']['message'] ?? 'Respuesta HTTP ' . $httpCode;
            throw new \Exception("Error en la API de Gemini: " . $msg);
        }

        $data = json_decode($response, true);
        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';

        if (empty($text)) {
            throw new \Exception("La API de Gemini devolvió una respuesta vacía.");
        }

        return $text;
    }
}
