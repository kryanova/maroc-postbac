// UI wiring: keypad, keyboard, history, memory, theme.
import { evaluate, setAngle, getAngle, getScope, math, format } from './engine.js';
import { initPanels } from './panels.js';

const $ = (id) => document.getElementById(id);
const expr = $('expr'), result = $('result');
const STORAGE_PREFIX = 'mpbCalculator:';
const safeGet = (k) => { try { return localStorage.getItem(STORAGE_PREFIX + k); } catch { return null; } };
const safeSet = (k, v) => { try { localStorage.setItem(STORAGE_PREFIX + k, v); } catch { /* storage blocked */ } };

let memory = 0;
let justEvaluated = false;
let history = [];
try { history = JSON.parse(safeGet('history') || '[]'); } catch { history = []; }
if (!Array.isArray(history)) history = [];

// ---- Key definitions: [label, insert, aria-label, class] ----
const KEYS = [
  ['AC', 'clear', 'Tout effacer', 'op'], ['(', '(', 'Parenthèse ouvrante'], [')', ')', 'Parenthèse fermante'], ['%', '%', 'Pourcentage', 'op'],
  ['7', '7'], ['8', '8'], ['9', '9'], ['÷', '÷', 'Diviser', 'op'],
  ['4', '4'], ['5', '5'], ['6', '6'], ['×', '×', 'Multiplier', 'op'],
  ['1', '1'], ['2', '2'], ['3', '3'], ['−', '−', 'Soustraire', 'op'],
  ['±', 'neg', 'Changer le signe', 'op'], ['0', '0'], ['.', '.', 'Séparateur décimal'], ['+', '+', 'Additionner', 'op'],
  ['=', 'eval', 'Calculer', 'eq'],
];
const MEM = [['MC', 'mc', 'Effacer la mémoire'], ['MR', 'mr', 'Rappeler la mémoire'], ['M+', 'mplus', 'Ajouter à la mémoire'], ['M−', 'mminus', 'Soustraire de la mémoire'], ['⌫', 'back', 'Effacer le dernier caractère']];

const SCI = {
  Trigonométrie: [['sin', 'sin('], ['cos', 'cos('], ['tan', 'tan('], ['sin⁻¹', 'asin('], ['cos⁻¹', 'acos('], ['tan⁻¹', 'atan('],
    ['sinh', 'sinh('], ['cosh', 'cosh('], ['tanh', 'tanh('], ['sinh⁻¹', 'asinh('], ['cosh⁻¹', 'acosh('], ['tanh⁻¹', 'atanh(']],
  Fonctions: [['log', 'log10('], ['ln', 'ln('], ['log₂', 'log2('], ['eˣ', 'e^('], ['10ˣ', '10^('], ['xʸ', '^'],
    ['√', '√('], ['∛', '∛('], ['ʸ√x', 'nthRoot('], ['n!', '!'], ['|x|', 'abs('], ['mod', ' mod '], ['ans', 'ans'], [',', ',']],
  Constantes: [['π', 'π'], ['e', 'e'], ['φ', 'φ'], ['c', 'c'], ['h', 'h'], ['G', 'G'], ['Nₐ', 'Na'], ['k', 'k'], ['i', 'i']],
  'Complexes, bases et logique': [['0b', '0b'], ['0o', '0o'], ['0x', '0x'], ['AND', ' AND '], ['OR', ' OR '], ['XOR', ' XOR '], ['NOT', 'NOT '], ['<<', ' << '], ['>>', ' >> '], ['=', ' = ']],
};

function keyButton([label, act, aria, cls = '']) {
  const b = document.createElement('button');
  b.type = 'button';
  b.className = `k ${cls}`.trim();
  b.textContent = label;
  b.setAttribute('aria-label', aria || label);
  b.dataset.act = act;
  b.dataset.name = aria || label;
  return b;
}

