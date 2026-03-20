// LaraGraph frontend (2D + 3D engines)
// This file is published to public/vendor/laragraph/js/laragraph.js

const _cfgEl = document.getElementById('laragraph-config');
function _safeJsonParse(str) {
  if (typeof str !== 'string' || !str.trim()) return null;
  try {
    return JSON.parse(str);
  } catch {
    return null;
  }
}

const LaraGraphConfig = window.LaraGraphConfig || {
  api: _cfgEl?.dataset?.api,
  n1Detection: (_cfgEl?.dataset?.n1Detection ?? '') === '1' || (_cfgEl?.dataset?.n1Detection ?? '') === 'true',
  ui: _safeJsonParse(_cfgEl?.dataset?.ui) || {},
};
const API = LaraGraphConfig.api || '/laragraph/api';

const UI = (LaraGraphConfig && typeof LaraGraphConfig === 'object' ? LaraGraphConfig.ui : null) || {};
const UI2D = UI.graph2d || UI.graph2D || {};
const UI3D = UI.graph3d || UI.graph3D || {};

const _uiNum = (value, fallback) => {
  const n = typeof value === 'number' ? value : Number(value);
  return Number.isFinite(n) ? n : fallback;
};
const _uiBool = (value, fallback) => (typeof value === 'boolean' ? value : fallback);
const _uiStr = (value, fallback) => (typeof value === 'string' && value.length ? value : fallback);

let cy = null;
let graphData = null;
let currentNode = null;
let currentTab = 'columns';
let activeGroup = 'all';
let activeSearch = '';
let tableCache = {};
let n1Data = {};

// Data Inspector options
const DEFAULT_RECORD_LIMIT_OPTIONS = [10, 25, 50, 100, 200];
const _lsGetInt = (key, fallback) => {
  try {
    const v = Number(localStorage.getItem(key));
    return Number.isFinite(v) && v > 0 ? v : fallback;
  } catch {
    return fallback;
  }
};
const _lsSetInt = (key, value) => {
  try {
    localStorage.setItem(key, String(value));
  } catch {}
};

const INSPECTOR_LIMIT_OPTIONS =
  Array.isArray(UI.inspector_limit_options || UI.inspectorLimitOptions) && (UI.inspector_limit_options || UI.inspectorLimitOptions).length
    ? (UI.inspector_limit_options || UI.inspectorLimitOptions)
        .map(n => (typeof n === 'number' ? n : Number(n)))
        .filter(n => Number.isFinite(n) && n > 0)
    : DEFAULT_RECORD_LIMIT_OPTIONS;

let recordsLimit = _lsGetInt('laragraph.recordsLimit', _uiNum(UI.inspector_limit, 10));
if (!INSPECTOR_LIMIT_OPTIONS.includes(recordsLimit)) {
  recordsLimit = INSPECTOR_LIMIT_OPTIONS[0] || 10;
}

let recordsPage = 1;

let is3D = false;

// ─── Edge color map (configurable) ────────────────────
const DEFAULT_EDGE_COLORS = {
  HasOne: '#22c55e',
  HasMany: '#22c55e',
  HasOneThrough: '#06b6d4',
  HasManyThrough: '#06b6d4',
  BelongsTo: '#f59e0b',
  BelongsToMany: '#ec4899',
  MorphTo: '#ef4444',
  MorphOne: '#ef4444',
  MorphMany: '#ef4444',
  MorphToMany: '#ef4444',
};
const EDGE_COLORS = {
  ...DEFAULT_EDGE_COLORS,
  ...((UI.edge_colors || UI.edgeColors) ?? {}),
};

const DEFAULT_GROUP_PALETTE = ['#a78bfa', '#06b6d4', '#22c55e', '#f59e0b', '#ec4899', '#ef4444'];
const GROUP_PALETTE =
  Array.isArray(UI.group_palette || UI.groupPalette) && (UI.group_palette || UI.groupPalette).length
    ? (UI.group_palette || UI.groupPalette)
    : DEFAULT_GROUP_PALETTE;

// 3D material tuning (used in setNodeVisual)
const UI3D_NODE_EMISSIVE_BASE = _uiNum(UI3D.node_emissive_intensity, 0.22);
const UI3D_NODE_EMISSIVE_DIM = _uiNum(UI3D.node_emissive_intensity_dim, 0.05);
const UI3D_NODE_EMISSIVE_HOVER = _uiNum(UI3D.node_emissive_intensity_hover, 0.6);
const UI3D_HALO_OPACITY_BASE = _uiNum(UI3D.halo_opacity, 0.32);
const UI3D_HALO_OPACITY_DIM = _uiNum(UI3D.halo_opacity_dim, 0.04);
const UI3D_HALO_OPACITY_HOVER = _uiNum(UI3D.halo_opacity_hover, 0.65);
const UI3D_HOVER_SCALE = _uiNum(UI3D.node_hover_scale, 1.08);

if (typeof cytoscapeFcose !== 'undefined') cytoscape.use(cytoscapeFcose);

// ──────────────────────────────────────────────────────
// 2D ENGINE (Cytoscape)
// ──────────────────────────────────────────────────────
function initCytoscape() {
  cy = cytoscape({
    container: document.getElementById('cy'),
    elements: [],
    style: buildCytoscapeStyle(),
    layout: { name: 'preset' },
    minZoom: 0.08,
    maxZoom: 3,
    userZoomingEnabled: true,
    userPanningEnabled: true,
    boxSelectionEnabled: false,
  });

  cy.on('mouseover', 'node', e => highlightNode(e.target));
  cy.on('mouseout', 'node', () => resetHighlight());
  cy.on('tap', 'node', e => {
    zoomToNode2D(e.target);
    openSidebar(e.target.data());
  });
  cy.on('tap', evt => {
    if (evt.target === cy) closeSidebar();
  });
}

function zoomToNode2D(node, duration = 450) {
  if (!cy || !node) return;
  try {
    const minZoomIn = 1.4;
    const targetZoom = Math.min(cy.maxZoom(), Math.max(cy.zoom(), minZoomIn));
    cy.animate(
      {
        center: { eles: node },
        zoom: targetZoom,
      },
      {
        duration,
        easing: 'ease-in-out',
      }
    );
  } catch {}
}

