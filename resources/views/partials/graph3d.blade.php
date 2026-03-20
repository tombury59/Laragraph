<script>
// ─── ForceGraph3D engine (3D) ────────────────────────
// Mutable state for 3D mode
const g3d = {
  instance:      null,   // ForceGraph3D instance
  roObserver:    null,   // ResizeObserver
  isReady:       false,  // true once graphData loaded into FG
  hoveredNodeId: null,   // string | null
  nodeObjMap:    new Map(), // id → THREE.Group
  _linkFilterState: null,
};

function exportPNG3D() {
  if (!is3D || !g3d.instance) return false;
  try {
    const renderer = g3d.instance.renderer();
    renderer.render(g3d.instance.scene(), g3d.instance.camera());
    const url = renderer.domElement.toDataURL('image/png');
    Object.assign(document.createElement('a'), { href: url, download: 'laragraph-3d.png' }).click();
    toast('Graphe 3D exporté en PNG');
    return true;
  } catch (e) {
    toast('Export 3D échoué');
    console.error(e);
    return true; // handled
  }
}

// ═══════════════════════════════════════════════════════
//  3D ENGINE
//  Key fixes vs original:
//  1. Stable hover state in g3d object (not on function)
//  2. Proper destroy via .pauseAnimation + DOM removal
//  3. ResizeObserver disconnected on destroy
//  4. nodeObjMap for O(1) object lookups (no forEach scan)
//  5. linkVisibility replaced with linkColor alpha trick
//     (3d-force-graph doesn't have linkVisibility in all versions)
//  6. Force params deferred to onEngineStop for stability
//  7. Label sprites use depthTest:true to avoid z-fighting
//  8. 3D ready flag prevents filter calls on dead instance
// ═══════════════════════════════════════════════════════

function setView(mode) {
  is3D = mode === '3d';
  document.getElementById('btn-2d').classList.toggle('active', !is3D);
  document.getElementById('btn-3d').classList.toggle('active', is3D);

  const cyEl    = document.getElementById('cy');
  const g3dEl   = document.getElementById('graph-3d');
  const zoomEl  = document.getElementById('zoom-controls');

  if (is3D) {
    cyEl.style.display   = 'none';
    g3dEl.style.display  = 'block';
    zoomEl.style.display = 'none';
    init3DGraph();
  } else {
    destroy3DGraph();
    cyEl.style.display   = 'block';
    g3dEl.style.display  = 'none';
    zoomEl.style.display = 'flex';
  }
}

function destroy3DGraph() {
  if (!g3d.instance) return;
  try {
    g3d.instance.pauseAnimation();
    // Remove the canvas ForceGraph3D injected
    const container = document.getElementById('graph-3d');
    while (container.firstChild) container.removeChild(container.firstChild);
    // Re-add the loading overlay for next time
    const loader = document.createElement('div');
    loader.id = 'g3d-loading';
    loader.innerHTML = '<div class="spin"></div><span>Chargement du moteur 3D…</span>';
    container.appendChild(loader);
  } catch {}
  if (g3d.roObserver) { g3d.roObserver.disconnect(); g3d.roObserver = null; }
  g3d.instance      = null;
  g3d.isReady       = false;
  g3d.hoveredNodeId = null;
  g3d.nodeObjMap.clear();
  g3d._linkFilterState = null;
}

// Group palette — deterministic, stable across re-inits
const GROUP_PALETTE = ['#a78bfa','#06b6d4','#22c55e','#f59e0b','#ec4899','#ef4444'];
const _groupColorCache = new Map();
let   _groupColorIdx   = 0;
function colorForGroup(group) {
  const key = String(group ?? 'default');
  if (!_groupColorCache.has(key)) {
    _groupColorCache.set(key, GROUP_PALETTE[_groupColorIdx++ % GROUP_PALETTE.length]);
  }
  return _groupColorCache.get(key);
}