function buildKeys() {
  $('keys').replaceChildren(...KEYS.map((k) => keyButton(k)));
  $('memrow').replaceChildren(...MEM.map((k, i) => {
    const b = keyButton(k);
    if (i < 4) b.setAttribute('aria-keyshortcuts', `Alt+${i + 1}`);
    return b;
  }));
  const sci = $('scikeys');
  sci.replaceChildren();
  for (const [title, keys] of Object.entries(SCI)) {
    const h = document.createElement('h3'); h.textContent = title;
    const g = document.createElement('div'); g.className = 'kgrid';
    g.replaceChildren(...keys.map(([l, ins]) => keyButton([l, ins, l, 'fn'])));
    sci.append(h, g);
  }
  const angle = $('angle');
  angle.replaceChildren(...['deg', 'rad', 'grad'].map((m) => {
    const b = document.createElement('button');
    b.type = 'button'; b.role = 'radio'; b.dataset.angle = m; b.textContent = m.toUpperCase();
    b.setAttribute('aria-checked', String(getAngle() === m));
    return b;
  }));
}

// ---- Editing helpers ----
function insert(text) {
  if (justEvaluated) {
    const startsOp = /^[+×÷−^!%]|^ (mod|AND|OR|XOR|<<|>>)/.test(text);
    expr.value = startsOp ? 'ans' : '';
    justEvaluated = false;
  }
  const s = expr.selectionStart ?? expr.value.length, e = expr.selectionEnd ?? s;
  expr.setRangeText(text, s, e, 'end');
  expr.focus();
  preview();
}

function setResult(text, cls = '') {
  result.className = `result ${cls}`.trim();
  result.textContent = text;
}

function preview() {
  if (!expr.value.trim()) return setResult('0');
  try { setResult(evaluate(expr.value, false).text || '0'); } catch { /* incomplete input: keep last preview */ }
}

function commit() {
  const src = expr.value.trim();
  if (!src) return;
  try {
    const { text } = evaluate(src);
    setResult(text, 'final pop');
    justEvaluated = true;
    addHistory(src, text);
    renderDefined();
  } catch (err) {
    setResult(err.message, 'err');
  }
}

function currentValue() {
  try { return math.number(evaluate(expr.value || '0', false).value); } catch { return NaN; }
}

// True when value is exactly `−( ... )` with the first "(" closing at the very end.
function wrapped(v) {
  if (!v.startsWith('−(')) return false;
  let depth = 0;
  for (let i = 1; i < v.length; i++) {
    if (v[i] === '(') depth++;
    else if (v[i] === ')' && --depth === 0) return i === v.length - 1;
  }
  return false;
}

function act(a) {
  switch (a) {
    case 'clear': expr.value = ''; justEvaluated = false; setResult('0'); expr.focus(); return;
    case 'back': expr.value = expr.value.slice(0, -1); justEvaluated = false; preview(); return;
    case 'neg': expr.value = wrapped(expr.value) ? expr.value.slice(2, -1) : expr.value ? `−(${expr.value})` : ''; preview(); return;
    case 'eval': return commit();
    case 'mc': memory = 0; break;
    case 'mr': insert(String(memory)); break;
    case 'mplus': case 'mminus': {
      const v = currentValue();
      if (!Number.isFinite(v)) return setResult('La mémoire nécessite une valeur numérique', 'err');
      memory += a === 'mplus' ? v : -v;
      break;
    }
    default: return insert(a);
  }
  $('memrow').firstElementChild.classList.toggle('on', memory !== 0);
  annunciators();
  $('memrow').children[1].title = `Mémoire : ${format(memory)}`;
}

// ---- History ----
function addHistory(e, r) {
  history.push({ e, r });
  safeSet('history', JSON.stringify(history));
  renderHistory();
}

function historyCsv() {
  const q = (s) => `"${String(s).replace(/"/g, '""')}"`;
  return ['expression,résultat', ...history.map((h) => `${q(h.e)},${q(h.r)}`)].join('\n');
}

