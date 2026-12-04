<?php
// ──────────────────────────────────────────
//  abcMusic — Libro de recuerdos de la canción (ES)
//  <este site>/libro/{uuid}   (o mesmo uuid da página da canção)
//
//  Um álbum: páginas só de foto e páginas só de texto, com a canção tocando.
//  Lê a MESMA linha da tabela `presentes` que a página da canção (index.php)
//  e a coluna `libro` (jsonb), gravada pelo portal:
//    { "dedicatoria": "…",
//      "paginas": [ { "foto": "fotos/<pasta>/1.jpg" },              ← foto na página inteira
//                   { "foto": "fotos/<pasta>/2.jpg", "margem": true }, ← foto inteira, com margem
//                   { "titulo": "…", "texto": "…" } ] }               ← página de texto
//  A página põe sozinha a dedicatória (1ª) e o fim (última). Foto deitada entra
//  sempre com margem. Sem livro (ou sem nenhuma foto): vai pra página da canção.
//  Canção com outra versão (outro ritmo): o livro é um só e a versão que toca
//  vai FIXA NO LINK — /libro/{uuid}?v=2 toca a outra (`libro.outra`, gravado pelo
//  portal: { ritmo, audio, pagina }). Quem escolhe é quem comprou, no app; quem
//  recebe o link não troca nada (decisão do João, 2026-12-02).
//  NÃO tem edição: o cliente não altera foto nem texto depois de pronto (decisão
//  do João, 2026-12-02). Desenho: dev-local-v3/previa-pagina/livro.html; este
//  arquivo é GERADO a partir dele (dev-local-v3/gerar-libro-php.cjs).
// ──────────────────────────────────────────

$path = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
$uuid = preg_replace('/[^a-f0-9\-]/i', '', basename($path));

if (strlen($uuid) !== 36) {
    http_response_code(404);
    die('Libro no encontrado.');
}

// O mesmo endereço do funil que está no index.php (botão "Crear").
// ⚠ AVISO: quando os testes da V3 terminarem, trocar AQUI E NO index.php para
//   https://abcmusic-es-quiz-v3.netlify.app
define('SITE_URL', 'https://abcmusic-es-quiz-v2.netlify.app');
define('SUPABASE_URL',   'https://baltzukuszagxcgkfrpi.supabase.co');
define('SUPABASE_KEY',   'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJpc3MiOiJzdXBhYmFzZSIsInJlZiI6ImJhbHR6dWt1c3phZ3hjZ2tmcnBpIiwicm9sZSI6ImFub24iLCJpYXQiOjE3NzczMTg4MjMsImV4cCI6MjA5Mjg5NDgyM30.gcRHTzssV3OsbObvnpnbROrrpA8Dn6zZz9j_qDJdw0s');
define('SUPABASE_TABLE', 'presentes');

$api = SUPABASE_URL . '/rest/v1/' . SUPABASE_TABLE . '?uuid=eq.' . urlencode($uuid) . '&limit=1';
$ch  = curl_init($api);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => [
        'apikey: '        . SUPABASE_KEY,
        'Authorization: Bearer ' . SUPABASE_KEY,
    ],
]);
$resp = curl_exec($ch);
curl_close($ch);

$rows = json_decode($resp, true);
if (empty($rows) || !isset($rows[0]['uuid'])) {
    http_response_code(404);
    die('Libro no encontrado.');
}

$m     = $rows[0];
$libro = $m['libro'] ?? null;
if (is_string($libro)) $libro = json_decode($libro, true);

// Só entra o que a página sabe desenhar: foto guardada no bucket `fotos` ou texto.
$paginas = [];
$capa    = '';
foreach ((is_array($libro) && is_array($libro['paginas'] ?? null) ? $libro['paginas'] : []) as $p) {
    if (!is_array($p)) continue;
    $foto = (string)($p['foto'] ?? '');
    if ($foto !== '') {
        if (!preg_match('#^fotos/[A-Za-z0-9_./-]+$#', $foto) || strpos($foto, '..') !== false) continue;
        $pg = ['foto' => SUPABASE_URL . '/storage/v1/object/public/' . $foto];
        if (!empty($p['margem'])) $pg['margem'] = true;
        if ($capa === '') $capa = $pg['foto'];
        $paginas[] = $pg;
    } elseif (trim((string)($p['texto'] ?? '')) !== '') {
        $paginas[] = ['titulo' => (string)($p['titulo'] ?? ''), 'texto' => (string)$p['texto']];
    }
}