function buildCytoscapeStyle() {
  return [
    {
      selector: 'node',
      style: {
        shape: 'roundrectangle',
        width: _uiNum(UI2D.node_width, 102),
        height: _uiNum(UI2D.node_height, 36),
        'background-color': _uiStr(UI2D.node_color, '#1e1e2e'),
        'border-color': _uiStr(UI2D.node_border_color, '#3a3a52'),
        'border-width': 1,
        label: 'data(label)',
        color: _uiStr(UI2D.node_text_color, '#e2e2f0'),
        'font-size': '12px',
        'font-weight': '600',
        'font-family': '-apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
        'text-valign': 'center',
        'text-halign': 'center',
        'text-wrap': 'ellipsis',
        'text-max-width': 120,
        'transition-property': 'background-color, border-color, border-width, opacity',
        'transition-duration': '0.15s',
      },
    },
    { selector: 'node[?hasSoftDeletes]', style: { 'border-style': 'dashed', 'border-color': '#5e5e7a' } },
    {
      selector: 'node.highlighted',
      style: { 'background-color': '#26263a', 'border-color': '#7c3aed', 'border-width': 2 },
    },
    { selector: 'node.dimmed', style: { opacity: 0.15 } },
    {
      selector: 'node.n1-flagged',
      style: { 'border-color': '#ef4444', 'border-width': 2, 'background-color': '#2a1a1a' },
    },
    {
      selector: 'node.search-match',
      style: { 'border-color': '#f59e0b', 'border-width': 2, 'background-color': '#2a2010' },
    },
    {
      selector: 'edge',
      style: {
        'curve-style': 'bezier',
        'target-arrow-shape': 'triangle',
        'target-arrow-color': 'data(color)',
        'line-color': 'data(color)',
        width: _uiNum(UI2D.edge_width, 1.5),
        label: 'data(label)',
        'font-size': '10px',
        'font-family': '"JetBrains Mono", monospace',
        color: 'data(color)',
        'text-background-color': _uiStr(UI2D.edge_label_bg, '#0e0e14'),
        'text-background-opacity': 0.85,
        'text-background-padding': '2px',
        opacity: _uiNum(UI2D.edge_opacity, 0.6),
        'transition-property': 'opacity',
        'transition-duration': '0.15s',
      },
    },
    {
      selector:
        'edge[label="MorphTo"], edge[label="MorphOne"], edge[label="MorphMany"], edge[label="MorphToMany"]',
      style: { 'line-style': 'dashed', 'line-dash-pattern': [6, 3] },
    },
    { selector: 'edge.highlighted', style: { opacity: 1, width: 2.5 } },
    { selector: 'edge.dimmed', style: { opacity: 0.04 } },
  ];
}

function renderGraph(nodes, edges) {
  const elements = [];
  nodes.forEach(n =>
    elements.push({
      group: 'nodes',
      data: {
        id: n.id,
        label: n.label,
        class: n.class,
        table: n.table,
        group: n.group,
        primaryKey: n.primary_key,
        timestamps: n.timestamps,
        hasSoftDeletes: n.soft_deletes,
        columns: n.columns,
      },
      position: n.pos,
    })
  );

  const nodeIds = new Set(nodes.map(n => n.id));
  edges.forEach(e => {
    if (!e.source || !e.target) return;
    if (!nodeIds.has(e.source) || !nodeIds.has(e.target)) return;
    if (e.source === e.target) return;
    elements.push({
      group: 'edges',
      data: {
        id: e.id,
        source: e.source,
        target: e.target,
        label: e.label,
        method: e.method,
        foreignKey: e.foreign_key,
        color: EDGE_COLORS[e.label] || '#5e5e7a',
        cardinality: e.cardinality,
      },
    });
  });

  cy.add(elements);
  if (nodes.length === 0) showEmptyState('Aucun modèle Eloquent trouvé dans <code>app/Models</code>.');
}

function runForceLayout() {
  try {
    cy.layout({
      name: 'fcose',
      animate: true,
      animationDuration: 1200,
      animationEasing: 'ease-out-cubic',
      randomize: true,
      fit: true,
      padding: 80,
      nodeRepulsion: 8500,
      nodeOverlap: 10,
      idealEdgeLength: 200,
      edgeElasticity: 0.1,
      nestingFactor: 0.1,
      gravity: 0.25,
      gravityRange: 3.8,
      numIter: 2500,
      tile: true,
      tilingPaddingVertical: 40,
      tilingPaddingHorizontal: 40,
      nodeSeparation: 120,
    }).run();
  } catch {
    cy.layout({
      name: 'cose',
      animate: true,
      animationDuration: 1000,
      randomize: true,
      nodeRepulsion: () => 450000,
      nodeOverlap: 4,
      idealEdgeLength: () => 220,
      edgeElasticity: () => 0.1,
      gravity: 0.4,
      numIter: 2000,
      padding: 80,
      fit: true,
      componentSpacing: 120,
    }).run();
  }
}

function highlightNode(node) {
  const connectedEdges = node.connectedEdges();
  cy.elements().addClass('dimmed').removeClass('highlighted');
  node.removeClass('dimmed').addClass('highlighted');
  connectedEdges.removeClass('dimmed').addClass('highlighted');
  connectedEdges.connectedNodes().removeClass('dimmed').addClass('highlighted');
}

function resetHighlight() {
  cy.elements().removeClass('dimmed highlighted');
}

function applySearch2D() {
  cy.nodes().removeClass('search-match');
  if (activeSearch) {
    cy.nodes().forEach(node => {
      const label = (node.data('label') || '').toLowerCase();
      const table = (node.data('table') || '').toLowerCase();
      if (label.includes(activeSearch) || table.includes(activeSearch)) node.addClass('search-match');
    });
  }
}

