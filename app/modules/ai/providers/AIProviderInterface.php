<?php
namespace App\Modules\AI\Providers;

interface AIProviderInterface {
    /**
     * Establece la clave de API para el proveedor.
     * 
     * @param string $apiKey
     */
    public function setApiKey(string $apiKey): void;

    /**
     * Establece el modelo específico que se utilizará.
     * 
     * @param string $model
     */
    public function setModel(string $model): void;

    /**
     * Envía un prompt del sistema y de usuario a la API y devuelve la respuesta.
     * 
     * @param string $systemPrompt Instrucciones de comportamiento para la IA
     * @param string $userPrompt Datos y petición detallada
     * @param array $options Opciones de configuración adicionales (ej: temperature)
     * @return string Respuesta en lenguaje natural (generalmente formateada como JSON)
     * @throws \Exception Si hay un fallo de comunicación o configuración
     */
    public function generateText(string $systemPrompt, string $userPrompt, array $options = []): string;
}