// ─── Label sprite factory ─────────────────────────────
// depthTest:true prevents labels bleeding through nodes;
// renderOrder still ensures they draw after opaque geometry.
function makeLabelSprite(T, title, subtitle, accent) {
  const safeTitle    = String(title ?? '');
  const safeSubtitle = String(subtitle ?? '');
  const W = Math.min(300, Math.max(180, safeTitle.length * 9 + 56));
  const H = 44;

  const canvas = document.createElement('canvas');
  canvas.width = W; canvas.height = H;
  const ctx = canvas.getContext('2d');

  // Background card
  ctx.save();
  ctx.shadowColor = 'rgba(0,0,0,0.6)'; ctx.shadowBlur = 8; ctx.shadowOffsetY = 3;
  const grad = ctx.createLinearGradient(0, 0, 0, H);
  grad.addColorStop(0, '#232339'); grad.addColorStop(1, '#141422');
  ctx.fillStyle = grad;
  roundRect(ctx, 2, 2, W-4, H-4, 9); ctx.fill();
  ctx.restore();

  ctx.lineWidth = 1.5; ctx.strokeStyle = accent;
  roundRect(ctx, 2, 2, W-4, H-4, 9); ctx.stroke();

  // Accent dot
  ctx.fillStyle = accent;
  ctx.beginPath(); ctx.arc(16, 17, 4, 0, Math.PI*2); ctx.fill();

  // Title
  ctx.font = '700 13px system-ui, -apple-system, sans-serif';
  ctx.fillStyle = '#eaeaf7'; ctx.textBaseline = 'middle'; ctx.textAlign = 'left';
  ctx.fillText(clampText(ctx, safeTitle, W-50), 28, 16);

  // Subtitle
  ctx.font = '10px ui-monospace, SFMono-Regular, Consolas, monospace';
  ctx.fillStyle = '#77779a';
  ctx.fillText(clampText(ctx, safeSubtitle, W-50), 28, 30);

  const tex = new T.CanvasTexture(canvas);
  tex.minFilter = T.LinearFilter; tex.magFilter = T.LinearFilter;

  const mat = new T.SpriteMaterial({
    map: tex, transparent: true,
    depthTest: true,
    depthWrite: false,
    sizeAttenuation: true,
  });
  const sprite = new T.Sprite(mat);
  sprite.scale.set(W * 0.028, H * 0.028, 1);
  sprite.renderOrder = 10;
  return sprite;
}

function roundRect(ctx, x, y, w, h, r) {
  if (ctx.roundRect) { ctx.beginPath(); ctx.roundRect(x,y,w,h,r); return; }
  const rr = Math.min(r, Math.min(w,h)/2);
  ctx.beginPath();
  ctx.moveTo(x+rr,y); ctx.arcTo(x+w,y,x+w,y+h,rr);
  ctx.arcTo(x+w,y+h,x,y+h,rr); ctx.arcTo(x,y+h,x,y,rr); ctx.arcTo(x,y,x+w,y,rr);
}

function clampText(ctx, text, maxW) {
  if (!text) return '';
  if (ctx.measureText(text).width <= maxW) return text;
  while (text.length > 1 && ctx.measureText(text+'…').width > maxW) text = text.slice(0,-1);
  return text + '…';
}

// ─── Halo texture cache ───────────────────────────────
const _haloTexCache = new Map();
function getHaloTex(T, accent) {
  if (_haloTexCache.has(accent)) return _haloTexCache.get(accent);
  const sz = 128, c = document.createElement('canvas');
  c.width = c.height = sz;
  const ctx = c.getContext('2d');
  const g = ctx.createRadialGradient(sz/2,sz/2,0, sz/2,sz/2,sz/2);
  g.addColorStop(0.00,'rgba(255,255,255,0.00)');
  g.addColorStop(0.25,'rgba(255,255,255,0.22)');
  g.addColorStop(0.55,'rgba(255,255,255,0.07)');
  g.addColorStop(1.00,'rgba(255,255,255,0.00)');
  ctx.fillStyle = g; ctx.fillRect(0,0,sz,sz);
  const tex = new T.CanvasTexture(c);
  tex.minFilter = T.LinearFilter; tex.magFilter = T.LinearFilter;
  _haloTexCache.set(accent, tex);
  return tex;
}

// ─── Sphere geometry cache ────────────────────────────
const _sphereGeomCache = new Map();
function getSphereGeom(T, radius) {
  const key = radius.toFixed(2);
  if (!_sphereGeomCache.has(key)) _sphereGeomCache.set(key, new T.SphereGeometry(radius, 20, 16));
  return _sphereGeomCache.get(key);
}