function applyGroupFilter2D() {
  const group = activeGroup;
  if (group === 'all') {
    cy.nodes().style('display', 'element');
    cy.edges().style('display', 'element');
    return;
  }

  cy.nodes().forEach(n => n.style('display', n.data('group') === group ? 'element' : 'none'));
  cy.edges().forEach(e => {
    const show =
      cy.getElementById(e.data('source')).style('display') !== 'none' &&
      cy.getElementById(e.data('target')).style('display') !== 'none';
    e.style('display', show ? 'element' : 'none');
  });
}

// ──────────────────────────────────────────────────────
// 3D ENGINE (3d-force-graph + three)
// ──────────────────────────────────────────────────────
const g3d = {
  instance: null,
  roObserver: null,
  isReady: false,
  hoveredNodeId: null,
  nodeObjMap: new Map(),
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
    return true;
  }
}

function setView(mode) {
  is3D = mode === '3d';
  document.getElementById('btn-2d').classList.toggle('active', !is3D);
  document.getElementById('btn-3d').classList.toggle('active', is3D);

  const cyEl = document.getElementById('cy');
  const g3dEl = document.getElementById('graph-3d');
  const zoomEl = document.getElementById('zoom-controls');

  if (is3D) {
    cyEl.style.display = 'none';
    g3dEl.style.display = 'block';
    zoomEl.style.display = 'none';
    init3DGraph();
  } else {
    destroy3DGraph();
    cyEl.style.display = 'block';
    g3dEl.style.display = 'none';
    zoomEl.style.display = 'flex';
  }
}

function destroy3DGraph() {
  if (!g3d.instance) return;
  try {
    g3d.instance.pauseAnimation();
    const container = document.getElementById('graph-3d');
    while (container.firstChild) container.removeChild(container.firstChild);

    const loader = document.createElement('div');
    loader.id = 'g3d-loading';
    loader.innerHTML = '<div class="spin"></div><span>Chargement du moteur 3D…</span>';
    container.appendChild(loader);
  } catch {}

  if (g3d.roObserver) {
    g3d.roObserver.disconnect();
    g3d.roObserver = null;
  }

  g3d.instance = null;
  g3d.isReady = false;
  g3d.hoveredNodeId = null;
  g3d.nodeObjMap.clear();
  g3d._linkFilterState = null;
}

const _groupColorCache = new Map();
let _groupColorIdx = 0;
function colorForGroup(group) {
  const key = String(group ?? 'default');
  if (!_groupColorCache.has(key)) {
    _groupColorCache.set(key, GROUP_PALETTE[_groupColorIdx++ % GROUP_PALETTE.length]);
  }
  return _groupColorCache.get(key);
}

