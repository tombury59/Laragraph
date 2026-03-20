# LaraGraph — Schema Visualizer for Laravel

[![Laravel](https://img.shields.io/badge/Laravel-10%2F11-red)](https://laravel.com)
[![PHP](https://img.shields.io/badge/PHP-8.1%2B-blue)](https://php.net)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)

> Visualisez dynamiquement le schéma de votre base de données Laravel à travers les relations définies dans vos modèles Eloquent. Sans toucher à un seul modèle.

---

## ✨ Fonctionnalités

| Feature                                      | Version |
| -------------------------------------------- | ------- |
| Auto-détection des modèles Eloquent          | V1      |
| Graphe interactif avec Force-Directed layout | V1      |
| Zoom, Pan, déplacement des nœuds             | V2      |
| Highlight des relations au survol            | V2      |
| Data Inspector (10 derniers enregistrements) | V3      |
| Lazy loading des colonnes et données         | V3      |
| N+1 Detective (détection de requêtes N+1)    | V4      |
| Export PNG                                   | V4      |
| Filtres par groupes / préfixes               | V3      |
| Sécurité : désactivation hors `local`        | V1      |

---

## 📦 Installation

```bash
composer require --dev votre-org/laragraph
```

Le **Service Provider** est auto-découvert par Laravel via `composer.json`. Aucune configuration supplémentaire n'est requise.

### Publier la configuration (optionnel)

```bash
php artisan vendor:publish --tag=laragraph-config
```

Cela crée `config/laragraph.php` dans votre application.

---

## 🚀 Utilisation

Démarrez votre application Laravel en mode local :

```bash
php artisan serve
```

Puis naviguez vers :

```
http://localhost:8000/laragraph
```

> **Note :** LaraGraph est automatiquement désactivé si `APP_ENV` ≠ `local`. La route retourne un 404 dans tout autre environnement.

---

## ⚙️ Configuration

Fichier : `config/laragraph.php`

```php
return [
    // Environnements autorisés
    'allowed_environments' => ['local'],

    // Dossier des modèles (string ou tableau)
    'models_path' => app_path('Models'),

    // Modèles à exclure du scan
    'excluded_models' => [],

    // Préfixe de la route
    'route_prefix' => 'laragraph',

    // Middleware de la route
    'middleware' => ['web'],

    // Activer la détection N+1
    'n1_detection' => env('LARAGRAPH_N1', false),

    // Lazy loading des colonnes/données (recommandé si > 50 tables)
    'lazy_details' => true,

    // Utiliser `php artisan model:show --json` pour récupérer les colonnes
    'use_model_show' => true,

    // Limite d'enregistrements dans le Data Inspector
    'inspector_limit' => 10,

    // Préfixes pour le groupement visuel des tables
    'group_prefixes' => ['billing_', 'auth_', 'shop_'],

    // UI (couleurs + tailles 2D/3D)
    'ui' => [
      'edge_colors' => [
        'HasMany' => '#22c55e',
        'BelongsTo' => '#f59e0b',
        'MorphTo' => '#ef4444',
      ],
      'group_palette' => ['#a78bfa', '#06b6d4', '#22c55e', '#f59e0b', '#ec4899', '#ef4444'],
      'graph2d' => [
        'node_width' => 102,
        'node_height' => 36,
        'edge_width' => 1.5,
      ],
      'graph3d' => [
        'node_radius_fixed' => null,
        'link_width' => 0.25,
        'link_width_n_n' => 0.70,
        'arrow_length' => 1.10,
        'particle_width' => 0.60,
      ],
    ],
];
```

### Notes UI

- Les options `ui.*` sont lues côté frontend (2D + 3D) et permettent de modifier rapidement tailles/couleurs.
- Si tu utilises des assets publiés, tu peux republier après update du package: `php artisan vendor:publish --tag=laragraph-assets --force`.

---

## 🕵️ N+1 Detective

Activez la détection N+1 dans votre `.env` :

```env
LARAGRAPH_N1=true
```

LaraGraph écoutera toutes les requêtes SQL via `DB::listen()` et signalera visuellement (nœuds rouges) les tables qui subissent plus de 10 requêtes identiques par cycle de requête HTTP.

---

## 🏗️ Architecture du package

```
laragraph/
├── composer.json
├── config/
│   └── laragraph.php          # Configuration
├── routes/
│   └── laragraph.php          # Routes (UI + API)
├── resources/
│   └── views/
│       └── app.blade.php      # SPA shell (Cytoscape.js)
└── src/
    ├── Http/
    │   ├── Controllers/
    │   │   └── LaraGraphController.php
    │   └── Middleware/
    │       └── LaraGraphEnvironmentMiddleware.php
    ├── Providers/
    │   └── LaraGraphServiceProvider.php
    └── Services/
        ├── ModelScanner.php    # Scan des fichiers PHP
        ├── RelationParser.php  # Extraction via ReflectionClass
        ├── SchemaBuilder.php   # Construction nodes/edges JSON
        └── N1Detector.php      # Détection N+1 via DB::listen()
```

---

## 🔌 API interne

| Endpoint | Description |
|---|---|
| `GET /laragraph` | Interface graphique |
| `GET /laragraph/api/graph` | Graphe complet (nodes + edges) |
| `GET /laragraph/api/table/{modelId}` | Colonnes + données d'un modèle |
| `GET /laragraph/api/n1` | Rapport N+1 |
| `DELETE /laragraph/api/n1` | Effacer le rapport N+1 |

### Format de réponse `/api/graph`

```json
{
  "nodes": [
    {
      "id": "App_Models_User",
      "class": "App\\Models\\User",
      "label": "User",
      "table": "users",
      "group": "default",
      "columns": [],
      "primary_key": "id",
      "timestamps": true,
      "soft_deletes": false,
      "pos": { "x": 0, "y": 0 }
    }
  ],
  "edges": [
    {
      "id": "App_Models_User--HasMany--App_Models_Post",
      "source": "App_Models_User",
      "target": "App_Models_Post",
      "label": "HasMany",
      "method": "posts",
      "foreign_key": "user_id",
      "cardinality": "1:N"
    }
  ],
  "meta": {
    "total_models": 12,
    "total_relations": 28,
    "generated_at": "2025-01-15T14:30:00+00:00"
  }
}
```

---

## ⌨️ Raccourcis clavier

| Raccourci | Action |
|---|---|
| `Ctrl/Cmd + F` | Focaliser la recherche |
| `Ctrl/Cmd + E` | Exporter en PNG |
| `Echap` | Fermer la sidebar / panneau N+1 |

---

## 🔒 Sécurité

LaraGraph est conçu pour le développement local uniquement :

1. **Route middleware** : `LaraGraphEnvironmentMiddleware` vérifie `APP_ENV` à chaque requête.
2. **Service Provider** : ne s'enregistre pas hors des environnements autorisés.
3. **Composer** : installé en `--dev`, absent du build de production.
4. **Aucune modification** de vos modèles ou migrations n'est requise.

---

## 🛣️ Roadmap

- [ ] V1 — Graphe statique + relations de base ✅
- [ ] V2 — Zoom, Pan, drag & drop des nœuds ✅
- [ ] V3 — Data Inspector + colonnes lazy ✅
- [ ] V4 — N+1 Detective + Export PNG/SVG ✅
- [ ] V5 — Export SQL/Mermaid ERD
- [ ] V5 — Annotations personnalisées sur les nœuds
- [ ] V5 — Mode "diff" pour comparer deux snapshots de schéma

---

## 📄 Licence

MIT © Votre Organisation