// ─── Set 3D node visual state ─────────────────────────
// opacity: 0..1, highlight: bool
function setNodeVisual(nodeId, opacity, highlight) {
  const obj = g3d.nodeObjMap.get(String(nodeId));
  if (!obj) return;
  const { sphere, halo, label } = obj.userData;
  if (sphere?.material) {
    sphere.material.transparent = opacity < 1;
    sphere.material.opacity     = opacity;
    sphere.material.emissiveIntensity = highlight ? 0.60 : (opacity < 0.5 ? 0.05 : 0.22);
    sphere.material.needsUpdate = true;
  }
  if (halo?.material) {
    halo.material.opacity     = highlight ? 0.65 : (opacity < 0.5 ? 0.04 : 0.32);
    halo.material.needsUpdate = true;
  }
  if (label?.material) {
    label.material.opacity     = opacity < 0.5 ? 0.06 : 1;
    label.material.needsUpdate = true;
  }
  const s = highlight ? 1.08 : 1;
  obj.scale.set(s, s, s);
}

// ─── Apply current search + group filters to 3D ───────
function apply3DFilters() {
  if (!g3d.instance || !g3d.isReady) return;
  const term    = activeSearch;
  const fg      = g3d.instance;
  const data    = fg.graphData();
  if (!data) return;
  const { nodes, links } = data;

  const groupOk = n => activeGroup === 'all' || String(n.group ?? '') === String(activeGroup);
  const termOk  = n => !term || String(n.name ?? '').toLowerCase().includes(term) || String(n.table ?? '').toLowerCase().includes(term);
  const hovId   = g3d.hoveredNodeId;

  // Build set of nodes currently connected to hovered node
  let hovConnected = null;
  if (hovId) {
    hovConnected = new Set([hovId]);
    links.forEach(l => {
      const sid = String((typeof l.source === 'object' ? l.source?.id : l.source) ?? '');
      const tid = String((typeof l.target === 'object' ? l.target?.id : l.target) ?? '');
      if (sid === hovId) hovConnected.add(tid);
      if (tid === hovId) hovConnected.add(sid);
    });
  }

  nodes.forEach(n => {
    const nid     = String(n.id);
    const obj     = g3d.nodeObjMap.get(nid);
    if (!obj) return;

    if (!groupOk(n)) { obj.visible = false; return; }
    obj.visible = true;

    const isHov     = nid === hovId;
    const inHovConn = hovConnected ? hovConnected.has(nid) : true;
    const inSearch  = termOk(n);

    const dim = (!inHovConn && !!hovId) || (!inSearch && !!term);
    setNodeVisual(nid, dim ? 0.08 : 1, isHov);
  });

  // Link visibility: use color alpha via linkColor callback.
  g3d._linkFilterState = { hovId, hovConnected, term, groupOk, termOk, nodes };
  fg.linkColor(link => {
    const state = g3d._linkFilterState;
    if (!state) return link.color || '#5e5e7a';

    const nodesArr = state.nodes;
    const src = typeof link.source === 'object' ? link.source : nodesArr.find(n => String(n.id) === String(link.source));
    const tgt = typeof link.target === 'object' ? link.target : nodesArr.find(n => String(n.id) === String(link.target));
    if (!src || !tgt) return link.color || '#5e5e7a';

    // Hide inter-group links when filtering by group
    if (!state.groupOk(src) || !state.groupOk(tgt)) return 'rgba(0,0,0,0)';

    // Hover: only show directly connected links
    if (state.hovId) {
      const sid = String(src.id); const tid = String(tgt.id);
      if (sid !== state.hovId && tid !== state.hovId) return 'rgba(0,0,0,0)';
    }

    // Search: hide links not connected to any search hit
    if (state.term && !state.termOk(src) && !state.termOk(tgt)) return 'rgba(0,0,0,0)';

    return link.color || '#5e5e7a';
  });
}