function makeLabelSprite(T, title, subtitle, accent) {
  const safeTitle = String(title ?? '');
  const safeSubtitle = String(subtitle ?? '');
  const W = Math.min(300, Math.max(180, safeTitle.length * 9 + 56));
  const H = 44;

  const canvas = document.createElement('canvas');
  canvas.width = W;
  canvas.height = H;
  const ctx = canvas.getContext('2d');

  ctx.save();
  ctx.shadowColor = 'rgba(0,0,0,0.6)';
  ctx.shadowBlur = 8;
  ctx.shadowOffsetY = 3;
  const grad = ctx.createLinearGradient(0, 0, 0, H);
  grad.addColorStop(0, '#232339');
  grad.addColorStop(1, '#141422');
  ctx.fillStyle = grad;
  roundRect(ctx, 2, 2, W - 4, H - 4, 9);
  ctx.fill();
  ctx.restore();

  ctx.lineWidth = 1.5;
  ctx.strokeStyle = accent;
  roundRect(ctx, 2, 2, W - 4, H - 4, 9);
  ctx.stroke();

  ctx.fillStyle = accent;
  ctx.beginPath();
  ctx.arc(16, 17, 4, 0, Math.PI * 2);
  ctx.fill();

  ctx.font = '700 13px system-ui, -apple-system, sans-serif';
  ctx.fillStyle = '#eaeaf7';
  ctx.textBaseline = 'middle';
  ctx.textAlign = 'left';
  ctx.fillText(clampText(ctx, safeTitle, W - 50), 28, 16);

  ctx.font = '10px ui-monospace, SFMono-Regular, Consolas, monospace';
  ctx.fillStyle = '#77779a';
  ctx.fillText(clampText(ctx, safeSubtitle, W - 50), 28, 30);

  const tex = new T.CanvasTexture(canvas);
  tex.minFilter = T.LinearFilter;
  tex.magFilter = T.LinearFilter;

  const mat = new T.SpriteMaterial({
    map: tex,
    transparent: true,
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
  if (ctx.roundRect) {
    ctx.beginPath();
    ctx.roundRect(x, y, w, h, r);
    return;
  }
  const rr = Math.min(r, Math.min(w, h) / 2);
  ctx.beginPath();
  ctx.moveTo(x + rr, y);
  ctx.arcTo(x + w, y, x + w, y + h, rr);
  ctx.arcTo(x + w, y + h, x, y + h, rr);
  ctx.arcTo(x, y + h, x, y, rr);
  ctx.arcTo(x, y, x + w, y, rr);
}

function clampText(ctx, text, maxW) {
  if (!text) return '';
  if (ctx.measureText(text).width <= maxW) return text;
  while (text.length > 1 && ctx.measureText(text + '…').width > maxW) text = text.slice(0, -1);
  return text + '…';
}

const _haloTexCache = new Map();
function getHaloTex(T, accent) {
  if (_haloTexCache.has(accent)) return _haloTexCache.get(accent);
  const sz = 128;
  const c = document.createElement('canvas');
  c.width = c.height = sz;
  const ctx = c.getContext('2d');
  const g = ctx.createRadialGradient(sz / 2, sz / 2, 0, sz / 2, sz / 2, sz / 2);
  g.addColorStop(0.0, 'rgba(255,255,255,0.00)');
  g.addColorStop(0.25, 'rgba(255,255,255,0.22)');
  g.addColorStop(0.55, 'rgba(255,255,255,0.07)');
  g.addColorStop(1.0, 'rgba(255,255,255,0.00)');
  ctx.fillStyle = g;
  ctx.fillRect(0, 0, sz, sz);
  const tex = new T.CanvasTexture(c);
  tex.minFilter = T.LinearFilter;
  tex.magFilter = T.LinearFilter;
  _haloTexCache.set(accent, tex);
  return tex;
}

const _sphereGeomCache = new Map();
function getSphereGeom(T, radius) {
  const key = radius.toFixed(2);
  if (!_sphereGeomCache.has(key)) _sphereGeomCache.set(key, new T.SphereGeometry(radius, 20, 16));
  return _sphereGeomCache.get(key);
}

function setNodeVisual(nodeId, opacity, highlight) {
  const obj = g3d.nodeObjMap.get(String(nodeId));
  if (!obj) return;
  const { sphere, halo, label } = obj.userData;

  if (sphere?.material) {
    sphere.material.transparent = opacity < 1;
    sphere.material.opacity = opacity;
    sphere.material.emissiveIntensity = highlight
      ? UI3D_NODE_EMISSIVE_HOVER
      : opacity < 0.5
        ? UI3D_NODE_EMISSIVE_DIM
        : UI3D_NODE_EMISSIVE_BASE;
    sphere.material.needsUpdate = true;
  }

  if (halo?.material) {
    halo.material.opacity = highlight
      ? UI3D_HALO_OPACITY_HOVER
      : opacity < 0.5
        ? UI3D_HALO_OPACITY_DIM
        : UI3D_HALO_OPACITY_BASE;
    halo.material.needsUpdate = true;
  }

  if (label?.material) {
    label.material.opacity = opacity < 0.5 ? 0.06 : 1;
    label.material.needsUpdate = true;
  }

  const s = highlight ? UI3D_HOVER_SCALE : 1;
  obj.scale.set(s, s, s);
}

function apply3DFilters() {
  if (!g3d.instance || !g3d.isReady) return;
  const term = activeSearch;
  const fg = g3d.instance;
  const data = fg.graphData();
  if (!data) return;
  const { nodes, links } = data;

  const groupOk = n => activeGroup === 'all' || String(n.group ?? '') === String(activeGroup);
  const termOk = n =>
    !term ||
    String(n.name ?? '').toLowerCase().includes(term) ||
    String(n.table ?? '').toLowerCase().includes(term);
  const hovId = g3d.hoveredNodeId;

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
    const nid = String(n.id);
    const obj = g3d.nodeObjMap.get(nid);
    if (!obj) return;

    if (!groupOk(n)) {
      obj.visible = false;
      return;
    }
    obj.visible = true;

    const isHov = nid === hovId;
    const inHovConn = hovConnected ? hovConnected.has(nid) : true;
    const inSearch = termOk(n);

    const dim = (!inHovConn && !!hovId) || (!inSearch && !!term);
    setNodeVisual(nid, dim ? 0.08 : 1, isHov);
  });

  g3d._linkFilterState = { hovId, term, groupOk, termOk, nodes };
  fg.linkColor(link => {
    const state = g3d._linkFilterState;
    if (!state) return link.color || '#5e5e7a';

    const nodesArr = state.nodes;
    const src = typeof link.source === 'object' ? link.source : nodesArr.find(n => String(n.id) === String(link.source));
    const tgt = typeof link.target === 'object' ? link.target : nodesArr.find(n => String(n.id) === String(link.target));
    if (!src || !tgt) return link.color || '#5e5e7a';

    if (!state.groupOk(src) || !state.groupOk(tgt)) return 'rgba(0,0,0,0)';

    if (state.hovId) {
      const sid = String(src.id);
      const tid = String(tgt.id);
      if (sid !== state.hovId && tid !== state.hovId) return 'rgba(0,0,0,0)';
    }

    if (state.term && !state.termOk(src) && !state.termOk(tgt)) return 'rgba(0,0,0,0)';

    return link.color || '#5e5e7a';
  });
}

