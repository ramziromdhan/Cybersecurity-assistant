# Service d'Analyse Groq - Documentation

## Description

Le `GroqAnalyzerService` permet d'analyser du code source pour détecter automatiquement les vulnérabilités de sécurité en utilisant l'API Groq (IA).

## Configuration

### 1. Obtenir une clé API Groq

1. Créez un compte sur [console.groq.com](https://console.groq.com)
2. Générez une clé API dans la section "API Keys"
3. Copiez la clé API

### 2. Configurer la clé API

Ajoutez votre clé API dans le fichier `.env` :

```bash
GROQ_API_KEY=votre_cle_api_ici
```

**⚠️ Important :** Ne commitez jamais votre clé API dans Git. Elle est déjà dans `.gitignore`.

## Utilisation

### Dans un Contrôleur

```php
<?php

namespace App\Controller;

use App\Service\GroqAnalyzerService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class CodeScannerController extends AbstractController
{
    public function __construct(
        private GroqAnalyzerService $groqAnalyzer
    ) {}

    public function analyze(Request $request): Response
    {
        $code = $request->request->get('code');
        $language = $request->request->get('language', 'php');

        try {
            $result = $this->groqAnalyzer->analyzeCode($code, $language);
            
            return $this->json($result);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
```

### Méthode `analyzeCode()`

Analyse complète d'un code source.

**Paramètres :**
- `$code` (string) : Le code source à analyser
- `$language` (string|null) : Le langage de programmation (optionnel)

**Retour :**
```php
[
    'success' => true,
    'vulnerabilities' => [
        [
            'type' => 'SQL Injection',
            'severity' => 'critique',
            'line' => 42,
            'description' => '...',
            'location' => '...'
        ],
        // ...
    ],
    'summary' => 'Résumé de l\'analyse',
    'score' => 75, // Score de sécurité (0-100)
    'recommendations' => ['...'],
    'model_used' => 'llama-3.1-70b-versatile',
    'timestamp' => DateTimeImmutable
]
```

### Méthode `quickAnalyze()`

Version simplifiée qui gère automatiquement les erreurs.

```php
$result = $groqAnalyzer->quickAnalyze($code);

if ($result['success']) {
    // Analyse réussie
    $vulnerabilities = $result['vulnerabilities'];
} else {
    // Erreur
    $error = $result['error'];
}
```

## Types de vulnérabilités détectées

Le service analyse le code pour détecter :

- **Injections** : SQL, XSS, Command Injection
- **Authentification** : Authentification et autorisation défaillantes
- **Données sensibles** : Exposition de données sensibles
- **Configuration** : Configuration de sécurité incorrecte
- **Validation** : Validation d'entrée insuffisante
- **Erreurs** : Gestion d'erreurs révélant des informations
- **Chiffrement** : Problèmes de chiffrement
- **Sessions** : Mauvaise gestion des sessions

## Limitations

- **Longueur maximale** : 50 000 caractères par code analysé
- **Timeout** : 60 secondes par requête
- **Modèle** : `llama-3.1-70b-versatile` (par défaut)
- **Tokens max** : 2000 tokens de réponse

## Gestion des erreurs

Le service gère automatiquement :

- ✅ Clé API manquante ou invalide
- ✅ Code trop long
- ✅ Erreurs réseau (timeout, connexion)
- ✅ Erreurs HTTP de l'API Groq
- ✅ Réponses mal formatées

Toutes les erreurs sont loggées via le système de logging Symfony.

## Exemples

### Exemple 1 : Analyse d'un code PHP

```php
$code = <<<'PHP'
<?php
$id = $_GET['id'];
$sql = "SELECT * FROM users WHERE id = $id";
$result = mysqli_query($conn, $sql);
PHP;

$result = $groqAnalyzer->analyzeCode($code, 'php');
```

### Exemple 2 : Analyse d'un code JavaScript

```php
$code = <<<'JS'
const userInput = document.getElementById('input').value;
document.getElementById('output').innerHTML = userInput;
JS;

$result = $groqAnalyzer->analyzeCode($code, 'javascript');
```

## Logging

Le service utilise le logger Symfony pour enregistrer :

- Les erreurs de connexion à l'API
- Les erreurs de parsing des réponses
- Les avertissements (réponses mal formatées)

Les logs sont disponibles dans `var/log/dev.log` (environnement de développement).

## Support

Pour plus d'informations sur l'API Groq :
- Documentation : [console.groq.com/docs](https://console.groq.com/docs)
- Modèles disponibles : Voir la documentation Groq