// ─── Main 3D init ─────────────────────────────────────
function init3DGraph() {
  if (!graphData) return;

  // Wait until ForceGraph3D is available (loaded via ESM module)
  if (!window.ForceGraph3D || !window.THREE) {
    setTimeout(init3DGraph, 80);
    return;
  }

  destroy3DGraph();

  const T         = window.THREE;
  const container = document.getElementById('graph-3d');

  // Show loading overlay
  const loader = document.getElementById('g3d-loading');
  if (loader) { loader.classList.remove('hidden'); loader.style.display = 'flex'; }

  const gData = {
    nodes: graphData.nodes.map(n => ({
      id:    n.id,
      name:  n.label,
      table: n.table,
      group: n.group,
      val:   Math.max(1, graphData.edges.filter(e => e.source === n.id || e.target === n.id).length),
    })),
    links: graphData.edges.map(e => ({
      source:      e.source,
      target:      e.target,
      label:       e.label,
      cardinality: e.cardinality,
      color:       EDGE_COLORS[e.label] || '#5e5e7a',
    })),
  };

  // Build the instance
  const fg = window.ForceGraph3D({ antialias: true, alpha: false })(container);
  g3d.instance = fg;

  fg.backgroundColor('#0e0e14')
    .graphData(gData)
    .nodeVal('val')
    .nodeColor(() => '#1e1e2e')
    .nodeOpacity(1)

    // Custom node objects
    .nodeThreeObject(node => {
      const accent = colorForGroup(node.group);
      const degree = Math.max(1, Number(node.val ?? 1));
      const radius = 0.55 + Math.min(0.55, Math.log(degree + 1) * 0.17);

      const group = new T.Group();

      // Sphere
      const sphere = new T.Mesh(
        getSphereGeom(T, radius),
        new T.MeshStandardMaterial({
          color: '#1e1e2e', roughness: 0.40, metalness: 0.20,
          emissive: new T.Color(accent), emissiveIntensity: 0.22,
        })
      );
      group.add(sphere);

      // Halo
      const halo = new T.Sprite(new T.SpriteMaterial({
        map: getHaloTex(T, accent),
        color: new T.Color(accent),
        transparent: true, blending: T.AdditiveBlending,
        depthWrite: false, opacity: 0.32,
      }));
      const hs = radius * 3.2;
      halo.scale.set(hs, hs, 1);
      halo.renderOrder = 5;
      group.add(halo);

      // Label
      const label = makeLabelSprite(T, node.name, node.table, accent);
      label.position.set(0, radius * 2.0, 0);
      group.add(label);

      group.userData = { sphere, halo, label, accent, baseRadius: radius };

      // Register in map for O(1) access
      g3d.nodeObjMap.set(String(node.id), group);

      return group;
    })
    .nodeThreeObjectExtend(false)

    // Links
    .linkColor(link => link.color || '#5e5e7a')
    .linkOpacity(0.45)
    .linkWidth(link => link.cardinality === 'N:N' ? 0.7 : 0.25)
    .linkDirectionalArrowLength(1.1)
    .linkDirectionalArrowRelPos(1)
    .linkDirectionalArrowColor(link => link.color || '#5e5e7a')
    .linkDirectionalParticles(link => link.cardinality === 'N:N' ? 2 : 1)
    .linkDirectionalParticleWidth(0.6)
    .linkDirectionalParticleColor(link => link.color || '#a78bfa')
    .linkDirectionalParticleSpeed(0.0035)
    .linkCurvature(0.12)

    // Interactions
    .onNodeClick(node => {
      const nd = graphData.nodes.find(n => n.id === node.id);
      if (nd) openSidebar(nd);
    })
    .onNodeHover(node => {
      container.style.cursor = node ? 'pointer' : 'grab';
      g3d.hoveredNodeId = node ? String(node.id) : null;
      apply3DFilters();
    })
    .onBackgroundClick(() => closeSidebar())

    // Ready state
    .onEngineStop(() => {
      if (!g3d.isReady) {
        g3d.isReady = true;

        // Hide loading overlay
        if (loader) { loader.classList.add('hidden'); setTimeout(() => { loader.style.display = 'none'; }, 400); }

        // Apply current filter state
        apply3DFilters();
      }
    });

  // Tune D3 forces
  try {
    const charge = fg.d3Force('charge');
    if (charge?.strength) charge.strength(-120);
    const link = fg.d3Force('link');
    if (link) {
      if (link.distance) link.distance(l => l?.cardinality === 'N:N' ? 60 : 40);
      if (link.strength) link.strength(0.6);
    }
    fg.d3VelocityDecay(0.38);
  } catch {}

  // Lighting
  try {
    const scene = fg.scene();
    if (!scene.children.some(o => o.isAmbientLight || o.isDirectionalLight)) {
      scene.add(new T.AmbientLight(0xffffff, 0.65));
      const key = new T.DirectionalLight(0xffffff, 0.85);
      key.position.set(40, 60, 20);
      scene.add(key);
      const rim = new T.PointLight(0xa78bfa, 0.9, 250);
      rim.position.set(-60, 20, -40);
      scene.add(rim);
    }
  } catch {}

  // Fit to container
  try {
    fg.width(container.offsetWidth).height(container.offsetHeight);
  } catch {}

  // Responsive resize
  g3d.roObserver = new ResizeObserver(() => {
    if (g3d.instance) {
      try { g3d.instance.width(container.offsetWidth).height(container.offsetHeight); } catch {}
    }
  });
  g3d.roObserver.observe(container);
}

</script>