function init3DGraph() {
  if (!graphData) return;

  if (!window.ForceGraph3D || !window.THREE) {
    setTimeout(init3DGraph, 80);
    return;
  }

  destroy3DGraph();

  const T = window.THREE;
  const container = document.getElementById('graph-3d');

  const loader = document.getElementById('g3d-loading');
  if (loader) {
    loader.classList.remove('hidden');
    loader.style.display = 'flex';
  }

  const gData = {
    nodes: graphData.nodes.map(n => ({
      id: n.id,
      name: n.label,
      table: n.table,
      group: n.group,
      val: Math.max(1, graphData.edges.filter(e => e.source === n.id || e.target === n.id).length),
    })),
    links: graphData.edges.map(e => ({
      source: e.source,
      target: e.target,
      label: e.label,
      cardinality: e.cardinality,
      color: EDGE_COLORS[e.label] || '#5e5e7a',
    })),
  };

  const fg = window.ForceGraph3D({ antialias: true, alpha: false })(container);
  g3d.instance = fg;

  const bg = _uiStr(UI3D.background_color, '#0e0e14');
  const nodeBaseColor = _uiStr(UI3D.node_color, '#1e1e2e');
  const nodeOpacity = _uiNum(UI3D.node_opacity, 1);
  const linkOpacity = _uiNum(UI3D.link_opacity, 0.45);
  const linkWidth = _uiNum(UI3D.link_width, 0.25);
  const linkWidthNN = _uiNum(UI3D.link_width_n_n, 0.7);
  const arrowLen = _uiNum(UI3D.arrow_length, 1.1);
  const arrowRel = _uiNum(UI3D.arrow_rel_pos, 1);
  const particleWidth = _uiNum(UI3D.particle_width, 0.6);
  const particleColor = _uiStr(UI3D.particle_color, '#a78bfa');
  const particleSpeed = _uiNum(UI3D.particle_speed, 0.0035);
  const curvature = _uiNum(UI3D.curvature, 0.12);
  const particlesDefault = Math.max(0, Math.round(_uiNum(UI3D.particles, 1)));
  const particlesNN = Math.max(0, Math.round(_uiNum(UI3D.particles_n_n, 2)));
  const labelEnabled = _uiBool(UI3D.label_enabled, true);
  const labelOffset = _uiNum(UI3D.label_offset, 2.0);
  const haloScale = _uiNum(UI3D.halo_scale, 3.2);
  const emissiveIntensity = _uiNum(UI3D.node_emissive_intensity, 0.22);

  fg.backgroundColor(bg)
    .graphData(gData)
    .nodeVal('val')
    .nodeColor(() => nodeBaseColor)
    .nodeOpacity(nodeOpacity)
    .nodeThreeObject(node => {
      const accent = colorForGroup(node.group);
      const degree = Math.max(1, Number(node.val ?? 1));
      const fixed = UI3D.node_radius_fixed;
      const fixedRadius = typeof fixed === 'number' ? fixed : Number(fixed);
      const radius =
        Number.isFinite(fixedRadius) && fixedRadius > 0
          ? fixedRadius
          : _uiNum(UI3D.node_radius_base, 0.55) +
            Math.min(
              _uiNum(UI3D.node_radius_max_bonus, 0.55),
              Math.log(degree + 1) * _uiNum(UI3D.node_radius_degree_scale, 0.17)
            );

      const group = new T.Group();

      const sphere = new T.Mesh(
        getSphereGeom(T, radius),
        new T.MeshStandardMaterial({
          color: nodeBaseColor,
          roughness: 0.4,
          metalness: 0.2,
          emissive: new T.Color(accent),
          emissiveIntensity,
        })
      );
      group.add(sphere);

      const halo = new T.Sprite(
        new T.SpriteMaterial({
          map: getHaloTex(T, accent),
          color: new T.Color(accent),
          transparent: true,
          blending: T.AdditiveBlending,
          depthWrite: false,
          opacity: UI3D_HALO_OPACITY_BASE,
        })
      );
      const hs = radius * haloScale;
      halo.scale.set(hs, hs, 1);
      halo.renderOrder = 5;
      group.add(halo);

      let label = null;
      if (labelEnabled) {
        label = makeLabelSprite(T, node.name, node.table, accent);
        label.position.set(0, radius * labelOffset, 0);
        group.add(label);
      }

      group.userData = { sphere, halo, label, accent, baseRadius: radius };
      g3d.nodeObjMap.set(String(node.id), group);

      return group;
    })
    .nodeThreeObjectExtend(false)
    .linkColor(link => link.color || '#5e5e7a')
    .linkOpacity(linkOpacity)
    .linkWidth(link => (link.cardinality === 'N:N' ? linkWidthNN : linkWidth))
    .linkDirectionalArrowLength(arrowLen)
    .linkDirectionalArrowRelPos(arrowRel)
    .linkDirectionalArrowColor(link => link.color || '#5e5e7a')
    .linkDirectionalParticles(link => (link.cardinality === 'N:N' ? particlesNN : particlesDefault))
    .linkDirectionalParticleWidth(particleWidth)
    .linkDirectionalParticleColor(link => link.color || particleColor)
    .linkDirectionalParticleSpeed(particleSpeed)
    .linkCurvature(curvature)
    .onNodeClick(node => {
      focusNode3D(node);
      const nd = graphData.nodes.find(n => n.id === node.id);
      if (nd) openSidebar(nd);
    })
    .onNodeHover(node => {
      container.style.cursor = node ? 'pointer' : 'grab';
      g3d.hoveredNodeId = node ? String(node.id) : null;
      apply3DFilters();
    })
    .onBackgroundClick(() => closeSidebar())
    .onEngineStop(() => {
      if (!g3d.isReady) {
        g3d.isReady = true;
        if (loader) {
          loader.classList.add('hidden');
          setTimeout(() => {
            loader.style.display = 'none';
          }, 400);
        }
        apply3DFilters();
      }
    });

  try {
    const charge = fg.d3Force('charge');
    if (charge?.strength) charge.strength(_uiNum(UI3D.force_charge_strength, -120));

    const link = fg.d3Force('link');
    if (link) {
      if (link.distance)
        link.distance(l =>
          l?.cardinality === 'N:N'
            ? _uiNum(UI3D.force_link_distance_n_n, 60)
            : _uiNum(UI3D.force_link_distance, 40)
        );
      if (link.strength) link.strength(_uiNum(UI3D.force_link_strength, 0.6));
    }
    fg.d3VelocityDecay(_uiNum(UI3D.velocity_decay, 0.38));
  } catch {}

  try {
    const scene = fg.scene();
    if (!scene.children.some(o => o.isAmbientLight || o.isDirectionalLight)) {
      scene.add(new T.AmbientLight(0xffffff, _uiNum(UI3D.ambient_light_intensity, 0.65)));
      const key = new T.DirectionalLight(0xffffff, _uiNum(UI3D.directional_light_intensity, 0.85));
      key.position.set(40, 60, 20);
      scene.add(key);
      const rim = new T.PointLight(
        _uiStr(UI3D.rim_light_color, '#a78bfa'),
        _uiNum(UI3D.rim_light_intensity, 0.9),
        _uiNum(UI3D.rim_light_distance, 250)
      );
      rim.position.set(-60, 20, -40);
      scene.add(rim);
    }
  } catch {}

  try {
    fg.width(container.offsetWidth).height(container.offsetHeight);
  } catch {}

  g3d.roObserver = new ResizeObserver(() => {
    if (g3d.instance) {
      try {
        g3d.instance.width(container.offsetWidth).height(container.offsetHeight);
      } catch {}
    }
  });
  g3d.roObserver.observe(container);
}