function renderHistory() {
  $('histempty').hidden = history.length > 0;
  $('history').replaceChildren(...history.slice().reverse().map((h) => {
    const li = document.createElement('li');
    const b = document.createElement('button');
    b.type = 'button';
    b.setAttribute('aria-label', `Réutiliser ${h.e}, résultat ${h.r}`);
    const e = document.createElement('span'); e.className = 'he'; e.textContent = h.e;
    const r = document.createElement('span'); r.className = 'hr'; r.textContent = `= ${h.r}`;
    b.append(e, r);
    b.addEventListener('click', () => { expr.value = h.e; justEvaluated = false; expr.focus(); preview(); });
    li.append(b);
    return li;
  }));
}

function renderHistTools() {
  const mk = (label, fn) => {
    const b = keyButton([label, label, `${label} dans l’historique`]);
    b.addEventListener('click', fn);
    return b;
  };
  $('histtools').replaceChildren(
    mk('CSV', () => {
      const a = document.createElement('a');
      a.href = URL.createObjectURL(new Blob([historyCsv()], { type: 'text/csv' }));
      a.download = 'calc-history.csv'; a.click(); URL.revokeObjectURL(a.href);
    }),
    mk('Copier', () => navigator.clipboard?.writeText(historyCsv())),
  );
}

function renderDefined() {
  const names = Object.entries(getScope()).filter(([k]) => !['pi', 'e', 'phi', 'c', 'h', 'G', 'Na', 'k', 'ans'].includes(k));
  const el = $('defined');
  el.hidden = !names.length;
  el.textContent = names.map(([k, v]) => (typeof v === 'function' ? `${k}(…) définie` : `${k} = ${format(v)}`)).join('  ·  ');
}

// ---- Wiring ----
function annunciators() {
  $('an-angle').textContent = getAngle().toUpperCase();
  $('an-mem').classList.toggle('on', memory !== 0);
}

document.addEventListener('click', (e) => {
  const k = e.target.closest('.k[data-act]');
  if (k && k.closest('#keys, #memrow, #scikeys')) {
    return act(k.dataset.act);
  }
  const a = e.target.closest('#angle button');
  if (a) {
    setAngle(a.dataset.angle);
    for (const b of $('angle').children) b.setAttribute('aria-checked', String(b === a));
    annunciators();
    preview();
  }
});

expr.addEventListener('input', () => { justEvaluated = false; preview(); });
expr.addEventListener('keydown', (e) => {
  if (e.key === 'Enter') { e.preventDefault(); commit(); }
  else if (e.key === 'Escape') act('clear');
});
document.addEventListener('keydown', (e) => {
  const dm = /^Digit([1-4])$/.exec(e.code);
  if (e.altKey && dm) { e.preventDefault(); act(MEM[dm[1] - 1][1]); return; }
  const t = e.target;
  const editing = t.closest?.('input, textarea, select, dialog, button, [role=tab], [role=radio]');
  if (!editing && e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) expr.focus();
});

$('theme').addEventListener('click', () => {
  const t = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
  document.documentElement.dataset.theme = t;
  safeSet('theme', t);
  panels.redraw();
});

const panels = initPanels($('tabs'), $('panel'));
annunciators();
buildKeys();
renderHistTools();
renderHistory();
renderDefined();
expr.focus();

if (window.parent !== window) {
  const publishHeight = () => window.parent.postMessage({
    type: 'mpb-calculator:resize',
    height: Math.ceil(Math.max(document.documentElement.scrollHeight, document.body.scrollHeight)),
  }, location.origin);
  const resizeObserver = new ResizeObserver(() => requestAnimationFrame(publishHeight));
  resizeObserver.observe(document.documentElement);
  resizeObserver.observe(document.body);
  window.addEventListener('resize', publishHeight);
  window.addEventListener('load', publishHeight);
}
