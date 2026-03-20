<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Environnements autorisés
    |--------------------------------------------------------------------------
    | LaraGraph est auto-désactivé si APP_ENV n'est pas dans cette liste.
    */
    'allowed_environments' => ['local'],

    /*
    |--------------------------------------------------------------------------
    | Chemin de scan des modèles
    |--------------------------------------------------------------------------
    | Dossier(s) dans lesquels LaraGraph cherche les modèles Eloquent.
    | Peut être une chaîne ou un tableau de chemins.
    */
    'models_path' => app_path('Models'),

    /*
    |--------------------------------------------------------------------------
    | Modèles exclus du scan
    |--------------------------------------------------------------------------
    | Liste de classes à ignorer lors du scan.
    | Ex: ['App\Models\SomeLegacyModel']
    */
    'excluded_models' => [],

    /*
    |--------------------------------------------------------------------------
    | Route prefix
    |--------------------------------------------------------------------------
    */
    'route_prefix' => 'laragraph',

    /*
    |--------------------------------------------------------------------------
    | Middleware de la route
    |--------------------------------------------------------------------------
    | Ajoutez 'auth' ou un guard custom si nécessaire.
    */
    'middleware' => ['web'],

    /*
    |--------------------------------------------------------------------------
    | Assets (CSS/JS)
    |--------------------------------------------------------------------------
    | Par défaut, LaraGraph sert ses assets via la route interne /laragraph/assets
    | (aucun vendor:publish requis, évite les assets "périmés" après update).
    |
    | Si tu préfères publier les assets dans public/vendor, active:
    | - php artisan vendor:publish --tag=laragraph-assets --force
    | - puis assets_use_published=true
    */
    'assets_use_published' => false,
    'assets_cache_bust'    => true,

    /*
    |--------------------------------------------------------------------------
    | Détection N+1
    |--------------------------------------------------------------------------
    | Active le middleware d'analyse des requêtes N+1.
    | Nécessite que le middleware LaraGraphN1Middleware soit enregistré.
    */
    'n1_detection' => env('LARAGRAPH_N1', false),

    /*
    |--------------------------------------------------------------------------
    | Lazy loading des détails
    |--------------------------------------------------------------------------
    | Si true, les colonnes et données d'une table ne sont chargées
    | qu'au clic (recommandé pour 50+ tables).
    */
    'lazy_details' => true,

    /*
    |--------------------------------------------------------------------------
    | Source des informations de colonnes
    |--------------------------------------------------------------------------
    | Si true, LaraGraph utilise la commande native Laravel `php artisan model:show`
    | (mode `--json`) pour récupérer les attributs/colonnes d'un modèle.
    | Note : l'introspection DB a été retirée ; si désactivé, LaraGraph renverra
    | une liste de colonnes vide.
    */
    'use_model_show' => true,

    /*
    |--------------------------------------------------------------------------
    | Limite d'enregistrements dans le Data Inspector
    |--------------------------------------------------------------------------
    */
    'inspector_limit' => 10,

    /*
    |--------------------------------------------------------------------------
    | Limite maximale (hard cap) pour le Data Inspector
    |--------------------------------------------------------------------------
    | Le frontend peut demander `?limit=...` sur /api/table/{modelId}.
    | Cette valeur protège contre les tables énormes qui gèlent le navigateur.
    */
    'inspector_max_limit' => env('LARAGRAPH_INSPECTOR_MAX', 200),

    /*
    |--------------------------------------------------------------------------
    | Pagination : garde-fous
    |--------------------------------------------------------------------------
    | Evite les offsets trop élevés (tables énormes) qui peuvent ralentir.
    | - max_pages: nombre maximum de pages demandables via ?page=
    | - max_offset: offset maximum (= (page-1)*limit)
    */
    'inspector_max_pages'  => env('LARAGRAPH_INSPECTOR_MAX_PAGES', 200),
    'inspector_max_offset' => env('LARAGRAPH_INSPECTOR_MAX_OFFSET', 100000),

    /*
    |--------------------------------------------------------------------------
    | Inclure les attributs "hidden" dans l'inspecteur
    |--------------------------------------------------------------------------
    | Par défaut, LaraGraph renvoie les attributs bruts du modèle (y compris
    | ceux masqués par $hidden/$visible) afin d'afficher toutes les colonnes.
    */
    'inspector_include_hidden' => true,

    /*
    |--------------------------------------------------------------------------
    | Groupement automatique par préfixe
    |--------------------------------------------------------------------------
    | Liste de préfixes pour regrouper visuellement les tables.
    | Ex: ['billing_', 'auth_', 'shop_']
    */
    'group_prefixes' => [],

    /*
    |--------------------------------------------------------------------------
    | Cache du graphe
    |--------------------------------------------------------------------------
    | false (défaut) : le scan est refait à chaque requête — idéal en local
    | true           : le résultat est mis en cache 5 minutes (recommandé en
    |                  équipe avec de nombreux modèles, ou sur CI)
    | Le bouton "Refresh" vide toujours le cache quelle que soit cette valeur.
    */
    'cache_graph' => env('LARAGRAPH_CACHE', false),

    /*
    |--------------------------------------------------------------------------
    | UI / Thème & tailles (2D + 3D)
    |--------------------------------------------------------------------------
    | Permet d'ajuster rapidement les couleurs, tailles, flèches, etc.
    | Ces valeurs sont injectées côté frontend via window.LaraGraphConfig.ui.
    |
    | Remarque: les couleurs acceptent tout format CSS/THREE valide (#rrggbb,
    | rgba(...), etc.).
    */
    'ui' => [
        // Couleurs des relations (2D + 3D)
        'edge_colors' => [
            'HasOne'         => '#22c55e',
            'HasMany'        => '#22c55e',
            'HasOneThrough'  => '#06b6d4',
            'HasManyThrough' => '#06b6d4',
            'BelongsTo'      => '#f59e0b',
            'BelongsToMany'  => '#ec4899',
            'MorphTo'        => '#ef4444',
            'MorphOne'       => '#ef4444',
            'MorphMany'      => '#ef4444',
            'MorphToMany'    => '#ef4444',
        ],

        // Palette des groupes (3D halo + labels)
        'group_palette' => ['#a78bfa', '#06b6d4', '#22c55e', '#f59e0b', '#ec4899', '#ef4444'],

        // Réglages 2D (Cytoscape)
        'graph2d' => [
            'node_width'        => 102,
            'node_height'       => 36,
            'node_color'        => '#1e1e2e',
            'node_border_color' => '#3a3a52',
            'node_text_color'   => '#e2e2f0',
            'edge_width'        => 1.5,
            'edge_opacity'      => 0.6,
            'edge_label_bg'     => '#0e0e14',
        ],

        // Réglages 3D (3d-force-graph + three)
        'graph3d' => [
            'background_color' => '#0e0e14',

            // Nodes
            'node_color'  => '#1e1e2e',
            'node_opacity' => 1.0,
            // Si défini (>0), force un rayon fixe pour tous les nodes.
            'node_radius_fixed' => null,
            // Sinon rayon calculé selon le degré (relations):
            'node_radius_base'         => 0.55,
            'node_radius_max_bonus'    => 0.55,
            'node_radius_degree_scale' => 0.17,
            'node_emissive_intensity'  => 0.22,
            'node_emissive_intensity_dim' => 0.05,
            'node_emissive_intensity_hover' => 0.60,
            'node_hover_scale' => 1.08,

            // Halo
            'halo_opacity' => 0.32,
            'halo_opacity_dim' => 0.04,
            'halo_opacity_hover' => 0.65,
            'halo_scale' => 3.2,

            // Labels
            'label_enabled' => true,
            'label_offset'  => 2.0,

            // Links / arrows / particles
            'link_opacity'       => 0.45,
            'link_width'         => 0.25,
            'link_width_n_n'     => 0.70,
            'arrow_length'       => 1.10,
            'arrow_rel_pos'      => 1.0,
            'particles'          => 1,
            'particles_n_n'      => 2,
            'particle_width'     => 0.60,
            'particle_color'     => '#a78bfa',
            'particle_speed'     => 0.0035,
            'curvature'          => 0.12,

            // Forces
            'force_charge_strength'     => -120,
            'force_link_strength'       => 0.60,
            'force_link_distance'       => 40,
            'force_link_distance_n_n'   => 60,
            'velocity_decay'            => 0.38,

            // Lights
            'ambient_light_intensity'     => 0.65,
            'directional_light_intensity' => 0.85,
            'rim_light_color'             => '#a78bfa',
            'rim_light_intensity'         => 0.90,
            'rim_light_distance'          => 250,
        ],
    ],

];