function focusNode3D(node, ms = 800) {
  if (!is3D || !g3d.instance || !node) return;
  const fg = g3d.instance;
  const nx = Number(node.x);
  const ny = Number(node.y);
  const nz = Number(node.z);
  if (!Number.isFinite(nx) || !Number.isFinite(ny) || !Number.isFinite(nz)) return;

  try {
    const lookAt = { x: nx, y: ny, z: nz };
    const current = typeof fg.cameraPosition === 'function' ? fg.cameraPosition() : null;

    const baseDist = 42;
    const val = Math.max(1, Number(node.val ?? 1));
    const dist = baseDist + Math.min(30, Math.log(val + 1) * 18);

    let dx = 0;
    let dy = 0;
    let dz = 1;
    if (current && Number.isFinite(current.x) && Number.isFinite(current.y) && Number.isFinite(current.z)) {
      dx = current.x - nx;
      dy = current.y - ny;
      dz = current.z - nz;
      const len = Math.hypot(dx, dy, dz) || 1;
      dx /= len;
      dy /= len;
      dz /= len;
    }

    fg.cameraPosition({ x: nx + dx * dist, y: ny + dy * dist, z: nz + dz * dist }, lookAt, ms);
  } catch {}
}

// ──────────────────────────────────────────────────────
// Shared logic
// ──────────────────────────────────────────────────────
async function loadGraph(forceRefresh = false) {
  try {
    const url = forceRefresh ? `${API}/graph?refresh=1` : `${API}/graph`;
    const res = await fetch(url);
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    graphData = await res.json();
    updateMeta();
    buildFilterChips();
    renderGraph(graphData.nodes, graphData.edges);
    runForceLayout();
  } catch (err) {
    showEmptyState(`Erreur de chargement : ${err.message}`);
    console.error('[LaraGraph]', err);
  }
}

async function refreshGraph() {
  const btn = document.getElementById('btn-refresh');
  btn.textContent = '↺ …';
  btn.disabled = true;
  tableCache = {};
  cy.elements().remove();
  document.getElementById('empty-state').style.display = 'none';
  await loadGraph(true);
  btn.textContent = '↺ Refresh';
  btn.disabled = false;
  toast('Graphe rechargé');
  if (is3D) init3DGraph();
}

function updateMeta() {
  document.getElementById('meta-models').textContent = `${graphData.meta.total_models} modèles`;
  document.getElementById('meta-relations').textContent = `${graphData.meta.total_relations} relations`;
}

function buildFilterChips() {
  const groups = [...new Set(graphData.nodes.map(n => n.group).filter(g => g !== 'default'))];
  const bar = document.getElementById('filters');
  bar.querySelectorAll('[data-group]:not([data-group="all"])').forEach(c => c.remove());
  groups.forEach(g => {
    const chip = document.createElement('div');
    chip.className = 'filter-chip';
    chip.dataset.group = g;
    chip.textContent = g;
    chip.addEventListener('click', () => toggleGroupFilter(chip, g));
    bar.appendChild(chip);
  });
}

async function openSidebar(data) {
  currentNode = data;
  document.getElementById('sidebar-title').textContent = data.label;
  document.getElementById('sidebar-subtitle').textContent = data.table;
  document.getElementById('sidebar').classList.add('open');
  cy.resize();
  renderCurrentTab();
}

function closeSidebar() {
  document.getElementById('sidebar').classList.remove('open');
  currentNode = null;
  cy.resize();
}

function renderCurrentTab() {
  if (!currentNode) return;
  const body = document.getElementById('sidebar-body');
  body.innerHTML = '<div class="spinner"><div class="spin"></div> Chargement…</div>';
  if (currentTab === 'columns') {
    tableCache[currentNode.id]?.columns
      ? renderColumns(tableCache[currentNode.id])
      : loadTableDetails(recordsLimit, 1).then(() => renderColumns(tableCache[currentNode.id]));
  } else if (currentTab === 'relations') {
    renderRelations();
  } else {
    const key = `${recordsLimit}:${recordsPage}`;
    const cached = tableCache[currentNode.id]?.recordsByKey?.[key];
    cached
      ? renderRecords(cached, tableCache[currentNode.id]?.metaByKey?.[key])
      : loadTableDetails(recordsLimit, recordsPage).then(() => {
          const d = tableCache[currentNode.id]?.recordsByKey?.[key];
          const m = tableCache[currentNode.id]?.metaByKey?.[key];
          renderRecords(d, m);
        });
  }
}

async function loadTableDetails(limit, page) {
  try {
    const nodeId = currentNode?.id;
    if (!nodeId) return;

    const u = new URL(`${API}/table/${encodeURIComponent(nodeId)}`, window.location.origin);
    if (Number.isFinite(limit) && Number(limit) > 0) {
      u.searchParams.set('limit', String(Number(limit)));
    }
    if (Number.isFinite(page) && Number(page) > 0) {
      u.searchParams.set('page', String(Number(page)));
    }

    const res = await fetch(u.toString());
    const data = await res.json();

    if (!tableCache[nodeId]) tableCache[nodeId] = { columns: [], recordsByKey: {}, metaByKey: {} };
    tableCache[nodeId].columns = data?.columns || tableCache[nodeId].columns || [];

    const key = `${Number(limit) || recordsLimit}:${Number(page) || 1}`;
    if (!tableCache[nodeId].recordsByKey) tableCache[nodeId].recordsByKey = {};
    if (!tableCache[nodeId].metaByKey) tableCache[nodeId].metaByKey = {};
    tableCache[nodeId].recordsByKey[key] = data?.records ?? [];
    tableCache[nodeId].metaByKey[key] = data?.meta ?? {};
  } catch (err) {
    const nodeId = currentNode?.id;
    if (!nodeId) return;
    if (!tableCache[nodeId]) tableCache[nodeId] = { columns: [], recordsByKey: {}, metaByKey: {} };
    tableCache[nodeId].error = err.message;
    const key = `${Number(limit) || recordsLimit}:${Number(page) || 1}`;
    tableCache[nodeId].recordsByKey[key] = { error: err.message };
    tableCache[nodeId].metaByKey[key] = { limit: Number(limit) || recordsLimit, page: Number(page) || 1, has_more: false };
  }
}

function renderColumns(data) {
  const cols = data?.columns ?? currentNode.columns ?? [];
  const body = document.getElementById('sidebar-body');
  if (!cols.length) {
    body.innerHTML = '<div class="spinner" style="color:var(--text3)">Aucune colonne trouvée.</div>';
    return;
  }
  body.innerHTML = `<div class="col-list">${cols
    .map(
      c => `
    <div class="col-item">
      ${c.primary ? `<span class="col-pk">PK</span>` : ''}
      <span class="col-name">${escHtml(c.name)}</span>
      <span class="col-type ${colTypeClass(c.type)}">${escHtml(c.type)}</span>
      ${c.nullable ? '<span class="col-null">null</span>' : ''}
    </div>`
    )
    .join('')}</div>`;
}

