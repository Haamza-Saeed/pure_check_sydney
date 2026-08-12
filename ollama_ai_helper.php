<?php

function callAIFallbackForIngredient(string $query): array
{
    $payload = [
        "model" => "llama3.2",
        "prompt" =>
            "You are helping a halal ingredient checker.

Classify the ingredient or E-code as exactly one of:
Halal
Haram
Doubtful

Be conservative.
If the source is uncertain, choose Doubtful.

Return ONLY valid JSON in this exact format:

{
  \"ingredient_name\": \"name of ingredient or e-code\",
  \"e_code\": \"E-code if available, otherwise empty string\",
  \"status\": \"Halal or Haram or Doubtful\",
  \"reason\": \"short explanation\",
  \"confidence\": \"low or medium or high\",
  \"suggested_action\": \"short recommendation\"
}

Ingredient or E-code: " . $query,
        "stream" => false
    ];

    $ch = curl_init("http://localhost:11434/api/generate");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Content-Type: application/json"
    ]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($response === false || $curlError) {
        return [
            "ok" => false,
            "error" => "Ollama connection error: " . $curlError
        ];
    }

    if ($httpCode !== 200) {
        return [
            "ok" => false,
            "error" => "Ollama API returned HTTP " . $httpCode,
            "raw" => $response
        ];
    }

    $decoded = json_decode($response, true);

    if (!isset($decoded["response"])) {
        return [
            "ok" => false,
            "error" => "Invalid response from Ollama.",
            "raw" => $response
        ];
    }

    $aiText = trim($decoded["response"]);
    $parsed = json_decode($aiText, true);

    if (!is_array($parsed)) {
        return [
            "ok" => true,
            "data" => [
                "ingredient_name" => $query,
                "e_code" => "",
                "status" => "Doubtful",
                "reason" => $aiText,
                "confidence" => "low",
                "suggested_action" => "Manual review recommended."
            ],
            "raw" => $response
        ];
    }

    return [
        "ok" => true,
        "data" => [
            "ingredient_name" => trim($parsed["ingredient_name"] ?? $query),
            "e_code" => trim($parsed["e_code"] ?? ""),
            "status" => trim($parsed["status"] ?? "Doubtful"),
            "reason" => trim($parsed["reason"] ?? "No reason returned."),
            "confidence" => trim($parsed["confidence"] ?? "medium"),
            "suggested_action" => trim($parsed["suggested_action"] ?? "Verify manually.")
        ],
        "raw" => $response
    ];
}