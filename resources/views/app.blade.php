<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>LaraGraph — Schema Visualizer</title>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/cytoscape/3.28.1/cytoscape.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/layout-base@2.0.1/layout-base.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/cose-base@2.2.0/cose-base.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/cytoscape-fcose@2.2.0/cytoscape-fcose.js"></script>

  @php
    $lgCssPublished = public_path('vendor/laragraph/css/laragraph.css');
    $lgJsPublished = public_path('vendor/laragraph/js/laragraph.js');
    $lgEsmPublished = public_path('vendor/laragraph/js/laragraph.esm.js');

    $usePublishedAssets = (bool) config('laragraph.assets_use_published', false);
    $cacheBust = (bool) config('laragraph.assets_cache_bust', true);

    $cssHref = route('laragraph.asset', ['type' => 'css', 'file' => 'laragraph.css']);
    if ($usePublishedAssets && file_exists($lgCssPublished)) {
      $cssHref = asset('vendor/laragraph/css/laragraph.css');
      if ($cacheBust) $cssHref .= '?v=' . filemtime($lgCssPublished);
    }

    $esmSrc = route('laragraph.asset', ['type' => 'js', 'file' => 'laragraph.esm.js']);
    if ($usePublishedAssets && file_exists($lgEsmPublished)) {
      $esmSrc = asset('vendor/laragraph/js/laragraph.esm.js');
      if ($cacheBust) $esmSrc .= '?v=' . filemtime($lgEsmPublished);
    }

    $jsSrc = route('laragraph.asset', ['type' => 'js', 'file' => 'laragraph.js']);
    if ($usePublishedAssets && file_exists($lgJsPublished)) {
      $jsSrc = asset('vendor/laragraph/js/laragraph.js');
      if ($cacheBust) $jsSrc .= '?v=' . filemtime($lgJsPublished);
    }
  @endphp

  <link
    rel="stylesheet"
    href="{{ $cssHref }}"
  >
</head>
<body>
  <div id="app">

    <!-- ─── Topbar ──────────────────────────────────────── -->
    <div id="topbar">
      <div class="logo">
        <div class="logo-dot">⬡</div>
        LaraGraph
      </div>
      <div class="topbar-sep"></div>
      <div id="meta">
        <div class="meta-item">
          <div class="meta-dot" style="background:var(--green)"></div>
          <span id="meta-models">0 models</span>
        </div>
        <div class="meta-item">
          <div class="meta-dot" style="background:var(--accent2)"></div>
          <span id="meta-relations">0 relations</span>
        </div>
      </div>
      <div id="topbar-right">
        <div class="view-toggle">
          <button id="btn-2d" class="active" onclick="setView('2d')">2D</button>
          <button id="btn-3d" onclick="setView('3d')">3D</button>
        </div>
        <div id="search-wrap">
          <span class="search-icon">⌕</span>
          <input id="search" type="text" placeholder="Rechercher une table…">
        </div>
        <button class="tb-btn" id="btn-refresh" title="Vider le cache et recharger le graphe">↺ Refresh</button>
        <button class="tb-btn" id="btn-fit" title="Ajuster la vue">⊞ Fit</button>
        <button class="tb-btn" id="btn-layout" title="Réorganiser le graphe">⟳ Layout</button>
        <button class="tb-btn" id="btn-n1" title="N+1 Detective">
          🕵️ N+1 <span id="n1-badge">0</span>
        </button>
        <button class="tb-btn" id="btn-export" title="Exporter en PNG">↗ Export</button>
      </div>
    </div>

    <!-- ─── Filter bar ──────────────────────────────────── -->
    <div id="filters">
      <span class="filter-label">Groupes :</span>
      <div class="filter-chip active" data-group="all">Tous</div>
    </div>

    <!-- ─── Main ────────────────────────────────────────── -->
    <div id="main">
      <div id="cy-container">

        <!-- 2D canvas -->
        <div id="cy"></div>

        <!-- 3D container — always in DOM, toggled via display -->
        <div id="graph-3d">
          <div id="g3d-loading">
            <div class="spin"></div>
            <span>Chargement du moteur 3D…</span>
          </div>
        </div>

        <!-- Empty state -->
        <div id="empty-state" style="display:none">
          <div class="empty-icon">⬡</div>
          <h3>Aucun modèle trouvé</h3>
          <p>Vérifiez que vos modèles Eloquent se trouvent dans <code style="font-family:var(--mono)">app/Models</code> et que <code style="font-family:var(--mono)">APP_ENV=local</code>.</p>
        </div>

        <!-- Graph legend -->
        <div id="legend">
          <h4>Relations</h4>
          <div class="legend-row"><div class="legend-line" style="background:var(--green)"></div> HasOne / HasMany</div>
          <div class="legend-row"><div class="legend-line" style="background:var(--cyan)"></div> HasManyThrough</div>
          <div class="legend-row"><div class="legend-line" style="background:var(--amber)"></div> BelongsTo</div>
          <div class="legend-row"><div class="legend-line" style="background:var(--pink)"></div> BelongsToMany</div>
          <div class="legend-row"><div class="legend-line" style="background:var(--red);height:1px;border-top:1px dashed var(--red)"></div> Morph</div>
        </div>

        <!-- Zoom controls (2D only) -->
        <div id="zoom-controls">
          <div class="zoom-btn" id="zoom-in">+</div>
          <div class="zoom-btn" id="zoom-out">−</div>
          <div class="zoom-btn" id="zoom-fit" title="Ajuster">⊡</div>
        </div>
      </div>

      <!-- ─── Sidebar ──────────────────────────────────── -->
      <div id="sidebar">
        <div id="sidebar-header">
          <div>
            <div id="sidebar-title">—</div>
            <div id="sidebar-subtitle">—</div>
          </div>
          <div class="sidebar-close" id="sidebar-close">✕</div>
        </div>
        <div id="sidebar-tabs">
          <div class="s-tab active" data-tab="columns">Colonnes</div>
          <div class="s-tab" data-tab="relations">Relations</div>
          <div class="s-tab" data-tab="records">Données</div>
        </div>
        <div id="sidebar-body">
          <div class="spinner"><div class="spin"></div> Chargement…</div>
        </div>
      </div>
    </div>
  </div>

  <!-- N+1 Panel -->
  <div id="n1-panel">
    <h3>🕵️ N+1 Detective</h3>
    <div id="n1-content"></div>
    <button class="n1-clear-btn" id="n1-clear">Effacer le rapport</button>
  </div>

  <!-- Toast -->
  <div id="toast"></div>

  <div
    id="laragraph-config"
    data-api="{{ '/' . config('laragraph.route_prefix', 'laragraph') . '/api' }}"
    data-n1-detection="{{ config('laragraph.n1_detection') ? '1' : '0' }}"
    data-ui="{{ e(json_encode(config('laragraph.ui', []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) }}"
    style="display:none"
  ></div>
  <script
    type="module"
    src="{{ $esmSrc }}"
  ></script>
  <script
    defer
    src="{{ $jsSrc }}"
  ></script>
</body>
</html>