function renderRelations() {
  const body = document.getElementById('sidebar-body');
  if (!graphData) {
    body.innerHTML = '';
    return;
  }
  const out = graphData.edges.filter(e => e.source === currentNode.id);
  const inc = graphData.edges.filter(e => e.target === currentNode.id);
  if (!out.length && !inc.length) {
    body.innerHTML = '<div class="spinner" style="color:var(--text3)">Aucune relation détectée.</div>';
    return;
  }
  const renderEdge = (e, dir) => {
    const other =
      dir === 'out'
        ? graphData.nodes.find(n => n.id === e.target)
        : graphData.nodes.find(n => n.id === e.source);
    return `<div class="rel-item">
      <span class="rel-badge" data-rel="${e.label}">${e.label}</span>
      <div class="rel-info">
        <div class="rel-method">${escHtml(e.method ?? '')} <span class="card">${e.cardinality}</span></div>
        <div class="rel-target">${escHtml(other?.label ?? '—')} <span style="color:var(--text3)">· ${escHtml(other?.table ?? '')}</span></div>
        ${e.foreign_key ? `<div class="rel-meta">FK: ${escHtml(e.foreign_key)}</div>` : ''}
      </div></div>`;
  };

  body.innerHTML = `<div class="rel-list">
    ${out.length ? `<div style="font-size:10px;color:var(--text3);text-transform:uppercase;letter-spacing:.06em;padding:8px 0 4px;font-weight:600">Sortantes (${out.length})</div>${out.map(e => renderEdge(e, 'out')).join('')}` : ''}
    ${inc.length ? `<div style="font-size:10px;color:var(--text3);text-transform:uppercase;letter-spacing:.06em;padding:8px 0 4px;font-weight:600">Entrantes (${inc.length})</div>${inc.map(e => renderEdge(e, 'in')).join('')}` : ''}
  </div>`;
}

function renderRecords(records, meta) {
  const body = document.getElementById('sidebar-body');
  if (records && !Array.isArray(records) && records.error) {
    body.innerHTML = `<div class="spinner" style="color:var(--red)">${escHtml(records.error)}</div>`;
    return;
  }
  if (!Array.isArray(records) || records.length === 0) {
    body.innerHTML = '<div class="spinner" style="color:var(--text3)">Aucun enregistrement trouvé.</div>';
    return;
  }

  const m = (meta && typeof meta === 'object') ? meta : {};
  const hasMore = !!m.has_more;
  const page = Number.isFinite(Number(m.page)) ? Number(m.page) : recordsPage;

  // Union of keys across records so we don't miss columns
  const colSet = new Set();
  records.forEach(r => {
    if (r && typeof r === 'object') Object.keys(r).forEach(k => colSet.add(k));
  });
  const cols = [...colSet];

  const optionsHtml = INSPECTOR_LIMIT_OPTIONS.map(n => {
    const sel = n === recordsLimit ? 'selected' : '';
    return `<option value="${n}" ${sel}>${n}</option>`;
  }).join('');

  body.innerHTML = `
    <div class="records-toolbar">
      <div class="records-toolbar-left">
        <span class="records-title">${records.length} lignes</span>
        <span class="records-muted">· colonnes: ${cols.length}</span>
      </div>
      <div class="records-toolbar-right">
        <button class="tb-btn" id="records-prev" ${page <= 1 ? 'disabled' : ''} title="Page précédente">←</button>
        <span class="records-page">Page ${page}</span>
        <button class="tb-btn" id="records-next" ${hasMore ? '' : 'disabled'} title="Page suivante">→</button>
      </div>
      <label class="records-limit">Lignes:
        <select id="records-limit-select">${optionsHtml}</select>
      </label>
    </div>
    <div class="records-wrap">
      <table class="records-table">
        <thead><tr>${cols.map(c => `<th>${escHtml(c)}</th>`).join('')}</tr></thead>
        <tbody>${records
          .map(
            r => `<tr>${cols
              .map(c => {
                const v = r?.[c];
                if (v == null) return `<td class="null-val">null</td>`;
                const s = typeof v === 'string' ? v : JSON.stringify(v);
                const cell = s.length > 40 ? s.slice(0, 40) + '…' : s;
                return `<td title="${escHtml(s)}">${escHtml(cell)}</td>`;
              })
              .join('')}</tr>`
          )
          .join('')}</tbody>
      </table>
    </div>
  `;

  // Hook selector after render
  const sel = document.getElementById('records-limit-select');
  if (sel) {
    sel.addEventListener('change', async e => {
      const next = Number(e.target.value);
      if (!Number.isFinite(next) || next <= 0) return;
      recordsLimit = next;
      _lsSetInt('laragraph.recordsLimit', recordsLimit);
      recordsPage = 1;
      const key = `${recordsLimit}:${recordsPage}`;
      await loadTableDetails(recordsLimit, recordsPage);
      renderRecords(tableCache[currentNode.id]?.recordsByKey?.[key], tableCache[currentNode.id]?.metaByKey?.[key]);
    });
  }

  const prevBtn = document.getElementById('records-prev');
  if (prevBtn) {
    prevBtn.addEventListener('click', async () => {
      if (recordsPage <= 1) return;
      recordsPage = Math.max(1, recordsPage - 1);
      const key = `${recordsLimit}:${recordsPage}`;
      await loadTableDetails(recordsLimit, recordsPage);
      renderRecords(tableCache[currentNode.id]?.recordsByKey?.[key], tableCache[currentNode.id]?.metaByKey?.[key]);
    });
  }

  const nextBtn = document.getElementById('records-next');
  if (nextBtn) {
    nextBtn.addEventListener('click', async () => {
      if (!hasMore) return;
      recordsPage = Math.max(1, recordsPage + 1);
      const key = `${recordsLimit}:${recordsPage}`;
      await loadTableDetails(recordsLimit, recordsPage);
      renderRecords(tableCache[currentNode.id]?.recordsByKey?.[key], tableCache[currentNode.id]?.metaByKey?.[key]);
    });
  }
}

