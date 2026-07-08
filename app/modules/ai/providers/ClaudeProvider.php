<?php
namespace App\Modules\AI\Providers;

require_once __DIR__ . '/AIProviderInterface.php';

class ClaudeProvider implements AIProviderInterface {
    private string $apiKey = '';
    private string $model = 'claude-3-5-haiku-20241022';

    public function setApiKey(string $apiKey): void {
        $this->apiKey = $apiKey;
    }

    public function setModel(string $model): void {
        $this->model = $model;
    }

    public function generateText(string $systemPrompt, string $userPrompt, array $options = []): string {
        if (empty($this->apiKey) || $this->apiKey === 'YOUR_CLAUDE_API_KEY') {
            throw new \Exception("La clave de API de Claude no está configurada.");
        }

        $url = 'https://api.anthropic.com/v1/messages';

        $postData = [
            'model' => $this->model,
            'max_tokens' => $options['max_tokens'] ?? 4000,
            'system' => $systemPrompt,
            'messages' => [
                ['role' => 'user', 'content' => $userPrompt]
            ],
            'temperature' => $options['temperature'] ?? 0.3
        ];

        $headers = [
            'Content-Type: application/json',
            'x-api-key: ' . $this->apiKey,
            'anthropic-version: 2023-06-01'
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
            throw new \Exception("Error de conexión cURL con Claude: " . $error);
        }

        if ($httpCode !== 200) {
            $errData = json_decode($response, true);
            $msg = $errData['error']['message'] ?? 'Respuesta HTTP ' . $httpCode;
            throw new \Exception("Error en la API de Claude: " . $msg);
        }

        $data = json_decode($response, true);
        $text = $data['content'][0]['text'] ?? '';

        if (empty($text)) {
            throw new \Exception("La API de Claude devolvió una respuesta vacía.");
        }

        return $text;
    }
}
