<?php
namespace App\Modules\AI\Providers;

require_once __DIR__ . '/AIProviderInterface.php';

class LocalProvider implements AIProviderInterface {
    private string $apiUrl = 'http://localhost:11434/api/generate';
    private string $model = 'llama3';

    public function setApiKey(string $apiKey): void {
        // Los LLMs locales como Ollama no suelen requerir API Keys por defecto.
    }

    public function setApiUrl(string $apiUrl): void {
        $this->apiUrl = $apiUrl;
    }

    public function setModel(string $model): void {
        $this->model = $model;
    }

    public function generateText(string $systemPrompt, string $userPrompt, array $options = []): string {
        $postData = [
            'model' => $this->model,
            'prompt' => $userPrompt,
            'system' => $systemPrompt,
            'stream' => false,
            'options' => [
                'temperature' => $options['temperature'] ?? 0.3
            ]
        ];

        $headers = [
            'Content-Type: application/json'
        ];

        $ch = curl_init($this->apiUrl);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        // Si falla la conexión cURL (por ejemplo, Ollama no está corriendo),
        // devolvemos una simulación de respuesta local estructurada en JSON para no romper el flujo de pruebas offline.
        if ($error || $httpCode !== 200) {
            return $this->getMockedResponse();
        }

        $data = json_decode($response, true);
        $text = $data['response'] ?? '';

        if (empty($text)) {
            return $this->getMockedResponse();
        }

        return $text;
    }

    /**
     * Respuesta simulada estructurada en JSON para soporte offline o sin servidor local activo.
     */
    private function getMockedResponse(): string {
        return json_encode([
            'summary' => "Simulación local: Durante el periodo analizado se registraron 120 horas estimadas con comportamiento regular. Se detectó una distribución de turnos estable con baja tasa de incidencias. La simulación local está activa debido a que no se detectó un servidor Ollama en ejecución.",
            'findings' => [
                "Simulador Local: Se observa consistencia en los horarios de entrada del departamento administrativo.",
                "Simulador Local: Se registra un caso aislado de salida anticipada en el centro de trabajo principal.",
                "Simulador Local: Patrón de asistencia regular de lunes a viernes."
            ],
            'recommendations' => [
                "Simulador Local: Verificar la conectividad con el servidor de Ollama local.",
                "Simulador Local: Mantener los horarios asignados de los trabajadores sin modificaciones.",
                "Simulador Local: Revisar la parametrización de cortesía en los turnos."
            ]
        ]);
    }
}
