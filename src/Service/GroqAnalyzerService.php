<?php

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class GroqAnalyzerService
{
    private const GROQ_API_URL = 'https://api.groq.com/openai/v1/chat/completions';
    private const DEFAULT_MODEL = 'llama-3.1-70b-versatile'; // Modèle rapide et performant de Groq
    private const MAX_CODE_LENGTH = 50000; // Limite de caractères pour le code à analyser

    public function __construct(
        private HttpClientInterface $httpClient,
        private string $groqApiKey,
        private string $groqModel,
        private ?LoggerInterface $logger = null
    ) {
    }

    /**
     * Analyse un code source pour détecter les vulnérabilités de sécurité
     *
     * @param string $code Le code source à analyser
     * @param string|null $language Le langage de programmation (optionnel)
     * @return array Retourne un tableau avec les résultats de l'analyse
     * @throws \Exception Si l'analyse échoue
     */
    public function analyzeCode(string $code, ?string $language = null): array
    {
        // Vérification de la longueur du code
        if (strlen($code) > self::MAX_CODE_LENGTH) {
            throw new \InvalidArgumentException(
                sprintf('Le code est trop long (max %d caractères)', self::MAX_CODE_LENGTH)
            );
        }

        // Vérification de la clé API
        if (empty($this->groqApiKey)) {
            throw new \RuntimeException('La clé API Groq n\'est pas configurée. Veuillez définir GROQ_API_KEY dans votre fichier .env');
        }

        // Construction du prompt pour l'analyse de sécurité
        $prompt = $this->buildSecurityAnalysisPrompt($code, $language);

        try {
            // Appel à l'API Groq
            $response = $this->httpClient->request('POST', self::GROQ_API_URL, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->groqApiKey,
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'model' => $this->groqModel,
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'Tu es un expert en cybersécurité spécialisé dans la détection de vulnérabilités dans le code. Analyse le code fourni et identifie toutes les vulnérabilités potentielles en format JSON structuré.'
                        ],
                        [
                            'role' => 'user',
                            'content' => $prompt
                        ]
                    ],
                    'temperature' => 0.3, // Plus bas = plus déterministe
                    'max_tokens' => 2000,
                ],
                'timeout' => 60, // 60 secondes de timeout
            ]);

            $statusCode = $response->getStatusCode();

            if ($statusCode !== 200) {
                $errorContent = $response->getContent(false);
                $this->logger?->error('Erreur API Groq', [
                    'status' => $statusCode,
                    'response' => $errorContent
                ]);
                throw new \RuntimeException(
                    sprintf('Erreur lors de l\'appel à l\'API Groq (code %d): %s', $statusCode, $errorContent)
                );
            }

            $content = $response->toArray();

            // Extraction de la réponse de Groq
            if (!isset($content['choices'][0]['message']['content'])) {
                throw new \RuntimeException('Format de réponse inattendu de l\'API Groq');
            }

            $analysisResult = $content['choices'][0]['message']['content'];

            // Parsing de la réponse JSON
            $parsedResult = $this->parseAnalysisResult($analysisResult);

            // Formatage des résultats
            return [
                'success' => true,
                'vulnerabilities' => $parsedResult['vulnerabilities'] ?? [],
                'summary' => $parsedResult['summary'] ?? 'Analyse terminée',
                'score' => $parsedResult['score'] ?? null,
                'recommendations' => $parsedResult['recommendations'] ?? [],
                'model_used' => self::DEFAULT_MODEL,
                'timestamp' => new \DateTimeImmutable(),
            ];

        } catch (TransportExceptionInterface $e) {
            $this->logger?->error('Erreur de transport lors de l\'appel à Groq', ['exception' => $e->getMessage()]);
            throw new \RuntimeException('Erreur de connexion à l\'API Groq: ' . $e->getMessage(), 0, $e);
        } catch (ClientExceptionInterface | ServerExceptionInterface $e) {
            $this->logger?->error('Erreur HTTP lors de l\'appel à Groq', ['exception' => $e->getMessage()]);
            throw new \RuntimeException('Erreur HTTP lors de l\'appel à l\'API Groq: ' . $e->getMessage(), 0, $e);
        } catch (DecodingExceptionInterface $e) {
            $this->logger?->error('Erreur de décodage de la réponse Groq', ['exception' => $e->getMessage()]);
            throw new \RuntimeException('Erreur lors du décodage de la réponse de l\'API Groq', 0, $e);
        } catch (\Exception $e) {
            $this->logger?->error('Erreur inattendue lors de l\'analyse', ['exception' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Construit le prompt pour l'analyse de sécurité
     */
    private function buildSecurityAnalysisPrompt(string $code, ?string $language): string
    {
        $languageInfo = $language ? "Langage: $language\n\n" : "";
        
        return <<<PROMPT
Analyse le code suivant pour détecter les vulnérabilités de sécurité potentielles.

$languageInfo
Code à analyser:
```$language
$code
```

Analyse ce code et retourne un JSON avec la structure suivante:
{
    "vulnerabilities": [
        {
            "type": "type de vulnérabilité (ex: SQL Injection, XSS, CSRF, etc.)",
            "severity": "critique|haute|moyenne|faible",
            "line": numéro de ligne (si applicable),
            "description": "description détaillée de la vulnérabilité",
            "location": "emplacement dans le code"
        }
    ],
    "summary": "résumé général de l'analyse",
    "score": score de sécurité de 0 à 100 (100 = sécurisé),
    "recommendations": [
        "recommandation 1",
        "recommandation 2"
    ]
}

Focalise-toi sur:
- Injections SQL/XSS/Command
- Authentification et autorisation défaillantes
- Exposition de données sensibles
- Configuration de sécurité incorrecte
- Validation d'entrée insuffisante
- Gestion d'erreurs révélant des informations
- Problèmes de chiffrement
- Mauvaise gestion des sessions

Retourne UNIQUEMENT le JSON, sans formatage Markdown supplémentaire.
PROMPT;
    }

    /**
     * Parse le résultat de l'analyse en JSON
     */
    private function parseAnalysisResult(string $analysisResult): array
    {
        // Nettoyage du résultat (suppression de markdown code blocks si présents)
        $cleanedResult = preg_replace('/```json\s*/', '', $analysisResult);
        $cleanedResult = preg_replace('/```\s*$/', '', $cleanedResult);
        $cleanedResult = trim($cleanedResult);

        // Tentative de parsing JSON
        $decoded = json_decode($cleanedResult, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            // Si le JSON n'est pas valide, on essaie d'extraire le JSON du texte
            if (preg_match('/\{.*\}/s', $cleanedResult, $matches)) {
                $decoded = json_decode($matches[0], true);
            }

            // Si toujours pas de JSON valide, on retourne un format par défaut
            if (json_last_error() !== JSON_ERROR_NONE) {
                $this->logger?->warning('Impossible de parser le JSON de la réponse Groq', [
                    'response' => $analysisResult,
                    'json_error' => json_last_error_msg()
                ]);

                return [
                    'vulnerabilities' => [],
                    'summary' => $analysisResult,
                    'score' => null,
                    'recommendations' => [],
                ];
            }
        }

        return $decoded ?? [
            'vulnerabilities' => [],
            'summary' => 'Analyse effectuée mais format de réponse inattendu',
            'score' => null,
            'recommendations' => [],
        ];
    }

    /**
     * Analyse rapide d'un code (version simplifiée)
     */
    public function quickAnalyze(string $code): array
    {
        try {
            return $this->analyzeCode($code);
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'vulnerabilities' => [],
                'summary' => 'Erreur lors de l\'analyse',
                'score' => null,
                'recommendations' => [],
            ];
        }
    }
}