// Sem livro pronto: a pessoa cai na página da canção.
if ($capa === '') {
    header('Location: /' . $uuid, true, 302);
    exit;
}

// Qual versão toca: a original, ou a do outro ritmo quando o link termina em ?v=2
// (e ela existe). Os links pra canção acompanham: vão pra página daquela versão.
$audio   = (string)($m['audio_url'] ?? '');
$cancion = '/' . $uuid;
$outra   = is_array($libro) && is_array($libro['outra'] ?? null) ? $libro['outra'] : [];
$v2      = ($_GET['v'] ?? '') === '2'
        && strpos((string)($outra['audio'] ?? ''), SUPABASE_URL . '/storage/v1/object/public/') === 0;
if ($v2) {
    $audio = (string)$outra['audio'];
    if (preg_match('#/([a-f0-9-]{36})/?$#i', (string)($outra['pagina'] ?? ''), $u)) $cancion = '/' . $u[1];
}

$nome = trim((string)($m['nome'] ?? ''));
if (function_exists('mb_strtoupper')) $nome = mb_strtoupper(mb_substr($nome, 0, 1)) . mb_substr($nome, 1);   // "laura" → "Laura"
$nome_html = htmlspecialchars($nome !== '' ? $nome : 'ti');
$capa_html = htmlspecialchars($capa);

