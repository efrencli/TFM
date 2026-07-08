<?php
namespace App\Modules\AI\Providers;

require_once __DIR__ . '/AIProviderInterface.php';

class OpenAIProvider implements AIProviderInterface {
    private string $apiKey = '';
    private string $model = 'gpt-4o-mini';

    public function setApiKey(string $apiKey): void {
        $this->apiKey = $apiKey;
    }

    public function setModel(string $model): void {
        $this->model = $model;
    }

    public function generateText(string $systemPrompt, string $userPrompt, array $options = []): string {
        if (empty($this->apiKey) || $this->apiKey === 'YOUR_OPENAI_API_KEY') {
            throw new \Exception("La clave de API de OpenAI no está configurada.");
        }

        $url = 'https://api.openai.com/v1/chat/completions';

        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $userPrompt]
        ];

        $postData = [
            'model' => $this->model,
            'messages' => $messages,
            'temperature' => $options['temperature'] ?? 0.3, // Temperatura baja para respuestas analíticas estables
        ];

        // Forzar formato de respuesta JSON si está soportado y requerido en opciones
        if ($options['json_mode'] ?? true) {
            $postData['response_format'] = ['type' => 'json_object'];
        }

        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->apiKey
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
        curl_setopt($ch, CURLOPT_TIMEOUT, 60); // 60 segundos de timeout para llamadas de IA
        
        // Desactivar verificación SSL solo si es entorno local de pruebas con problemas de CA certificados
        // curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); 

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new \Exception("Error de conexión cURL con OpenAI: " . $error);
        }

        if ($httpCode !== 200) {
            $errData = json_decode($response, true);
            $msg = $errData['error']['message'] ?? 'Respuesta HTTP ' . $httpCode;
            throw new \Exception("Error en la API de OpenAI: " . $msg);
        }

        $data = json_decode($response, true);
        $text = $data['choices'][0]['message']['content'] ?? '';

        if (empty($text)) {
            throw new \Exception("La API de OpenAI devolvió una respuesta vacía.");
        }

        return $text;
    }
}
