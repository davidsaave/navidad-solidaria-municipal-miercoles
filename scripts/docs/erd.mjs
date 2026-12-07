// Dibuja el modelo de datos (notación pata de gallo) a partir del catálogo exportado por
// Export-Esquema.ps1. Genera un SVG por diagrama, PNG en alta resolución para el informe
// y un PDF vectorial en A3 con Chrome sin interfaz.
//
// Uso: node erd.mjs <esquema.json> <carpeta salida> <chrome.exe> <Modelo_de_datos.pdf>

import { readFileSync, writeFileSync, mkdirSync, rmSync } from 'node:fs'
import { join, resolve } from 'node:path'
import { spawnSync } from 'node:child_process'
import { pathToFileURL } from 'node:url'
import { tmpdir } from 'node:os'

const [schemaFile, outDir, chrome, pdfOut] = process.argv.slice(2)
if (!schemaFile || !outDir || !chrome || !pdfOut) throw new Error('Faltan argumentos.')
const schema = JSON.parse(readFileSync(schemaFile, 'utf8'))

// ---------------------------------------------------------------------------
// Módulos, nombres en español y disposición de cada diagrama
// ---------------------------------------------------------------------------

const MODULES = {
  acceso: { name: 'Acceso y seguridad', color: '#1F4E79' },
  territorio: { name: 'Territorio, organizaciones y campañas', color: '#2E7D32' },
  beneficiarios: { name: 'Beneficiarios e inscripciones', color: '#8E2C48' },
  compras: { name: 'Catálogo, compras y recepción', color: '#8A5A00' },
  inventario: { name: 'Existencias y asignación', color: '#5B3E96' },
  entrega: { name: 'Autorización y entrega', color: '#B03A2E' },
  infraestructura: { name: 'Infraestructura de Laravel', color: '#4A5560' },
}

const TABLES = {
  users: ['acceso', 'Usuarios'],
  roles: ['acceso', 'Roles'],
  permissions: ['acceso', 'Permisos'],
  model_has_roles: ['acceso', 'Roles asignados a usuarios'],
  model_has_permissions: ['acceso', 'Permisos directos de usuarios'],
  role_has_permissions: ['acceso', 'Permisos de cada rol'],
  institutional_admin_authorizations: ['acceso', 'Autorizaciones institucionales'],
  user_activation_approvals: ['acceso', 'Aprobaciones de activación'],
  administration_installation: ['acceso', 'Instalación administrativa'],
  activity_logs: ['acceso', 'Registro de actividad'],
  sectors: ['territorio', 'Sectores'],
  delivery_points: ['territorio', 'Puntos de entrega'],
  organizations: ['territorio', 'Organizaciones participantes'],
  organization_memberships: ['territorio', 'Encargados por organización'],
  campaigns: ['territorio', 'Campañas'],
  campaign_code_counters: ['territorio', 'Correlativo de códigos'],
  delivery_schedules: ['territorio', 'Horarios de entrega'],
  guardians: ['beneficiarios', 'Apoderados'],
  children: ['beneficiarios', 'Niños y niñas'],
  child_guardians: ['beneficiarios', 'Vínculo niño–apoderado'],
  campaign_registrations: ['beneficiarios', 'Inscripciones'],
  registration_rejection_requests: ['beneficiarios', 'Solicitudes de rechazo'],
  municipal_registration_matches: ['beneficiarios', 'Coincidencias municipales'],
  municipal_registration_decisions: ['beneficiarios', 'Decisiones de revisión'],
  toy_categories: ['compras', 'Categorías de juguete'],
  toys: ['compras', 'Juguetes'],
  suppliers: ['compras', 'Proveedores'],
  purchases: ['compras', 'Compras'],
  purchase_items: ['compras', 'Detalle de compra'],
  purchase_receipts: ['compras', 'Recepciones'],
  purchase_receipt_items: ['compras', 'Detalle de recepción'],
  inventory_balances: ['inventario', 'Existencias por punto'],
  inventory_movements: ['inventario', 'Movimientos de inventario'],
  toy_assignments: ['inventario', 'Asignaciones de juguete'],
  delivery_authorizations: ['entrega', 'Autorizaciones de retiro'],
  deliveries: ['entrega', 'Entregas'],
  delivery_items: ['entrega', 'Juguetes entregados'],
  delivery_receipts: ['entrega', 'Constancias de entrega'],
  delivery_evidence: ['entrega', 'Evidencias de entrega'],
  campaign_effective_awards: ['entrega', 'Beneficio efectivo por campaña'],
  cache: ['infraestructura', 'Caché'],
  cache_locks: ['infraestructura', 'Bloqueos de caché'],
  jobs: ['infraestructura', 'Cola de trabajos'],
  job_batches: ['infraestructura', 'Lotes de trabajos'],
  failed_jobs: ['infraestructura', 'Trabajos fallidos'],
  migrations: ['infraestructura', 'Migraciones aplicadas'],
  sessions: ['infraestructura', 'Sesiones'],
  password_reset_tokens: ['infraestructura', 'Restablecimiento de contraseña'],
}

// Relaciones polimórficas de Spatie Permission: no tienen llave foránea en la base.
const LOGICAL = [
  { from: 'model_has_roles', col: 'model_id', to: 'users', toCol: 'id' },
  { from: 'model_has_permissions', col: 'model_id', to: 'users', toCol: 'id' },
]

// En la vista general se omiten las referencias de auditoría a users (creado por,
// aprobado por, etc.); las que definen el negocio se mantienen.
const OVERVIEW_USER_LINKS = new Set(['organization_memberships.user_id', 'institutional_admin_authorizations.user_id', 'user_activation_approvals.user_id', 'campaign_registrations.created_by'])

const x = (t, extra = {}) => ({ t, mode: 'ext', ...extra })