function applySearch(term) {
  activeSearch = term.toLowerCase().trim();
  applySearch2D();
  apply3DFilters();
}

function toggleGroupFilter(chip, group) {
  document.querySelectorAll('.filter-chip').forEach(c => c.classList.remove('active'));
  chip.classList.add('active');
  activeGroup = group;
  applyGroupFilter2D();
  apply3DFilters();
}

async function loadN1Report() {
  try {
    const res = await fetch(`${API}/n1`);
    n1Data = await res.json();
    renderN1Panel();
    updateN1Badge();
    markN1Nodes();
  } catch {}
}

function renderN1Panel() {
  const content = document.getElementById('n1-content');
  if (!n1Data.count) {
    content.innerHTML = '<div style="font-size:12px;color:var(--text3);padding:4px 0">Aucun N+1 détecté.</div>';
    return;
  }
  content.innerHTML = Object.values(n1Data.flagged)
    .map(
      item =>
        `<div class="n1-item"><div><div class="n1-table">${escHtml(item.table)}</div><div class="n1-time">${item.time_ms}ms</div></div><span class="n1-count">${item.count}×</span></div>`
    )
    .join('');
}

function updateN1Badge() {
  const badge = document.getElementById('n1-badge');
  const btn = document.getElementById('btn-n1');
  if (n1Data.count > 0) {
    badge.textContent = n1Data.count;
    badge.style.display = 'inline-block';
    btn.classList.add('danger');
  } else {
    badge.style.display = 'none';
    btn.classList.remove('danger');
  }
}

function markN1Nodes() {
  cy.nodes().removeClass('n1-flagged');
  if (!n1Data.flagged) return;
  Object.keys(n1Data.flagged).forEach(table => cy.nodes().filter(n => n.data('table') === table).addClass('n1-flagged'));
}

function exportPNG() {
  if (exportPNG3D()) return;
  const png = cy.png({ output: 'blob', bg: '#0e0e14', full: true, scale: 2 });
  const url = URL.createObjectURL(png);
  Object.assign(document.createElement('a'), { href: url, download: 'laragraph-schema.png' }).click();
  URL.revokeObjectURL(url);
  toast('Graphe exporté en PNG');
}

function showEmptyState(msg) {
  const el = document.getElementById('empty-state');
  el.style.display = 'flex';
  if (msg) el.querySelector('p').innerHTML = msg;
}

function colTypeClass(type) {
  if (!type) return 'type-other';
  const t = type.toLowerCase();
  if (t.includes('int') || t.includes('float') || t.includes('double')) return 'type-int';
  if (t.includes('char') || t.includes('text') || t.includes('string') || t.includes('enum')) return 'type-str';
  if (t.includes('bool') || t.includes('tinyint')) return 'type-bool';
  if (t.includes('date') || t.includes('time') || t.includes('timestamp')) return 'type-date';
  return 'type-other';
}

function escHtml(str) {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function toast(msg, duration = 2500) {
  const t = document.getElementById('toast');
  t.textContent = msg;
  t.classList.add('show');
  setTimeout(() => t.classList.remove('show'), duration);
}

function bindEvents() {
  const allChip = document.querySelector('.filter-chip[data-group="all"]');
  if (allChip) {
    allChip.addEventListener('click', () => toggleGroupFilter(allChip, 'all'));
  }

  document.getElementById('zoom-in').addEventListener('click', () =>
    cy.zoom({ level: cy.zoom() * 1.3, renderedPosition: { x: cy.width() / 2, y: cy.height() / 2 } })
  );
  document.getElementById('zoom-out').addEventListener('click', () =>
    cy.zoom({ level: cy.zoom() * 0.77, renderedPosition: { x: cy.width() / 2, y: cy.height() / 2 } })
  );
  document.getElementById('zoom-fit').addEventListener('click', () => cy.fit(undefined, 60));

  document.getElementById('btn-refresh').addEventListener('click', refreshGraph);
  document.getElementById('btn-fit').addEventListener('click', () => cy.fit(undefined, 60));
  document.getElementById('btn-layout').addEventListener('click', () => {
    runForceLayout();
    toast('Layout recalculé');
  });
  document.getElementById('btn-export').addEventListener('click', exportPNG);
  document.getElementById('btn-n1').addEventListener('click', () => {
    const panel = document.getElementById('n1-panel');
    const open = panel.style.display === 'block';
    panel.style.display = open ? 'none' : 'block';
    if (!open) loadN1Report();
  });
  document.getElementById('n1-clear').addEventListener('click', async () => {
    await fetch(`${API}/n1`, { method: 'DELETE' });
    n1Data = { count: 0, flagged: {} };
    renderN1Panel();
    updateN1Badge();
    markN1Nodes();
    toast('Rapport N+1 effacé');
  });

  document.getElementById('sidebar-close').addEventListener('click', closeSidebar);

  document.querySelectorAll('.s-tab').forEach(tab => {
    tab.addEventListener('click', () => {
      document.querySelectorAll('.s-tab').forEach(t => t.classList.remove('active'));
      tab.classList.add('active');
      currentTab = tab.dataset.tab;
      renderCurrentTab();
    });
  });

  document.getElementById('search').addEventListener('input', e => applySearch(e.target.value));

  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
      closeSidebar();
      document.getElementById('n1-panel').style.display = 'none';
    }
    if ((e.ctrlKey || e.metaKey) && e.key === 'f') {
      e.preventDefault();
      document.getElementById('search').focus();
    }
    if ((e.ctrlKey || e.metaKey) && e.key === 'e') {
      e.preventDefault();
      exportPNG();
    }
  });

  if (LaraGraphConfig.n1Detection) {
    setInterval(loadN1Report, 30000);
    loadN1Report();
  }
}

// ─── Init ─────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  initCytoscape();
  loadGraph();
  bindEvents();
});
