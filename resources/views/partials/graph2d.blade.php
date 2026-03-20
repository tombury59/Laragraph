<script>
// ─── Cytoscape engine (2D) ───────────────────────────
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
  cy.on('mouseout',  'node', () => resetHighlight());
  cy.on('tap', 'node', e => openSidebar(e.target.data()));
  cy.on('tap', evt   => { if (evt.target === cy) closeSidebar(); });
}

function buildCytoscapeStyle() {
  return [
    { selector: 'node', style: {
        'shape': 'roundrectangle', 'width': 102, 'height': 36,
        'background-color': '#1e1e2e', 'border-color': '#3a3a52', 'border-width': 1,
        'label': 'data(label)', 'color': '#e2e2f0', 'font-size': '12px', 'font-weight': '600',
        'font-family': '-apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
        'text-valign': 'center', 'text-halign': 'center',
        'text-wrap': 'ellipsis', 'text-max-width': 120,
        'transition-property': 'background-color, border-color, border-width, opacity',
        'transition-duration': '0.15s',
    }},
    { selector: 'node[?hasSoftDeletes]', style: { 'border-style': 'dashed', 'border-color': '#5e5e7a' }},
    { selector: 'node.highlighted', style: { 'background-color': '#26263a', 'border-color': '#7c3aed', 'border-width': 2 }},
    { selector: 'node.dimmed',       style: { 'opacity': 0.15 }},
    { selector: 'node.n1-flagged',   style: { 'border-color': '#ef4444', 'border-width': 2, 'background-color': '#2a1a1a' }},
    { selector: 'node.search-match', style: { 'border-color': '#f59e0b', 'border-width': 2, 'background-color': '#2a2010' }},
    { selector: 'edge', style: {
        'curve-style': 'bezier', 'target-arrow-shape': 'triangle',
        'target-arrow-color': 'data(color)', 'line-color': 'data(color)',
        'width': 1.5, 'label': 'data(label)', 'font-size': '10px',
        'font-family': '"JetBrains Mono", monospace', 'color': 'data(color)',
        'text-background-color': '#0e0e14', 'text-background-opacity': 0.85,
        'text-background-padding': '2px', 'opacity': 0.6,
        'transition-property': 'opacity', 'transition-duration': '0.15s',
    }},
    { selector: 'edge[label="MorphTo"], edge[label="MorphOne"], edge[label="MorphMany"], edge[label="MorphToMany"]',
      style: { 'line-style': 'dashed', 'line-dash-pattern': [6, 3] }},
    { selector: 'edge.highlighted', style: { 'opacity': 1, 'width': 2.5 }},
    { selector: 'edge.dimmed',      style: { 'opacity': 0.04 }},
  ];
}

function renderGraph(nodes, edges) {
  const elements = [];
  nodes.forEach(n => elements.push({
    group: 'nodes',
    data: { id: n.id, label: n.label, class: n.class, table: n.table, group: n.group,
            primaryKey: n.primary_key, timestamps: n.timestamps,
            hasSoftDeletes: n.soft_deletes, columns: n.columns },
    position: n.pos,
  }));

  const nodeIds = new Set(nodes.map(n => n.id));
  edges.forEach(e => {
    if (!e.source || !e.target) return;
    if (!nodeIds.has(e.source) || !nodeIds.has(e.target)) return;
    if (e.source === e.target) return;
    elements.push({ group: 'edges', data: {
      id: e.id, source: e.source, target: e.target,
      label: e.label, method: e.method, foreignKey: e.foreign_key,
      color: EDGE_COLORS[e.label] || '#5e5e7a', cardinality: e.cardinality,
    }});
  });

  cy.add(elements);
  if (nodes.length === 0) showEmptyState('Aucun modèle Eloquent trouvé dans <code>app/Models</code>.');
}

function runForceLayout() {
  try {
    cy.layout({
      name: 'fcose', animate: true, animationDuration: 1200,
      animationEasing: 'ease-out-cubic', randomize: true, fit: true, padding: 80,
      nodeRepulsion: 8500, nodeOverlap: 10, idealEdgeLength: 200,
      edgeElasticity: 0.1, nestingFactor: 0.1, gravity: 0.25, gravityRange: 3.8,
      numIter: 2500, tile: true, tilingPaddingVertical: 40, tilingPaddingHorizontal: 40,
      nodeSeparation: 120,
    }).run();
  } catch {
    cy.layout({
      name: 'cose', animate: true, animationDuration: 1000, randomize: true,
      nodeRepulsion: () => 450000, nodeOverlap: 4, idealEdgeLength: () => 220,
      edgeElasticity: () => 0.1, gravity: 0.4, numIter: 2000, padding: 80,
      fit: true, componentSpacing: 120,
    }).run();
  }
}

// ─── Highlight ────────────────────────────────────────
function highlightNode(node) {
  const connectedEdges = node.connectedEdges();
  cy.elements().addClass('dimmed').removeClass('highlighted');
  node.removeClass('dimmed').addClass('highlighted');
  connectedEdges.removeClass('dimmed').addClass('highlighted');
  connectedEdges.connectedNodes().removeClass('dimmed').addClass('highlighted');
}
function resetHighlight() { cy.elements().removeClass('dimmed highlighted'); }

// ─── Search / Group filter (2D) helpers ──────────────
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
    const show = cy.getElementById(e.data('source')).style('display') !== 'none'
              && cy.getElementById(e.data('target')).style('display') !== 'none';
    e.style('display', show ? 'element' : 'none');
  });
}

</script>