const DIAGRAMS = [
  {
    id: 'general', title: 'Vista general', overview: true,
    subtitle: 'Las 48 tablas agrupadas por módulo y sus relaciones principales',
    lanes: 'auto',
    tables: Object.keys(TABLES).filter((t) => TABLES[t][0] !== 'infraestructura'),
    infra: ['cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'migrations', 'sessions', 'password_reset_tokens'],
  },
  {
    id: 'acceso', module: 'acceso', title: 'Acceso y seguridad',
    lanes: [
      ['activity_logs', 'institutional_admin_authorizations', 'user_activation_approvals'],
      ['users', 'administration_installation'],
      [x('delivery_points'), 'model_has_roles', 'model_has_permissions'],
      ['roles', 'role_has_permissions', 'permissions'],
    ],
  },
  {
    id: 'territorio', module: 'territorio', title: 'Territorio, organizaciones y campañas',
    lanes: [
      [x('users', { dy: 40 })],
      ['organization_memberships', 'campaigns', 'campaign_code_counters'],
      ['organizations', 'delivery_schedules'],
      ['sectors', 'delivery_points'],
    ],
  },
  {
    id: 'beneficiarios', module: 'beneficiarios', title: 'Beneficiarios e inscripciones',
    lanes: [
      ['guardians', x('sectors', { dy: 60 })],
      ['child_guardians', 'children', x('campaigns'), x('delivery_points'), x('organizations')],
      [x('users'), 'campaign_registrations'],
      ['registration_rejection_requests', 'municipal_registration_decisions', 'municipal_registration_matches'],
    ],
  },
  {
    id: 'compras', module: 'compras', title: 'Catálogo, compras y recepción',
    lanes: [
      ['toy_categories', 'toys'],
      ['purchase_items', 'purchase_receipt_items'],
      ['purchases', 'purchase_receipts'],
      ['suppliers', x('campaigns'), x('users'), x('delivery_points')],
    ],
  },
  {
    id: 'inventario', module: 'inventario', title: 'Existencias y asignación',
    lanes: [
      [x('toys', { dy: 30 }), x('delivery_points')],
      ['inventory_balances'],
      ['toy_assignments', 'inventory_movements'],
      [x('users'), x('campaign_registrations'), x('deliveries'), x('purchase_receipt_items')],
    ],
  },
  {
    id: 'entrega', module: 'entrega', title: 'Autorización y entrega',
    lanes: [
      [x('campaign_registrations'), x('guardians'), x('child_guardians')],
      ['delivery_authorizations', 'deliveries'],
      ['delivery_items', 'delivery_receipts', 'delivery_evidence', 'campaign_effective_awards', x('users')],
      [x('toy_assignments'), x('campaigns'), x('children')],
    ],
  },
  {
    id: 'infraestructura', module: 'infraestructura', title: 'Infraestructura de Laravel',
    subtitle: 'Tablas de soporte del framework, sin llaves foráneas hacia el negocio',
    lanes: [['cache', 'cache_locks'], ['jobs', 'job_batches'], ['failed_jobs', 'migrations'], ['sessions', 'password_reset_tokens']],
  },
]

// ---------------------------------------------------------------------------
// Lectura del catálogo
// ---------------------------------------------------------------------------

const tables = new Map(schema.tables.map((t) => [t.name, t]))
const constraints = schema.constraints
const uniqueIndexes = schema.unique_indexes || []
for (const name of tables.keys()) if (!TABLES[name]) throw new Error(`Tabla sin módulo: ${name}`)
for (const name of Object.keys(TABLES)) if (!tables.has(name)) throw new Error(`Tabla inexistente: ${name}`)

const pkOf = (name) => (constraints.find((c) => c.table === name && c.type === 'p') || { columns: [] }).columns
const fksOf = (name) => constraints.filter((c) => c.table === name && c.type === 'f')
const column = (name, col) => tables.get(name).columns.find((c) => c.name === col)

function isUniqueColumn(name, col) {
  const pk = pkOf(name)
  if (pk.length === 1 && pk[0] === col) return true
  return uniqueIndexes.some((u) => u.table === name && !u.partial && !u.expression && u.columns.length === 1 && u.columns[0] === col)
}

// Une la FK simple con la compuesta que la refuerza (misma tabla destino y misma
// primera columna) para dibujar una sola línea por relación.
function relationsOf(name) {
  const fks = fksOf(name)
  const simple = fks.filter((f) => f.columns.length === 1)
  const out = []
  for (const f of fks) {
    if (f.columns.length > 1 && simple.some((s) => s.ref_table === f.ref_table && s.columns[0] === f.columns[0])) continue
    const col = f.columns[0]
    out.push({
      from: name, col, cols: f.columns, to: f.ref_table, toCol: f.ref_columns[0],
      mandatory: column(name, col).notnull,
      one: f.columns.length === 1 && isUniqueColumn(name, col),
      composite: f.columns.length > 1 || fks.some((g) => g !== f && g.columns.length > 1 && g.ref_table === f.ref_table && g.columns[0] === col),
    })
  }
  return out
}
const ALL_RELATIONS = [...tables.keys()].flatMap(relationsOf)

function shortType(type) {
  return type
    .replace(/^character varying/, 'varchar')
    .replace(/^character\(/, 'char(')
    .replace(/^timestamp\((\d)\) with time zone$/, 'timestamptz($1)')
    .replace(/^timestamp\((\d)\) without time zone$/, 'timestamp($1)')
    .replace(/^time\((\d)\) without time zone$/, 'time($1)')
}

function uniqueNotes(name) {
  const pk = pkOf(name)
  const seen = new Set()
  const notes = []
  for (const u of uniqueIndexes.filter((i) => i.table === name)) {
    const single = u.columns.length === 1 && !u.partial && !u.expression
    if (single) continue
    // Superclaves técnicas (id + otra columna) que solo sirven a las FK compuestas.
    if (pk.length && pk.every((c) => u.columns.includes(c))) continue
    const cols = [...u.columns, ...(u.expression ? ['expresión'] : [])].join(', ')
    const text = `${u.partial || u.expression ? 'UQ*' : 'UQ'} (${cols})`
    if (!seen.has(text)) { seen.add(text); notes.push(text) }
  }
  return notes
}

// ---------------------------------------------------------------------------
// Medidas y cajas
// ---------------------------------------------------------------------------

const ROW = 19, HEAD = 42, CW = 6.9, VGAP = 34, GPAD = 34, TSP = 11, MIN_GAP = 90, MARGIN = 40
const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')

function makeBox(name, mode, refCols = new Set()) {
  const t = tables.get(name)
  const [moduleId, label] = TABLES[name]
  const pk = pkOf(name)
  const fkCols = new Set(fksOf(name).flatMap((f) => f.columns))
  let cols = []
  if (mode === 'full') cols = t.columns
  else if (mode === 'ext') cols = t.columns.filter((c) => pk.includes(c.name) || refCols.has(c.name))
  const rows = cols.map((c) => {
    const badges = []
    if (pk.includes(c.name)) badges.push('PK')
    if (fkCols.has(c.name)) badges.push('FK')
    if (!pk.includes(c.name) && isUniqueColumn(name, c.name)) badges.push('UQ')
    return { name: c.name, type: shortType(c.type), nn: c.notnull, badges }
  })
  const notes = mode === 'full' ? uniqueNotes(name) : []
  const badgeW = rows.some((r) => r.badges.length > 1) ? 50 : 26
  const nameW = Math.max(0, ...rows.map((r) => r.name.length)) * CW
  const typeW = Math.max(0, ...rows.map((r) => r.type.length)) * CW
  const sub = mode === 'ext' ? `${label} · ${MODULES[moduleId].name}` : mode === 'compact' ? `${label} · ${t.columns.length} columnas` : label
  const w = Math.ceil(Math.max(
    rows.length ? 10 + badgeW + 6 + nameW + 18 + typeW + 10 + 22 + 8 : 0,
    name.length * 8.4 + 24, sub.length * 6.3 + 24,
    ...notes.map((n) => n.length * 6.2 + 20),
    mode === 'compact' ? 210 : 150,
  ))
  const h = HEAD + rows.length * ROW + (notes.length ? 8 + notes.length * 15 : 0) + (rows.length ? 6 : 0)
  return { name, mode, moduleId, label, sub, rows, notes, w, h, badgeW, nameW, typeW, x: 0, y: 0, lane: 0 }
}

const rowY = (box, col) => {
  const i = box.rows.findIndex((r) => r.name === col)
  return i < 0 ? null : box.y + HEAD + i * ROW + ROW / 2 + 3
}

function renderBox(b) {
  const color = MODULES[b.moduleId].color
  const ext = b.mode === 'ext'
  const head = ext ? '#E7EAEE' : color
  const ink = ext ? '#222' : '#fff'
  const out = []
  out.push(`<g class="box">`)
  out.push(`<rect x="${b.x}" y="${b.y}" width="${b.w}" height="${b.h}" rx="6" fill="#fff" stroke="${ext ? '#7A8591' : color}" stroke-width="${ext ? 1.2 : 1.6}"${ext ? ' stroke-dasharray="5 3"' : ''}/>`)
  out.push(`<path d="M${b.x} ${b.y + HEAD} V${b.y + 6} Q${b.x} ${b.y} ${b.x + 6} ${b.y} H${b.x + b.w - 6} Q${b.x + b.w} ${b.y} ${b.x + b.w} ${b.y + 6} V${b.y + HEAD} Z" fill="${head}"${ext ? '' : ''}/>`)
  out.push(`<text x="${b.x + 10}" y="${b.y + 18}" font-family="Segoe UI, Arial" font-size="14" font-weight="700" fill="${ink}">${esc(b.name)}</text>`)
  out.push(`<text x="${b.x + 10}" y="${b.y + 34}" font-family="Segoe UI, Arial" font-size="11" fill="${ink}" opacity="${ext ? 0.75 : 0.9}">${esc(b.sub)}</text>`)
  b.rows.forEach((r, i) => {
    const y = b.y + HEAD + i * ROW
    if (i % 2 === 1) out.push(`<rect x="${b.x + 1}" y="${y}" width="${b.w - 2}" height="${ROW}" fill="#F3F5F8"/>`)
    let bx = b.x + 8
    for (const badge of r.badges) {
      const fill = badge === 'PK' ? '#F2C200' : badge === 'FK' ? '#3C7DD9' : '#7E57C2'
      const tc = badge === 'PK' ? '#222' : '#fff'
      out.push(`<rect x="${bx}" y="${y + 3.5}" width="21" height="12" rx="2.5" fill="${fill}"/><text x="${bx + 10.5}" y="${y + 13}" text-anchor="middle" font-family="Segoe UI, Arial" font-size="8.5" font-weight="700" fill="${tc}">${badge}</text>`)
      bx += 24
    }
    const nx = b.x + 10 + b.badgeW + 6
    const weight = r.badges.includes('PK') ? ' font-weight="700"' : ''
    out.push(`<text x="${nx}" y="${y + 14}" font-family="Consolas, monospace" font-size="11.5"${weight} fill="#1B1F24">${esc(r.name)}</text>`)
    out.push(`<text x="${nx + b.nameW + 18}" y="${y + 14}" font-family="Consolas, monospace" font-size="11.5" fill="#5B6570">${esc(r.type)}</text>`)
    if (r.nn) out.push(`<text x="${b.x + b.w - 8}" y="${y + 13.5}" text-anchor="end" font-family="Segoe UI, Arial" font-size="8.5" font-weight="700" fill="#8A939C">NN</text>`)
  })
  if (b.notes.length) {
    const top = b.y + HEAD + b.rows.length * ROW + 4
    out.push(`<line x1="${b.x + 6}" x2="${b.x + b.w - 6}" y1="${top}" y2="${top}" stroke="#D5DAE0"/>`)
    b.notes.forEach((n, i) => out.push(`<text x="${b.x + 10}" y="${top + 15 + i * 15}" font-family="Consolas, monospace" font-size="10.5" fill="#5E35B1">${esc(n)}</text>`))
  }
  out.push(`</g>`)
  return out.join('')
}

// ---------------------------------------------------------------------------
// Disposición y trazado ortogonal de las relaciones
// ---------------------------------------------------------------------------

function intervalTracks(items, key) {
  // Partición de intervalos: reutiliza una pista si no hay solapamiento.
  const sorted = [...items].sort((a, b) => key(a)[0] - key(b)[0] || key(a)[1] - key(b)[1])
  const ends = []
  for (const it of sorted) {
    const [s, e] = key(it)
    let t = ends.findIndex((end) => end < s - 7)
    if (t < 0) { t = ends.length; ends.push(e) } else ends[t] = e
    it.track = t
  }
  return ends.length
}

// Capas automáticas para la vista general: cada tabla queda un carril a la derecha
// de sus padres y lo más cerca posible de sus hijas; dentro del carril se ordena por
// el baricentro de las tablas vecinas para reducir cruces.
function autoLanes(names, rels) {
  const parents = new Map(names.map((n) => [n, new Set()]))
  const children = new Map(names.map((n) => [n, new Set()]))
  for (const r of rels) if (r.from !== r.to) { parents.get(r.from).add(r.to); children.get(r.to).add(r.from) }
  const layer = new Map()
  const visit = (n) => {
    if (layer.has(n)) return layer.get(n)
    layer.set(n, 0)
    let l = 0
    for (const p of parents.get(n)) l = Math.max(l, visit(p) + 1)
    layer.set(n, l)
    return l
  }
  names.forEach(visit)
  for (let changed = true; changed;) {
    changed = false
    for (const n of names) {
      if (!children.get(n).size) continue
      const target = Math.min(...[...children.get(n)].map((c) => layer.get(c))) - 1
      if (target > layer.get(n)) { layer.set(n, target); changed = true }
    }
  }
  const count = Math.max(...layer.values()) + 1
  const lanes = Array.from({ length: count }, () => [])
  const order = Object.keys(TABLES)
  for (const n of [...names].sort((a, b) => order.indexOf(a) - order.indexOf(b))) lanes[layer.get(n)].push(n)
  const pos = () => new Map(lanes.flatMap((lane) => lane.map((n, i) => [n, i / Math.max(1, lane.length - 1)])))
  const neighbours = (n) => [...parents.get(n), ...children.get(n)]
  for (let it = 0; it < 12; it++) {
    const p = pos()
    const sweep = it % 2 ? [...lanes.keys()].reverse() : [...lanes.keys()]
    for (const l of sweep) {
      const bary = (n) => {
        const ns = neighbours(n).filter((m) => Math.abs(layer.get(m) - l) === 1)
        return ns.length ? ns.reduce((s, m) => s + p.get(m), 0) / ns.length : p.get(n)
      }
      lanes[l].sort((a, b) => bary(a) - bary(b))
    }
  }
  return lanes
}

function layout(d) {
  if (d.lanes === 'auto') {
    const names = d.tables
    const set = new Set(names)
    const rels = ALL_RELATIONS.filter((r) => set.has(r.from) && set.has(r.to) && (r.to !== 'users' || OVERVIEW_USER_LINKS.has(`${r.from}.${r.col}`)))
    d = { ...d, lanes: autoLanes(names, rels) }
  }
  const boxes = new Map()
  const specs = d.lanes.map((lane) => lane.map((it) => (typeof it === 'string' ? { t: it, mode: d.overview ? 'compact' : 'full' } : it)))
  const names = new Set(specs.flat().map((s) => s.t))
  const owned = (n) => specs.flat().find((s) => s.t === n).mode !== 'ext'

  let rels = ALL_RELATIONS.filter((r) => names.has(r.from) && names.has(r.to) && owned(r.from))
  if (d.overview) rels = rels.filter((r) => r.to !== 'users' || OVERVIEW_USER_LINKS.has(`${r.from}.${r.col}`))
  rels = rels.map((r) => ({ ...r }))
  for (const l of LOGICAL) if (names.has(l.from) && names.has(l.to) && owned(l.from)) rels.push({ ...l, logical: true, mandatory: true, one: false })

  // Columnas que deben verse en las cajas externas.
  const refCols = new Map()
  for (const r of rels) { if (!refCols.has(r.to)) refCols.set(r.to, new Set()); refCols.get(r.to).add(r.toCol) }

  specs.forEach((lane, li) => {
    let cursor = 0
    for (const s of lane) {
      const b = makeBox(s.t, s.mode, refCols.get(s.t))
      cursor += s.dy || 0
      b.y = cursor
      b.lane = li
      cursor += b.h + (d.overview ? 30 : VGAP)
      boxes.set(s.t, b)
    }
  })

  // Lados y huecos que usa cada relación.
  const ends = []
  for (const r of rels) {
    const A = boxes.get(r.from), B = boxes.get(r.to)
    r.A = { box: A, role: 'child', y: d.overview ? null : rowY(A, r.col) }
    r.B = { box: B, role: 'parent', y: null }
    if (A.lane < B.lane) { r.A.side = 'right'; r.B.side = 'left'; r.gaps = A.lane === B.lane - 1 ? [A.lane] : [A.lane, B.lane - 1] }
    else if (A.lane > B.lane) { r.A.side = 'left'; r.B.side = 'right'; r.gaps = A.lane === B.lane + 1 ? [B.lane] : [A.lane - 1, B.lane] }
    else { r.A.side = 'right'; r.B.side = 'right'; r.gaps = [A.lane] }
    r.long = r.gaps.length === 2
    r.A.other = r.B; r.B.other = r.A
    ends.push(r.A, r.B)
  }

  // Puntos de llegada: el hijo se ancla en la fila de su FK; el resto se reparte en el lado.
  const groups = new Map()
  for (const e of ends) {
    const k = `${e.box.name}|${e.side}`
    if (!groups.has(k)) groups.set(k, [])
    groups.get(k).push(e)
  }
  for (const list of groups.values()) {
    const free = list.filter((e) => e.y == null)
    if (!free.length) continue
    const box = free[0].box
    const refY = (e) => (e.other.y != null ? e.other.y : e.other.box.y + e.other.box.h / 2)
    free.sort((a, b) => refY(a) - refY(b))
    if (box.rows.length) {
      // Una sola llegada va a la fila de la PK; varias se reparten entre la cabecera
      // y la PK para no apuntar a columnas que no participan en la relación.
      const pkRow = rowY(box, box.rows.find((r) => r.badges.includes('PK'))?.name) ?? box.y + HEAD / 2
      if (free.length === 1) free[0].y = pkRow
      else {
        const step = Math.min(13, (pkRow - box.y - 7) / (free.length - 1))
        free.forEach((e, i) => (e.y = pkRow - (free.length - 1 - i) * step))
      }
    } else {
      free.forEach((e, i) => (e.y = box.y + 6 + ((box.h - 12) * (i + 1)) / (free.length + 1)))
    }
  }
  // Cajas externas con muchas llegadas: se agranda la caja para separarlas.
  for (const b of boxes.values()) {
    if (b.mode !== 'ext') continue
    for (const side of ['left', 'right']) {
      const list = ends.filter((e) => e.box === b && e.side === side).sort((p, q) => p.y - q.y)
      if (list.length < 2) continue
      const first = rowY(b, b.rows[0]?.name) ?? b.y + HEAD / 2
      list.forEach((e, i) => (e.y = first + i * 12))
      b.h = Math.max(b.h, first - b.y + (list.length - 1) * 12 + 14)
    }
  }
  // Recalcula la pila de cada carril por si alguna caja creció.
  specs.forEach((lane) => {
    let cursor = 0
    for (const s of lane) {
      const b = boxes.get(s.t)
      cursor += s.dy || 0
      const shift = cursor - b.y
      if (shift) { for (const e of ends) if (e.box === b) e.y += shift; b.y = cursor }
      cursor += b.h + (d.overview ? 30 : VGAP)
    }
  })

  // Relaciones entre carriles no contiguos: cruzan los carriles intermedios por la
  // franja libre (entre cajas) más cercana a sus extremos.
  const laneBoxes = specs.map((lane) => lane.map((s) => boxes.get(s.t)))
  const maxY = Math.max(...[...boxes.values()].map((b) => b.y + b.h))
  const crossings = []
  for (const r of rels.filter((q) => q.long).sort((p, q) => Math.abs(p.A.box.lane - p.B.box.lane) - Math.abs(q.A.box.lane - q.B.box.lane))) {
    const lo = Math.min(r.A.box.lane, r.B.box.lane), hi = Math.max(r.A.box.lane, r.B.box.lane)
    const free = (y) => {
      for (let l = lo + 1; l < hi; l++) if (laneBoxes[l].some((b) => y > b.y - 6 && y < b.y + b.h + 6)) return false
      return !crossings.some((c) => Math.abs(c.y - y) < 6 && c.lo < hi && lo < c.hi)
    }
    let best = null
    for (let y = -40; y <= maxY + 120; y += 2) {
      if (!free(y)) continue
      const cost = Math.abs(y - r.A.y) + Math.abs(y - r.B.y)
      if (!best || cost < best.cost) best = { y, cost }
    }
    r.hy = best.y
    crossings.push({ y: best.y, lo, hi })
  }

  // Pistas verticales en cada hueco.
  const legs = new Map()
  for (const r of rels) {
    r.legs = []
    if (!r.long) {
      const lo = Math.min(r.A.y, r.B.y), hi = Math.max(r.A.y, r.B.y)
      r.legs.push({ gap: r.gaps[0], span: [lo, hi], r })
    } else {
      r.legs.push({ gap: r.gaps[0], span: [Math.min(r.A.y, r.hy), Math.max(r.A.y, r.hy)], r, end: 'A' })
      r.legs.push({ gap: r.gaps[1], span: [Math.min(r.B.y, r.hy), Math.max(r.B.y, r.hy)], r, end: 'B' })
    }
    for (const leg of r.legs) { if (!legs.has(leg.gap)) legs.set(leg.gap, []); legs.get(leg.gap).push(leg) }
  }
  const tracksIn = new Map()
  for (const [gap, list] of legs) tracksIn.set(gap, intervalTracks(list, (l) => l.span))

  // Posiciones horizontales.
  const nLanes = specs.length
  const laneW = specs.map((lane) => Math.max(...lane.map((s) => boxes.get(s.t).w)))
  const gapW = (g) => Math.max(MIN_GAP, 2 * GPAD + Math.max(0, (tracksIn.get(g) || 0) - 1) * TSP)
  const laneX = []
  let cx = MARGIN
  for (let l = 0; l < nLanes; l++) { laneX.push(cx); cx += laneW[l] + gapW(l) }
  for (const b of boxes.values()) b.x = laneX[b.lane] + (laneW[b.lane] - b.w) / 2
  const trackX = (gap, t) => {
    const n = tracksIn.get(gap) || 1
    const start = laneX[gap] + laneW[gap]
    const width = gapW(gap)
    return start + (width - (n - 1) * TSP) / 2 + t * TSP
  }
  const sideX = (e) => (e.side === 'right' ? e.box.x + e.box.w : e.box.x)

  const topY = Math.min(0, ...rels.filter((r) => r.long).map((r) => r.hy - 12))

  for (const r of rels) {
    const ax = sideX(r.A), bx = sideX(r.B)
    if (!r.long) {
      const tx = trackX(r.legs[0].gap, r.legs[0].track)
      r.points = [[ax, r.A.y], [tx, r.A.y], [tx, r.B.y], [bx, r.B.y]]
    } else {
      const x1 = trackX(r.legs[0].gap, r.legs[0].track), x2 = trackX(r.legs[1].gap, r.legs[1].track)
      r.points = [[ax, r.A.y], [x1, r.A.y], [x1, r.hy], [x2, r.hy], [x2, r.B.y], [bx, r.B.y]]
    }
  }

  // El último hueco solo se reserva si lo usan relaciones del mismo carril.
  const last = nLanes - 1
  const width = laneX[last] + laneW[last] + (tracksIn.has(last) ? gapW(last) : MARGIN)
  const height = Math.max(maxY, ...rels.filter((r) => r.long).map((r) => r.hy + 12))
  return { boxes, rels, width, height, topY }
}

// ---------------------------------------------------------------------------
// Dibujo
// ---------------------------------------------------------------------------

const PALETTE = ['#37474F', '#1565C0', '#AD1457', '#2E7D32', '#E65100', '#6A1B9A', '#00838F', '#795548', '#C62828', '#283593']

function marker(e, kind, color) {
  // kind: one (||), zeroOne (o|), many (o<)
  const d = e.side === 'right' ? 1 : -1
  const x0 = e.side === 'right' ? e.box.x + e.box.w : e.box.x
  const y = e.y
  const p = []
  if (kind === 'many') {
    p.push(`<path d="M${x0} ${y - 6} L${x0 + d * 11} ${y} L${x0} ${y + 6}" fill="none" stroke="${color}" stroke-width="1.4"/>`)
    p.push(`<circle cx="${x0 + d * 17}" cy="${y}" r="4" fill="#fff" stroke="${color}" stroke-width="1.4"/>`)
  } else {
    p.push(`<line x1="${x0 + d * 8}" x2="${x0 + d * 8}" y1="${y - 6}" y2="${y + 6}" stroke="${color}" stroke-width="1.5"/>`)
    if (kind === 'one') p.push(`<line x1="${x0 + d * 13}" x2="${x0 + d * 13}" y1="${y - 6}" y2="${y + 6}" stroke="${color}" stroke-width="1.5"/>`)
    else p.push(`<circle cx="${x0 + d * 17}" cy="${y}" r="4" fill="#fff" stroke="${color}" stroke-width="1.4"/>`)
  }
  return p.join('')
}

function cardText(e, text, color) {
  const d = e.side === 'right' ? 1 : -1
  const x0 = e.side === 'right' ? e.box.x + e.box.w : e.box.x
  return `<text x="${x0 + d * 24}" y="${e.y - 4}" text-anchor="${d > 0 ? 'start' : 'end'}" font-family="Segoe UI, Arial" font-size="9.5" font-weight="600" fill="${color}">${text}</text>`
}

function legendSvg(x0, y0, overview) {
  const out = []
  const item = (x, y, kind, label) => {
    const fake = { side: 'right', box: { x: x, w: 0 }, y }
    out.push(`<line x1="${x}" x2="${x + 46}" y1="${y}" y2="${y}" stroke="#37474F" stroke-width="1.4"/>`)
    out.push(marker(fake, kind, '#37474F'))
    out.push(`<text x="${x + 54}" y="${y + 4}" font-family="Segoe UI, Arial" font-size="11.5" fill="#222">${label}</text>`)
  }
  out.push(`<text x="${x0}" y="${y0}" font-family="Segoe UI, Arial" font-size="12.5" font-weight="700" fill="#222">Simbología</text>`)
  item(x0, y0 + 22, 'one', 'Exactamente uno (FK obligatoria, NOT NULL)')
  item(x0, y0 + 44, 'zeroOne', 'Cero o uno (FK opcional, o lado 1:1)')
  item(x0, y0 + 66, 'many', 'Cero o muchos')
  const c2 = x0 + 330
  const badge = (x, y, t, fill, tc, label) => {
    out.push(`<rect x="${x}" y="${y - 9}" width="21" height="12" rx="2.5" fill="${fill}"/><text x="${x + 10.5}" y="${y}" text-anchor="middle" font-family="Segoe UI, Arial" font-size="8.5" font-weight="700" fill="${tc}">${t}</text>`)
    out.push(`<text x="${x + 30}" y="${y + 1}" font-family="Segoe UI, Arial" font-size="11.5" fill="#222">${label}</text>`)
  }
  badge(c2, y0 + 26, 'PK', '#F2C200', '#222', 'Llave primaria')
  badge(c2, y0 + 48, 'FK', '#3C7DD9', '#fff', 'Llave foránea')
  badge(c2, y0 + 70, 'UQ', '#7E57C2', '#fff', 'Única (UNIQUE)')
  const c3 = c2 + 170
  out.push(`<text x="${c3}" y="${y0 + 27}" font-family="Segoe UI, Arial" font-size="9" font-weight="700" fill="#8A939C">NN</text><text x="${c3 + 22}" y="${y0 + 27}" font-family="Segoe UI, Arial" font-size="11.5" fill="#222">Columna NOT NULL</text>`)
  out.push(`<text x="${c3}" y="${y0 + 49}" font-family="Consolas, monospace" font-size="10.5" fill="#5E35B1">UQ*</text><text x="${c3 + 28}" y="${y0 + 49}" font-family="Segoe UI, Arial" font-size="11.5" fill="#222">Índice único parcial o por expresión</text>`)
  if (overview) {
    out.push(`<text x="${c3}" y="${y0 + 71}" font-family="Segoe UI, Arial" font-size="11.5" fill="#222">Las referencias de auditoría a users se ven en los diagramas por módulo.</text>`)
    let mx = x0
    out.push(`<text x="${mx}" y="${y0 + 104}" font-family="Segoe UI, Arial" font-size="12.5" font-weight="700" fill="#222">Módulos</text>`)
    mx += 70
    for (const m of Object.values(MODULES)) {
      out.push(`<rect x="${mx}" y="${y0 + 93}" width="16" height="13" rx="3" fill="${m.color}"/><text x="${mx + 22}" y="${y0 + 104}" font-family="Segoe UI, Arial" font-size="11.5" fill="#222">${esc(m.name)}</text>`)
      mx += 22 + m.name.length * 6.4 + 22
    }
  } else {
    out.push(`<rect x="${c3}" y="${y0 + 62}" width="22" height="13" rx="3" fill="#fff" stroke="#7A8591" stroke-dasharray="4 2"/><text x="${c3 + 30}" y="${y0 + 73}" font-family="Segoe UI, Arial" font-size="11.5" fill="#222">Tabla de otro módulo</text>`)
    out.push(`<line x1="${c3 + 170}" x2="${c3 + 205}" y1="${y0 + 68}" y2="${y0 + 68}" stroke="#7A8591" stroke-width="1.4" stroke-dasharray="5 3"/><text x="${c3 + 212}" y="${y0 + 73}" font-family="Segoe UI, Arial" font-size="11.5" fill="#222">Relación lógica sin FK</text>`)
  }
  return { svg: out.join(''), width: overview ? 1500 : 900, height: overview ? 112 : 86 }
}

function renderDiagram(d, index) {
  const L = layout(d)
  const parts = []
  const colorOf = new Map()
  L.rels.forEach((r, i) => colorOf.set(r, r.logical ? '#7A8591' : PALETTE[i % PALETTE.length]))

  // Primero las líneas, luego las cajas encima y al final los extremos.
  for (const r of L.rels) {
    const c = colorOf.get(r)
    const dpath = r.points.map((p, i) => `${i ? 'L' : 'M'}${p[0].toFixed(1)} ${p[1].toFixed(1)}`).join(' ')
    parts.push(`<path d="${dpath}" fill="none" stroke="#fff" stroke-width="4" opacity="0.85"/>`)
    parts.push(`<path d="${dpath}" fill="none" stroke="${c}" stroke-width="1.4"${r.logical ? ' stroke-dasharray="6 4"' : ''}/>`)
  }
  const boxesSvg = [...L.boxes.values()].map(renderBox)
  const ends = []
  for (const r of L.rels) {
    const c = colorOf.get(r)
    ends.push(marker(r.A, r.one ? 'zeroOne' : 'many', c))
    ends.push(marker(r.B, r.mandatory ? 'one' : 'zeroOne', c))
    if (!d.overview) {
      ends.push(cardText(r.A, r.one ? '0..1' : '0..N', c))
      ends.push(cardText(r.B, r.mandatory ? '1' : '0..1', c))
    }
  }

  // Tablas de infraestructura en la vista general: una franja inferior sin relaciones.
  let infraSvg = ''
  let bottom = L.height
  if (d.infra) {
    const top = bottom + 40
    let ix = MARGIN
    const items = d.infra.map((n) => makeBox(n, 'compact'))
    infraSvg += `<text x="${MARGIN}" y="${top}" font-family="Segoe UI, Arial" font-size="13" font-weight="700" fill="${MODULES.infraestructura.color}">${MODULES.infraestructura.name} (sin relaciones con el negocio)</text>`
    let rowTop = top + 12
    for (const b of items) {
      if (ix + b.w > L.width - MARGIN) { ix = MARGIN; rowTop += b.h + 14 }
      b.x = ix; b.y = rowTop; ix += b.w + 14
      infraSvg += renderBox(b)
    }
    bottom = rowTop + items[0].h
  }

  const titleH = 64
  const legend = legendSvg(MARGIN, 0, d.overview)
  const W = Math.ceil(Math.max(L.width, legend.width + 2 * MARGIN))
  const minY = Math.min(L.topY - 10, 0) - titleH
  const legendTop = bottom + 50
  const H = Math.ceil(legendTop + legend.height - minY + 20)
  const title = `Diagrama ${index}. ${d.title}`
  const subtitle = d.subtitle || `Módulo ${MODULES[d.module].name}: tablas, columnas, tipos, llaves y cardinalidad`
  const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 ${minY} ${W} ${H}" width="${W}" height="${H}">
<rect x="0" y="${minY}" width="${W}" height="${H}" fill="#fff"/>
<text x="${MARGIN}" y="${minY + 30}" font-family="Segoe UI, Arial" font-size="22" font-weight="700" fill="#1B1F24">${esc(title)}</text>
<text x="${MARGIN}" y="${minY + 52}" font-family="Segoe UI, Arial" font-size="13" fill="#5B6570">${esc(subtitle)} · Navidad Solidaria Municipal · PostgreSQL 17</text>
${parts.join('\n')}
${boxesSvg.join('\n')}
${ends.join('\n')}
${infraSvg}
<g transform="translate(0 ${legendTop})">${legend.svg}</g>
</svg>`
  return { svg, W, H, rels: L.rels.length, tables: [...L.boxes.values()].filter((b) => b.mode !== 'ext').length + (d.infra ? d.infra.length : 0) }
}

// ---------------------------------------------------------------------------
// Salida: SVG, PNG y PDF
// ---------------------------------------------------------------------------

mkdirSync(join(outDir, 'svg'), { recursive: true })
mkdirSync(join(outDir, 'png'), { recursive: true })
const work = join(tmpdir(), 'nsm-erd')
rmSync(work, { recursive: true, force: true })
mkdirSync(work, { recursive: true })

const rendered = DIAGRAMS.map((d, i) => ({ d, ...renderDiagram(d, i + 1) }))
const covered = new Set()
for (const r of rendered) if (!r.d.overview) for (const s of r.d.lanes.flat()) if (typeof s === 'string') covered.add(s)
const missing = [...tables.keys()].filter((t) => !covered.has(t))
if (missing.length) throw new Error(`Tablas sin diagrama de módulo: ${missing.join(', ')}`)

const chromeRun = (args) => {
  const res = spawnSync(chrome, ['--headless=new', '--disable-gpu', '--hide-scrollbars', '--no-first-run', '--no-default-browser-check', `--user-data-dir=${join(work, 'perfil')}`, ...args], { encoding: 'utf8', timeout: 180000 })
  if (res.status !== 0) throw new Error(`Chrome falló: ${res.stderr}`)
}

const summary = []
for (const r of rendered) {
  const name = `${String(DIAGRAMS.indexOf(r.d) + 1).padStart(2, '0')}-${r.d.id}`
  writeFileSync(join(outDir, 'svg', `${name}.svg`), r.svg)
  const html = join(work, `${name}.html`)
  writeFileSync(html, `<!doctype html><html><head><meta charset="utf-8"><style>html,body{margin:0;background:#fff}svg{display:block}</style></head><body>${r.svg}</body></html>`)
  const scale = Math.min(3, 3600 / r.W)
  chromeRun([`--force-device-scale-factor=${scale.toFixed(3)}`, `--window-size=${r.W},${r.H}`, `--screenshot=${join(outDir, 'png', `${name}.png`)}`, pathToFileURL(html).href])
  summary.push({ file: name, title: r.d.title, width: r.W, height: r.H, relations: r.rels, tables: r.tables })
}

// PDF: una portada y una lámina A3 por diagrama (horizontal o vertical según su forma).
const fks = constraints.filter((c) => c.type === 'f').length
const totalRelations = ALL_RELATIONS.length
const counts = {
  tables: tables.size, columns: schema.tables.reduce((n, t) => n + t.columns.length, 0), fks, relations: totalRelations,
  pks: constraints.filter((c) => c.type === 'p').length, checks: constraints.filter((c) => c.type === 'c').length,
  uniques: uniqueIndexes.length, oneToOne: ALL_RELATIONS.filter((r) => r.one).length,
}
const pages = rendered.map((r, i) => {
  const orient = r.W / r.H >= 1.15 ? 'land' : 'port'
  return `<section class="${orient}">${r.svg.replace('<svg ', '<svg preserveAspectRatio="xMidYMid meet" ').replace(/ width="\d+" height="\d+"/, '')}<footer>Navidad Solidaria Municipal · Modelo de datos · Lámina ${i + 2} de ${rendered.length + 1}</footer></section>`
})
const listItems = rendered.map((r, i) => `<li><b>Diagrama ${i + 1}. ${esc(r.d.title)}</b> — ${r.tables} tablas, ${r.rels} relaciones dibujadas</li>`).join('')
const cover = `<section class="land cover">
<h1>Modelo de datos</h1>
<h2>Navidad Solidaria Municipal · Proyecto Integrado (TIHI43)</h2>
<p>Diagrama entidad-relación físico generado desde el catálogo de PostgreSQL 17 después de aplicar las ${schema.tables.some((t) => t.name === 'migrations') ? '' : ''}migraciones de Laravel del proyecto en una base local.</p>
<div class="kpis">
<div><b>${counts.tables}</b><span>tablas</span></div><div><b>${counts.columns}</b><span>columnas</span></div>
<div><b>${counts.pks}</b><span>llaves primarias</span></div><div><b>${counts.fks}</b><span>llaves foráneas</span></div>
<div><b>${counts.uniques}</b><span>índices únicos</span></div><div><b>${counts.checks}</b><span>restricciones CHECK</span></div>
</div>
<h3>Contenido</h3><ol>${listItems}</ol>
<h3>Cómo leer los diagramas</h3>
<ul>
<li>Notación pata de gallo (Information Engineering). Cada línea une la columna FK de la tabla hija con la tabla padre.</li>
<li>Lado padre: <b>1</b> si la FK es NOT NULL; <b>0..1</b> si admite nulos. Lado hijo: <b>0..N</b>, salvo que la FK sea UNIQUE o PK, en cuyo caso la relación es 1:1 (<b>0..1</b>).</li>
<li>Las ${fks} llaves foráneas forman ${totalRelations} relaciones: algunas FK compuestas refuerzan a una simple sobre la misma tabla (por ejemplo, que la entrega y su autorización sean de la misma inscripción) y se dibujan como una sola línea.</li>
<li>Las tablas de otro módulo aparecen con borde punteado y solo con las columnas referenciadas. La vista general omite las referencias de auditoría a users (creado por, aprobado por…), que sí están en cada módulo.</li>
<li>model_has_roles y model_has_permissions se relacionan con users de forma polimórfica (Spatie Permission), sin FK física: se dibujan con línea punteada.</li>
</ul>
</section>`
const pdfHtml = join(work, 'modelo.html')
writeFileSync(pdfHtml, `<!doctype html><html lang="es"><head><meta charset="utf-8"><style>
@page land { size: A3 landscape; margin: 9mm }
@page port { size: A3 portrait; margin: 9mm }
html,body{margin:0;font-family:"Segoe UI",Arial,sans-serif;color:#1B1F24}
section{position:relative;break-after:page;display:flex;align-items:center;justify-content:center}
section:last-child{break-after:auto}
section.land{page:land;width:402mm;height:278mm}
section.port{page:port;width:278mm;height:402mm}
section svg{width:100%;height:calc(100% - 8mm)}
footer{position:absolute;bottom:0;right:0;font-size:9pt;color:#6B7580}
.cover{flex-direction:column;align-items:flex-start;justify-content:flex-start;padding:14mm 18mm;box-sizing:border-box}
.cover h1{font-size:34pt;margin:0 0 4mm}
.cover h2{font-size:16pt;font-weight:500;color:#44505C;margin:0 0 8mm}
.cover p,.cover li{font-size:12.5pt;line-height:1.45}
.cover h3{font-size:15pt;margin:9mm 0 2mm}
.kpis{display:flex;gap:6mm;margin-top:6mm}
.kpis div{border:1px solid #D5DAE0;border-radius:3mm;padding:4mm 7mm;text-align:center}
.kpis b{display:block;font-size:24pt;color:#1F4E79}
.kpis span{font-size:10.5pt;color:#5B6570}
</style></head><body>${cover}${pages.join('')}</body></html>`)
chromeRun(['--no-pdf-header-footer', `--print-to-pdf=${resolve(pdfOut)}`, pathToFileURL(pdfHtml).href])

writeFileSync(join(outDir, 'diagramas.json'), JSON.stringify({ counts, diagrams: summary }, null, 2))
console.log(JSON.stringify({ counts, diagrams: summary }, null, 1))