// O que a página usa, entregue ao JavaScript (os HEX_* impedem que um texto
// feche a tag <script>).
$dados = json_encode([
    'nome'        => $nome,
    'audio'       => $audio,
    'v2'          => $v2,
    'capa'        => $capa,
    'dedicatoria' => (string)($libro['dedicatoria'] ?? ''),
    'paginas'     => $paginas,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}';

header('Cache-Control: no-cache');
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#E7E4DE">
  <meta property="og:title"       content="Un libro para <?= $nome_html ?> 📖">
  <meta property="og:description" content="Nuestra historia, con tu canción.">
  <meta property="og:image"       content="<?= $capa_html ?>">
  <title>Un libro para <?= $nome_html ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,600;1,500&family=DM+Sans:ital,wght@0,400;0,500;1,400&display=swap" rel="stylesheet">
  <style>
    :root {
      --titulo: "Playfair Display", Georgia, serif;
      --texto-f: "DM Sans", -apple-system, "Segoe UI", Roboto, sans-serif;
      --mesa: #E7E4DE; --papel: #FEFDFB;
      --tinta: #1E1C1A; --tinta-2: rgba(30, 28, 26, .74); --tinta-3: rgba(30, 28, 26, .44); --fio: rgba(30, 28, 26, .14);
    }
    * { box-sizing: border-box; margin: 0; padding: 0; -webkit-tap-highlight-color: transparent; }
    html { -webkit-text-size-adjust: 100%; }
    body { font: 16px/1.5 var(--texto-f); color: var(--tinta); min-height: 100dvh; -webkit-font-smoothing: antialiased; overflow: hidden;
      background: radial-gradient(120% 90% at 50% 30%, #F1EFEA, var(--mesa) 60%, #D9D5CD); }
    button { font: inherit; color: inherit; cursor: pointer; border: 0; background: none; touch-action: manipulation; }
    button svg, a svg { pointer-events: none; }
    a { color: inherit; text-decoration: none; }
    img { display: block; }

    #tela { height: 100dvh; display: grid; grid-template-rows: auto 1fr auto; max-width: 1200px; margin: 0 auto; padding: 0 14px; }

    /* ---------- topo: só dois ícones discretos ---------- */
    .topo { display: flex; align-items: center; justify-content: space-between; min-height: 52px; padding-top: calc(env(safe-area-inset-top) + 6px); }
    .ic { width: 42px; height: 42px; border-radius: 50%; display: grid; place-items: center; color: var(--tinta-2); transition: background .15s, transform .1s; }
    .ic:active { transform: scale(.92); background: rgba(30, 28, 26, .06); }
    .ic svg { width: 20px; height: 20px; }

    .meio { min-height: 0; display: grid; place-items: center; padding: 4px 0 8px; }

    /* ---------- a capa fechada: capa dura branca, o título em cima e uma foto ---------- */
    .capa-cx { display: grid; justify-items: center; gap: 26px; }
    .capa { container-type: inline-size; position: relative; width: min(72vw, 320px, calc((100dvh - 290px) * .667)); aspect-ratio: 2 / 3; border-radius: 2px 5px 5px 2px; background: linear-gradient(96deg, rgba(0, 0, 0, .09), rgba(255, 255, 255, 0) 4.5%, rgba(0, 0, 0, .03) 6%, transparent 8%), var(--papel);
      box-shadow: 4px 0 0 -1px #F4F2ED, 5px 0 0 -1px #CFCBC2, 0 1px 2px rgba(20, 18, 14, .25), 0 30px 54px -20px rgba(20, 18, 14, .55), 0 10px 20px -10px rgba(20, 18, 14, .3);
      display: grid; grid-template-rows: auto auto auto auto minmax(0, 1fr); justify-items: center; text-align: center; padding: 9% 10% 10% 12%; transform: rotate(-1.2deg); transition: transform .35s cubic-bezier(.2, .8, .2, 1); }
    .capa:active { transform: rotate(-.6deg) scale(.99); }
    .capa small { font: 500 3.1cqi/1 var(--texto-f); letter-spacing: .3em; text-transform: uppercase; color: var(--tinta-3); padding-left: .3em; }
    .capa h1 { font: 600 12cqi/1.02 var(--titulo); letter-spacing: -.015em; margin-top: 2.4cqi; overflow-wrap: anywhere; text-wrap: balance; }
    .capa h1.longo { font-size: 8cqi; }
    .capa i { width: 62%; height: 1px; background: var(--tinta); opacity: .55; margin-top: 3.4cqi; }
    .capa .sub { font: 500 2.5cqi/1 var(--texto-f); letter-spacing: .26em; text-transform: uppercase; color: var(--tinta-3); margin-top: 2.6cqi; padding-left: .26em; }
    .capa .janela { width: 100%; margin-top: 6cqi; min-height: 0; }
    .capa .janela img { width: 100%; height: 100%; object-fit: cover; }
    .abrir { display: inline-flex; align-items: center; gap: 12px; min-height: 52px; padding: 0 30px; border-radius: 999px; background: var(--tinta); color: #fff; font: 500 17px/1 var(--texto-f); letter-spacing: .01em; box-shadow: 0 10px 24px -8px rgba(20, 18, 14, .5); transition: transform .1s ease-out; }
    .abrir:active { transform: scale(.97); }
    .abrir svg { width: 18px; height: 18px; }
    .dica { font: 400 14px/1.3 var(--texto-f); color: var(--tinta-3); margin-top: -12px; text-align: center; }

    /* ---------- o livro aberto: todas as páginas têm o formato de uma foto em pé (2:3) ---------- */
    .livro { width: 100%; height: 100%; display: grid; place-items: center; min-height: 0; position: relative; }
    .dupla { width: min(100%, 460px, calc((100dvh - 150px) * .667)); aspect-ratio: 2 / 3; display: grid; grid-template-columns: minmax(0, 1fr); background: var(--papel); border-radius: 2px; overflow: hidden; position: relative; animation: virar .4s cubic-bezier(.2, .8, .2, 1);
      box-shadow: 0 0 0 1px rgba(30, 28, 26, .05), 3px 3px 0 -1px #F6F4EF, 3px 3px 0 0 rgba(30, 28, 26, .09), 6px 6px 0 -1px #F1EEE8, 6px 6px 0 0 rgba(30, 28, 26, .08), 0 30px 50px -22px rgba(20, 18, 14, .5); }
    .dupla.volta { animation-name: virar-volta; }
    @keyframes virar { from { opacity: 0; transform: translateX(26px) rotate(.6deg); } }
    @keyframes virar-volta { from { opacity: 0; transform: translateX(-26px) rotate(-.6deg); } }
    .pg { container-type: inline-size; position: relative; min-width: 0; min-height: 0; overflow: hidden; }

    /* página SÓ DE FOTO: a foto ocupa a página inteira… */
    .pg.foto img { width: 100%; height: 100%; object-fit: cover; }
    /* …ou fica inteira, sem corte, com margem branca (foto deitada sempre entra assim) */
    .pg.foto.margem { display: flex; align-items: center; justify-content: center; padding: 9%; }
    .pg.foto.margem img { width: auto; height: auto; max-width: 100%; max-height: 100%; object-fit: contain; }

    /* página SÓ DE TEXTO: um título e o texto embaixo */
    .pg.txt { display: grid; align-content: center; justify-items: center; text-align: center; padding: 10% 11% 13%; }
    .pg h2 { font: 600 max(22px, 7.4cqi)/1.14 var(--titulo); letter-spacing: -.012em; text-wrap: balance; }
    .regua { width: 12cqi; height: 1px; background: var(--tinta); opacity: .5; margin: 5cqi 0 4.6cqi; }
    .pg p { font-size: max(15px, 4.5cqi); line-height: 1.62; color: var(--tinta-2); text-wrap: pretty; }
    .num { position: absolute; bottom: 4.6cqi; left: 0; right: 0; text-align: center; font: 400 max(10px, 2.7cqi)/1 var(--texto-f); letter-spacing: .2em; color: var(--tinta-3); }

    /* a dedicatória (primeira página) e o fim (última) */
    .para { font: 500 max(10px, 3cqi)/1 var(--texto-f); letter-spacing: .32em; text-transform: uppercase; color: var(--tinta-3); padding-left: .32em; }
    .nome { font: 600 max(34px, 13cqi)/1 var(--titulo); letter-spacing: -.015em; margin-top: 3cqi; overflow-wrap: anywhere; }
    .dedic { font: italic 400 max(16px, 5cqi)/1.45 var(--titulo) !important; }
    .acoes { display: grid; gap: 4px; margin-top: 6cqi; justify-items: center; }
    .acoes .abrir { min-height: 46px; padding: 0 22px; font-size: 15px; box-shadow: none; }
    .lig { font: 400 14px/1.2 var(--texto-f); color: var(--tinta-2); padding: 11px; text-decoration: underline; text-decoration-color: var(--fio); text-underline-offset: 5px; }
    .marca { position: absolute; bottom: 4.4cqi; left: 0; right: 0; text-align: center; font: 400 11px/1 var(--texto-f); letter-spacing: .08em; color: var(--tinta-3); }

    .seta { display: none; }

    /* ---------- controle de baixo ---------- */
    .barra-cx { display: grid; justify-items: center; align-items: center; padding: 6px 0 calc(env(safe-area-inset-bottom) + 12px); min-height: 72px; }
    .barra { display: inline-flex; align-items: center; background: rgba(254, 253, 251, .86); border: 1px solid var(--fio); border-radius: 999px; padding: 4px; -webkit-backdrop-filter: blur(10px); backdrop-filter: blur(10px); box-shadow: 0 8px 20px -12px rgba(20, 18, 14, .4); }
    .barra button { height: 44px; min-width: 44px; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; gap: 9px; padding: 0 12px; color: var(--tinta-2); transition: background .15s, transform .1s; }
    .barra button:active { transform: scale(.94); background: rgba(30, 28, 26, .07); }
    .barra button:disabled { opacity: .25; }
    .barra svg { width: 18px; height: 18px; }
    .cont { min-width: 64px; text-align: center; font: 400 14px/1 var(--texto-f); letter-spacing: .1em; color: var(--tinta-2); font-variant-numeric: tabular-nums; }
    .barra i { width: 1px; height: 20px; background: var(--fio); margin: 0 6px; }
    .som { padding: 0 16px 0 12px !important; font: 500 15px/1 var(--texto-f); }
    .som .ondas { display: inline-flex; align-items: flex-end; gap: 2px; height: 14px; }
    .som .ondas b { width: 2px; background: var(--tinta); border-radius: 1px; animation: onda 1s ease-in-out infinite; transform-origin: bottom; }
    .som .ondas b:nth-child(1) { height: 6px; } .som .ondas b:nth-child(2) { height: 14px; animation-delay: -.3s; } .som .ondas b:nth-child(3) { height: 9px; animation-delay: -.6s; }
    @keyframes onda { 50% { transform: scaleY(.4); } }

    /* ---------- computador: duas páginas lado a lado, com a dobra no meio ---------- */
    @media (min-width: 860px) {
      .livro { padding: 0 58px; }
      .dupla { width: min(100%, 1040px, calc((100dvh - 148px) * 1.333)); aspect-ratio: 4 / 3; grid-template-columns: repeat(2, minmax(0, 1fr));
        box-shadow: 0 0 0 1px rgba(30, 28, 26, .05), -4px 4px 0 -1px #F6F4EF, 4px 4px 0 -1px #F6F4EF, -4px 4px 0 0 rgba(30, 28, 26, .09), 4px 4px 0 0 rgba(30, 28, 26, .09), -8px 8px 0 -1px #F1EEE8, 8px 8px 0 -1px #F1EEE8, -8px 8px 0 0 rgba(30, 28, 26, .08), 8px 8px 0 0 rgba(30, 28, 26, .08), 0 46px 70px -34px rgba(20, 18, 14, .6); }
      .dupla::after { content: ""; position: absolute; inset: 0; pointer-events: none; background: linear-gradient(90deg, transparent 44%, rgba(20, 18, 14, .07) 49.2%, rgba(20, 18, 14, .2) 50%, rgba(20, 18, 14, .07) 50.8%, transparent 56%); }
      .seta { display: grid; place-items: center; position: absolute; top: 50%; transform: translateY(-50%); width: 46px; height: 80px; color: var(--tinta-3); border-radius: 10px; transition: color .15s; }
      .seta:hover { color: var(--tinta); }
      .seta svg { width: 14px; height: 44px; }
      .seta.ant { left: 0; } .seta.prox { right: 0; }
    }
    @media (prefers-reduced-motion: reduce) { .dupla, .som .ondas b { animation: none; } .capa { transition: none; } }
  </style>
</head>
<body>
  <div id="tela"></div>
  <audio id="som" preload="metadata" loop></audio>
  <script>
    /* a canção (tabela presentes) e as páginas do livro (coluna libro), vindas do servidor */
    const D = <?= $dados ?>;
    const Q = new URLSearchParams(location.search);            // ?pag=N abre direto numa página
    const NOME = D.nome;
    const LIVRO = { capa: D.capa, paginas: [{ para: true, texto: D.dedicatoria }, ...D.paginas, { fim: true }] };
    const LINK_CANCION = <?= json_encode($cancion) ?>;
    const SITE_URL = <?= json_encode(SITE_URL) ?>;

    const svg = d => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">${d}</svg>`;
    const I = {
      x: svg('<path d="M6 6l12 12M18 6L6 18"/>'),
      compartir: svg('<path d="M12 15V4M8 8l4-4 4 4M5 13v5a2 2 0 002 2h10a2 2 0 002-2v-5"/>'),
      ant: svg('<path d="M19 12H5M11 6l-6 6 6 6"/>'), prox: svg('<path d="M5 12h14M13 6l6 6-6 6"/>'),
      toca: '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M8 5.2v13.6a1 1 0 001.5.86l11-6.8a1 1 0 000-1.72l-11-6.8A1 1 0 008 5.2z"/></svg>',
      setaE: '<svg viewBox="0 0 14 44" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 2L3 22l8 20"/></svg>',
      setaD: '<svg viewBox="0 0 14 44" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 2l8 20-8 20"/></svg>',
    };
    const h = (tag, cls, html) => { const e = document.createElement(tag); if (cls) e.className = cls; if (html != null) e.innerHTML = html; return e; };
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const som = document.getElementById('som'); som.src = D.audio || '';
    const TOTAL = LIVRO.paginas.length;
    const LARGO = matchMedia('(min-width: 860px)');          // computador: duas páginas por vez
    let pag = 0, voltou = false;                             // 0 = capa fechada; 1..TOTAL = a página (no computador, a da esquerda)

    function compartir() {
      const url = location.origin + location.pathname + (D.v2 ? '?v=2' : '');   // envia a mesma versão que está aberta
      if (navigator.share) navigator.share({ title: 'Un libro para ' + NOME, text: 'Hice esto para ti.', url }).catch(() => {});
      else navigator.clipboard?.writeText(url);
    }
    const passo = () => LARGO.matches ? 2 : 1;
    function ir(n) {
      n = Math.max(0, Math.min(TOTAL, n));
      if (n && LARGO.matches) n -= (n - 1) % 2;              // no computador a página da esquerda é sempre ímpar
      voltou = n < pag; pag = n; pinta();
    }
    LARGO.onchange = () => ir(pag);
    const rotuloSom = () => som.paused ? I.toca + 'Escuchar' : '<span class="ondas"><b></b><b></b><b></b></span>Pausar';
    som.onplay = som.onpause = () => { const b = document.querySelector('.som'); if (b) b.innerHTML = rotuloSom(); };

    /* uma página do livro: de foto, de texto, a dedicatória ou o fim */
    function pagina(n) {
      const p = LIVRO.paginas[n - 1]; if (!p) return h('div', 'pg');
      const num = `<span class="num">${n}</span>`;
      if (p.foto) {
        const e = h('div', 'pg foto' + (p.margem ? ' margem' : ''), `<img src="${esc(p.foto)}" alt="">`);
        e.firstChild.onload = function () { if (this.naturalWidth > this.naturalHeight) e.classList.add('margem'); };   // foto deitada: inteira, com margem
        return e;
      }
      if (p.para) return h('div', 'pg txt', `<span class="para">Para</span><div class="nome">${esc(NOME)}</div><div class="regua"></div><p class="dedic">${esc(p.texto)}</p>`);
      if (p.fim) {
        const e = h('div', 'pg txt', `<h2>Con todo mi cariño</h2><div class="regua"></div><p>Este libro y esta canción se hicieron solo para ti.</p>
          <div class="acoes"><button class="abrir">${I.compartir}Compartir este libro</button><a class="lig" href="${LINK_CANCION}">Escuchar la canción y ver la letra</a></div>
          <a class="marca" href="${SITE_URL}/?utm_source=link_libro" target="_blank" rel="noopener">hecho en abcMusic</a>`);
        e.querySelector('button').onclick = compartir;
        return e;
      }
      return h('div', 'pg txt', `<h2>${esc(p.titulo)}</h2><div class="regua"></div><p>${esc(p.texto)}</p>${num}`);
    }

    function pinta() {
      const tela = document.getElementById('tela'); tela.innerHTML = '';
      const topo = h('div', 'topo');
      const v = h('a', 'ic', pag ? I.x : ''); v.href = LINK_CANCION; v.setAttribute('aria-label', 'Volver a la canción'); if (!pag) v.style.visibility = 'hidden';
      const c = h('button', 'ic', I.compartir); c.setAttribute('aria-label', 'Compartir'); c.onclick = compartir;
      topo.append(v, c);
      const meio = h('div', 'meio'), baixo = h('div', 'barra-cx');
      if (!pag) {
        const cx = h('div', 'capa-cx');
        const capa = h('button', 'capa', `<small>Para</small><h1 class="${NOME.length > 9 ? 'longo' : ''}">${esc(NOME)}</h1><i></i><span class="sub">Nuestra historia, con tu canción</span><div class="janela"><img src="${esc(LIVRO.capa)}" alt=""></div>`);
        const abrir = () => { som.play().catch(() => {}); ir(1); };
        capa.onclick = abrir; capa.setAttribute('aria-label', 'Abrir el libro');
        const b = h('button', 'abrir', 'Abrir el libro' + I.prox); b.onclick = abrir;
        cx.append(capa, b, h('p', 'dica', 'Sube el volumen: tu canción suena mientras lees.'));
        meio.append(cx);
      } else {
        const livro = h('div', 'livro'), d = h('div', 'dupla' + (voltou ? ' volta' : ''));
        d.append(pagina(pag)); if (LARGO.matches) d.append(pagina(pag + 1));
        livro.append(d);
        const fim = pag + passo() > TOTAL;
        const a = h('button', 'seta ant', I.setaE), p = h('button', 'seta prox', I.setaD);
        a.onclick = () => ir(pag - passo()); p.onclick = () => ir(pag + passo());
        a.setAttribute('aria-label', 'Página anterior'); p.setAttribute('aria-label', 'Página siguiente');
        if (!fim) livro.append(p); livro.append(a);
        /* celular: arrastar pro lado vira a página */
        let x0 = null; livro.ontouchstart = e => { x0 = e.touches[0].clientX; };
        livro.ontouchend = e => { if (x0 == null) return; const dx = e.changedTouches[0].clientX - x0; x0 = null; if (Math.abs(dx) > 56 && !(dx < 0 && fim)) ir(pag + (dx < 0 ? passo() : -passo())); };
        meio.append(livro);
        const barra = h('div', 'barra');
        const ba = h('button', '', I.ant), bp = h('button', '', I.prox), bs = h('button', 'som', rotuloSom());
        ba.onclick = () => ir(pag - passo()); bp.onclick = () => ir(pag + passo()); bp.disabled = fim; bs.onclick = () => { if (som.paused) som.play().catch(() => {}); else som.pause(); };
        ba.setAttribute('aria-label', 'Página anterior'); bp.setAttribute('aria-label', 'Página siguiente');
        barra.append(ba, h('span', 'cont', (LARGO.matches ? pag + '–' + (pag + 1) : pag) + ' / ' + TOTAL), bp, h('i'), bs);
        baixo.append(barra);
      }
      tela.append(topo, meio, baixo);
    }
    document.addEventListener('keydown', e => { if (!pag) return; if (e.key === 'ArrowRight' && pag + passo() <= TOTAL) ir(pag + passo()); if (e.key === 'ArrowLeft') ir(pag - passo()); });
    document.title = 'Un libro para ' + (NOME || 'ti');
    ir(Number(Q.get('pag')) || 0);
  </script>
</body>
</html>
