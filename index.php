<?php
// ──────────────────────────────────────────
//  abcMusic — Página de entrega de la canción (ES)
//  music.abcmusic.tech/{uuid}
//
//  UMA página só, igual pra quem comprou e pra quem recebeu: a canção, a letra
//  e o botão de compartilhar. NÃO tem modo de edição: a foto se troca só no app
//  (o portal grava a capa nova em presentes.cover_url), e esta página lê o
//  Supabase a cada abertura — o mesmo link já mostra a foto nova.
//  Serve os pedidos de todos os funis (V2, V3, recuperação): todos gravam a
//  mesma tabela `presentes`, pelo n8n.
//  Desenho: o do app (abc-app). Prévia em dev-local-v3/previa-pagina.
// ──────────────────────────────────────────

$path = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
$uuid = preg_replace('/[^a-f0-9\-]/i', '', $path);

if (strlen($uuid) !== 36) {
    http_response_code(404);
    die('Canción no encontrada.');
}

// Funil para onde vai o botão "Crear" do convite: a QUIZ ES V2, a que vende hoje.
// O endereço fica AQUI, e não mais na variável SITE_URL do Easypanel: ela apontava
// para o quiz antigo (V1, abcmusic-quiz-es) e ninguém via (2026-12-02).
// ⚠ AVISO: quando os testes da V3 terminarem, trocar para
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
if (empty($rows)) {
    http_response_code(404);
    die('Canción no encontrada.');
}

$m         = $rows[0];
$titulo    = htmlspecialchars($m['titulo']    ?? 'Tu canción especial');
$cover_url = htmlspecialchars($m['cover_url'] ?? '');

// O que a página usa, entregue ao JavaScript (os HEX_* impedem que um texto da
// letra feche a tag <script>).
$dados = json_encode([
    'titulo' => (string)($m['titulo']    ?? ''),
    'nome'   => (string)($m['nome']      ?? ''),
    'letra'  => (string)($m['letra']     ?? ''),
    'audio'  => (string)($m['audio_url'] ?? ''),
    'capa'   => (string)($m['cover_url'] ?? ''),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}';

// A capa pode ter sido trocada agora há pouco no app: o navegador confere sempre.
header('Cache-Control: no-cache');
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#FDFFF1">
  <meta property="og:title"       content="<?= $titulo ?> 🎵">
  <meta property="og:description" content="Una canción hecha solo para ti por abcMusic.">
  <meta property="og:image"       content="<?= $cover_url ?>">
  <title><?= $titulo ?> — abcMusic</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Gabarito:wght@500;600;700;800&display=swap" rel="stylesheet">
  <style>
    /* Cores e fonte do app (abc-app). A página é um presente: tudo centrado, a capa como
       uma foto emoldurada, o tocador num cartão só e a letra como peça principal. */
    :root {
      --fonte-titulo: "Gabarito", ui-rounded, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    --creme: #FDFFF1; --branco: #FFFFFF; --verde: #0F4122; --salvia: #8CB879; --salvia-2: #DDEBC9; --salvia-3: #4F8540;
      --terracota: #B34C36; --manteiga: #F8E06C;
      --texto: #0F4122; --texto-2: rgba(15, 65, 34, .68); --texto-3: rgba(15, 65, 34, .46);
    --fio: rgba(15, 65, 34, .09); --sombra-1: 0 1px 2px rgba(15, 65, 34, .03), 0 10px 30px rgba(15, 65, 34, .06);
      --sombra-2: 0 2px 8px rgba(15, 65, 34, .08), 0 24px 56px rgba(15, 65, 34, .18);
    }
    * { box-sizing: border-box; margin: 0; padding: 0; -webkit-tap-highlight-color: transparent; }
    html { -webkit-text-size-adjust: 100%; }
    body { font: 1rem/1.5 -apple-system, BlinkMacSystemFont, "SF Pro Text", "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; background: var(--creme); color: var(--texto); min-height: 100dvh; -webkit-font-smoothing: antialiased; overflow-x: hidden; }
    button { font: inherit; color: inherit; cursor: pointer; border: 0; background: none; touch-action: manipulation; }
    button svg, a svg { pointer-events: none; }
    a { color: inherit; text-decoration: none; }
    img { display: block; }

    #tela { max-width: 480px; margin: 0 auto; padding: 0 20px calc(env(safe-area-inset-bottom) + 36px); }
    .pagina { position: relative; isolation: isolate; }
    .nota { color: var(--texto-3); font-size: .8125rem; line-height: 1.4; letter-spacing: .005em; text-wrap: balance; text-align: center; }

    /* a cor da própria foto, bem suave, atrás de tudo no topo */
    .ambiente { position: absolute; z-index: -1; top: 0; left: -20px; right: -20px; height: 620px; overflow: hidden; pointer-events: none; -webkit-mask-image: linear-gradient(#000 40%, transparent); mask-image: linear-gradient(#000 40%, transparent); }
    .ambiente img { width: 100%; height: 100%; object-fit: cover; filter: blur(70px) saturate(1.4); transform: scale(1.6); opacity: .3; }
    .ambiente.mono { background: radial-gradient(90% 70% at 50% 0%, var(--salvia-2), transparent); }

    .barra { display: flex; align-items: center; justify-content: space-between; min-height: 56px; padding: calc(env(safe-area-inset-top) + 12px) 0 6px; }
    .b-esq { display: flex; align-items: center; gap: 9px; }
    .b-logo { width: 32px; height: 32px; border-radius: 50%; box-shadow: 0 2px 8px rgba(15, 65, 34, .18); }
    .b-marca { font: 700 1.0625rem/1 var(--fonte-titulo); letter-spacing: -.01em; }
    .b-circ { width: 40px; height: 40px; border-radius: 50%; display: grid; place-items: center; background: rgba(255, 255, 255, .8); border: 1px solid var(--fio); transition: transform .1s ease-out; }
    .b-circ:active { transform: scale(.92); }
    .b-circ svg { width: 19px; height: 19px; }

    /* a dedicatória: "Una canción para" + o nome, grande */
    .dedic { text-align: center; margin-top: 14px; }
    .dedic small { display: block; font-size: .8125rem; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: var(--terracota); }
    .dedic h1 { font: 800 3.25rem/1 var(--fonte-titulo); letter-spacing: -.04em; margin-top: 6px; text-wrap: balance; overflow-wrap: anywhere; }
    .dedic h1.longo { font-size: 2.25rem; line-height: 1.05; }

    /* a capa: uma foto emoldurada, levemente torta; endireita e cresce quando toca */
    .arte { width: min(78%, 300px); margin: 26px auto 0; aspect-ratio: 1; position: relative; transform: rotate(-2.5deg) scale(.94); transition: transform .6s cubic-bezier(.2, .9, .25, 1); }
    .arte.tocando { transform: none; }
    .capa { position: relative; overflow: hidden; container-type: inline-size; width: 100%; height: 100%; border-radius: 26px; border: 7px solid #fff; background: var(--salvia-2); box-shadow: 0 0 0 1px var(--fio), 0 20px 44px rgba(15, 65, 34, .16); }
    .capa img { width: 100%; height: 100%; object-fit: cover; }
    .capa span { position: absolute; inset: 0; display: grid; place-items: center; font: 800 1.5rem/1 var(--fonte-titulo); font-size: 46cqw; letter-spacing: -.03em; }

    /* o tocador: um cartão só, de vidro */
    .tocador { margin-top: 30px; padding: 16px 20px 20px; border-radius: 28px; background: rgba(255, 255, 255, .7); border: 1px solid var(--fio); box-shadow: var(--sombra-1); }
    .t-topo { display: flex; align-items: center; gap: 10px; min-height: 24px; }
    .t-topo b { flex: 1; min-width: 0; font-weight: 600; font-size: .9375rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .t-topo span { flex: none; font-size: .75rem; font-weight: 600; color: var(--texto-3); font-variant-numeric: tabular-nums; }
    .eq { flex: none; display: flex; align-items: flex-end; gap: 3px; width: 18px; height: 16px; }
    .eq i { flex: 1; height: 30%; border-radius: 2px; background: var(--salvia); transform-origin: bottom; }
    .tocador.tocando .eq i { animation: eq .9s ease-in-out infinite alternate; }
    .tocador.tocando .eq i:nth-child(2) { animation-duration: .6s; animation-delay: -.3s; }
    .tocador.tocando .eq i:nth-child(3) { animation-duration: .75s; animation-delay: -.5s; }
    @keyframes eq { from { height: 25%; } to { height: 100%; } }
    .scrub { margin-top: 6px; padding: 12px 0 0; touch-action: none; cursor: pointer; }
    .scrub-trilho { height: 5px; border-radius: 99px; background: rgba(15, 65, 34, .09); overflow: hidden; transition: transform .18s ease-out; }
    .scrub.pegou .scrub-trilho { transform: scaleY(1.9); }
    .scrub-trilho i { display: block; height: 100%; background: var(--salvia-3); border-radius: 99px; transform-origin: left; transform: scaleX(0); }
    .scrub-tempos { display: flex; justify-content: space-between; margin-top: 8px; font-size: .75rem; font-weight: 600; color: var(--texto-3); font-variant-numeric: tabular-nums; }
    .tocar-linha { display: flex; justify-content: center; align-items: center; gap: 28px; margin-top: 2px; }
    .tocar-g { width: 70px; height: 70px; border-radius: 50%; background: var(--manteiga); display: grid; place-items: center; box-shadow: 0 8px 22px rgba(214, 180, 40, .34); transition: transform .1s ease-out; }
    .tocar-g:active { transform: scale(.93); }
    .tocar-g svg { width: 28px; height: 28px; fill: var(--verde); }
    .pulo { width: 46px; height: 46px; border-radius: 50%; display: grid; place-items: center; color: var(--texto-2); font-size: .6875rem; font-weight: 700; position: relative; transition: transform .1s ease-out; }
    .pulo:active { transform: scale(.9); }
    .pulo svg { width: 34px; height: 34px; }
    .pulo span { position: absolute; inset: 0; display: grid; place-items: center; padding-top: 3px; }

    .btn { display: flex; justify-content: center; align-items: center; gap: 8px; width: 100%; min-height: 54px; padding: 12px 20px; border-radius: 99px; background: #fff; color: var(--verde); border: 1px solid var(--fio); font-weight: 600; font-size: 1.0625rem; letter-spacing: -.01em; transition: transform .1s ease-out; }
    .btn:active { transform: scale(.97); }
    .btn svg { flex: none; width: 20px; height: 20px; color: var(--terracota); }
    .btn.sol { background: var(--manteiga); color: var(--verde); }
    .btn.liso { background: none; border: 0; color: var(--terracota); min-height: 46px; font-size: .9375rem; }
    .regalar { margin-top: 16px; box-shadow: var(--sombra-1); }
    .regalar + .nota { margin-top: 10px; }

    /* a letra: a peça principal, em verde */
    .letra-cx { margin-top: 38px; padding: 0 4px; }
    .letra-cx::before { content: none; }
    .letra-topo { display: flex; align-items: center; gap: 12px; }
    .letra-topo i { display: none; }
    .letra-topo i svg { width: 19px; height: 19px; }
    .letra-topo h2 { flex: none; font: 700 .8125rem/1 var(--fonte-titulo); letter-spacing: .14em; text-transform: uppercase; color: var(--terracota); } .letra-topo::after { content: ""; flex: 1; height: 1px; background: var(--fio); }
    .letra-fixa { padding: 22px 0 10px; display: grid; gap: 26px; }
    .letra-fixa.cortada { max-height: 340px; overflow: hidden; -webkit-mask-image: linear-gradient(#000 55%, transparent); mask-image: linear-gradient(#000 55%, transparent); }
    .estrofe small { display: block; font-size: .6875rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: var(--salvia-3); margin-bottom: 7px; }
    .estrofe p { font-size: 1.0625rem; line-height: 1.7; color: var(--texto-2); }
    .estrofe.coro p { font: 700 1.25rem/1.45 var(--fonte-titulo); letter-spacing: -.012em; color: var(--verde); padding-left: 16px; border-left: 3px solid var(--manteiga); }

    /* o convite, pra quem recebeu */
    .convite { margin-top: 30px; padding: 22px 0 0; border-top: 1px solid var(--fio); display: flex; align-items: center; gap: 14px; }
    .convite img { flex: none; width: 48px; height: 48px; border-radius: 50%; }
    .convite div { flex: 1; min-width: 0; }
    .convite b { display: block; font: 700 1.0625rem/1.2 var(--fonte-titulo); letter-spacing: -.01em; }
    .convite span { display: block; font-size: .875rem; color: var(--texto-2); line-height: 1.35; margin-top: 2px; }
    .convite a { flex: none; min-height: 42px; padding: 0 16px; border-radius: 99px; background: var(--manteiga); color: var(--verde); font-weight: 700; font-size: .9375rem; display: grid; place-items: center; transition: transform .1s ease-out; }
    .convite a:active { transform: scale(.95); }
    .rodape { margin-top: 26px; }

    .toast { position: fixed; left: 50%; bottom: calc(env(safe-area-inset-bottom) + 28px); transform: translate(-50%, 20px); background: var(--verde); color: var(--creme); padding: 12px 18px; border-radius: 99px; font-size: .9375rem; font-weight: 600; box-shadow: var(--sombra-2); opacity: 0; transition: opacity .2s, transform .2s; pointer-events: none; white-space: nowrap; z-index: 50; }
    .toast.on { opacity: 1; transform: translate(-50%, 0); }
    @media (prefers-reduced-motion: reduce) { * { transition: none !important; animation: none !important; } .arte { transform: none; } }
  </style>
</head>
<body>
  <div id="tela"><div class="pagina" id="pagina"></div></div>
  <div class="toast" id="toast"></div>
  <audio id="audio" preload="metadata"></audio>

  <script>
    /* os dados desta canção (tabela presentes) e o endereço do funil, vindos do servidor */
    const D = <?= $dados ?>;
    const SITE_URL = <?= json_encode(SITE_URL) ?>;
    const LOGO = '/abacate.png';

    const h = (tag, cls, txt) => { const e = document.createElement(tag); if (cls) e.className = cls; if (txt != null) e.textContent = txt; return e; };
    const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const S = (p, sw = 2) => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="${sw}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${p}</svg>`;
    const I = {
      compartir: S('<path d="M12 15.5V3.8"/><path d="m7.6 8 4.4-4.4L16.4 8"/><path d="M5.5 12.5v6a1.8 1.8 0 0 0 1.8 1.8h9.4a1.8 1.8 0 0 0 1.8-1.8v-6"/>'),
      nota: S('<path d="M9 18V6.2l10-2V15"/><circle cx="6.6" cy="18" r="2.4"/><circle cx="16.6" cy="15" r="2.4"/>'),
      volta: S('<path d="M4.5 12a7.5 7.5 0 1 0 2.4-5.5"/><path d="M4.2 4.2v3.6h3.6"/>', 1.8),
      vai: S('<path d="M19.5 12a7.5 7.5 0 1 1-2.4-5.5"/><path d="M19.8 4.2v3.6h-3.6"/>', 1.8),
      play: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>',
      pausa: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 5h4v14H6zM14 5h4v14h-4z"/></svg>'
    };
    const toastEl = document.getElementById('toast'); let toastT;
    const toast = msg => { toastEl.textContent = msg; toastEl.classList.add('on'); clearTimeout(toastT); toastT = setTimeout(() => toastEl.classList.remove('on'), 2600); };

    const nomeBonito = (() => { const n = String(D.nome || '').trim(); return n ? n.charAt(0).toUpperCase() + n.slice(1) : ''; })();
    const TITULO = nomeBonito ? 'Canción para ' + nomeBonito : (D.titulo || 'Tu canción especial');
    /* O link que se compartilha é o da página, sem nada depois (nem um ?editar de link antigo). */
    const LINK = location.origin + location.pathname;
    document.title = TITULO + ' · abcMusic';

    async function compartir() {
      const dados = { title: TITULO, text: 'Te hice una canción', url: LINK };
      if (navigator.share) { try { await navigator.share(dados); } catch (e) { } return; }
      try { await navigator.clipboard.writeText(LINK); toast('Enlace copiado. Pégalo donde quieras.'); } catch (e) { prompt('Copia el enlace:', LINK); }
    }

    /* ---------- a letra, em estrofes (a mesma leitura do app) ---------- */
    function blocoLetra(texto) {
      const NOMES = { verse: 'Verso', chorus: 'Coro', 'pre-chorus': 'Pre-coro', bridge: 'Puente', intro: 'Intro', outro: 'Final', 'final chorus': 'Coro final' };
      const box = h('div', 'letra-fixa cortada');
      const chave = s => s.toLowerCase().replace(/[^\p{L}\p{N}]+/gu, '');
      const estrofes = String(texto || '').replace(/\r/g, '').split(/\n\s*\n/).map(e => e.trim()).filter(Boolean);
      const vezes = {}; estrofes.forEach(e => { const k = chave(e); vezes[k] = (vezes[k] || 0) + 1; });
      let nV = 0;
      estrofes.forEach(e => {
        let linhas = e.split('\n').map(x => x.trim()).filter(Boolean), rot = '';
        const m1 = linhas[0] && linhas[0].match(/^\[([^\]]+)\]$/);
        if (m1) { const k = m1[1].toLowerCase().replace(/\s*\d+$/, ''); rot = NOMES[k] || m1[1]; linhas = linhas.slice(1); }
        if (!linhas.length) return;
        const coro = vezes[chave(e)] > 1 || /coro/i.test(rot);
        if (!rot) rot = coro ? 'Coro' : 'Verso ' + (++nV);
        const b = h('div', 'estrofe' + (coro ? ' coro' : ''));
        b.append(h('small', '', rot), h('p'));
        b.lastChild.innerHTML = linhas.map(esc).join('<br>');
        box.appendChild(b);
      });
      return box;
    }

    /* ---------- monta a página ---------- */
    const pg = document.getElementById('pagina');
    const audio = document.getElementById('audio');
    audio.src = D.audio || '';

    const barra = h('header', 'barra');
    barra.innerHTML = `<div class="b-esq"><img class="b-logo" src="${LOGO}" alt=""><span class="b-marca">abcMusic</span></div>`;
    const bComp = h('button', 'b-circ'); bComp.innerHTML = I.compartir; bComp.setAttribute('aria-label', 'Compartir'); bComp.onclick = compartir;
    barra.appendChild(bComp);

    const amb = h('div', 'ambiente');
    const dedic = h('div', 'dedic');
    if (nomeBonito) { dedic.innerHTML = '<small>Una canción para</small><h1></h1>'; dedic.lastChild.textContent = nomeBonito; }
    else { dedic.innerHTML = '<h1 class="longo"></h1>'; dedic.lastChild.textContent = TITULO; }
    if (nomeBonito.length > 12) dedic.lastChild.classList.add('longo');

    const arte = h('div', 'arte'), capa = h('div', 'capa');
    const mono = () => { capa.style.background = 'var(--salvia)'; capa.style.color = 'var(--verde)'; capa.innerHTML = '<span></span>'; capa.firstChild.textContent = (nomeBonito.charAt(0) || '♪').toUpperCase(); amb.innerHTML = ''; amb.classList.add('mono'); };
    if (D.capa) { const img = new Image(); img.alt = ''; img.onerror = mono; img.src = D.capa; capa.appendChild(img); amb.innerHTML = '<img alt="">'; amb.firstChild.src = D.capa; } else mono();
    arte.appendChild(capa);

    const toc = h('div', 'tocador');
    toc.innerHTML = `<div class="t-topo"><span class="eq"><i></i><i></i><i></i></span><b></b></div>
      <div class="scrub"><div class="scrub-trilho"><i></i></div><div class="scrub-tempos"><span>0:00</span><span>–:––</span></div></div>
      <div class="tocar-linha"></div>`;
    toc.querySelector('.t-topo b').textContent = TITULO;
    const scrub = toc.querySelector('.scrub'), fill = scrub.querySelector('i'), [tA, tB] = scrub.querySelectorAll('.scrub-tempos span');
    const fmt = s => { s = Math.max(0, Math.floor(s || 0)); return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); };
    let arrastando = null;
    const pinta = () => { const dur = audio.duration || 0, p = arrastando != null ? arrastando : (dur ? audio.currentTime / dur : 0); fill.style.transform = `scaleX(${p})`; tA.textContent = fmt(p * dur); tB.textContent = dur ? '-' + fmt(dur - p * dur) : '–:––'; };
    const fracao = e => { const r = scrub.getBoundingClientRect(); return Math.min(1, Math.max(0, (e.clientX - r.left) / r.width)); };
    scrub.onpointerdown = e => { scrub.setPointerCapture(e.pointerId); scrub.classList.add('pegou'); arrastando = fracao(e); pinta(); };
    scrub.onpointermove = e => { if (arrastando == null) return; arrastando = fracao(e); pinta(); };
    scrub.onpointerup = scrub.onpointercancel = () => { if (arrastando == null) return; if (audio.duration) audio.currentTime = arrastando * audio.duration; arrastando = null; scrub.classList.remove('pegou'); pinta(); };

    const pulo = (seg, ico) => { const b = h('button', 'pulo'); b.innerHTML = ico + '<span>10</span>'; b.setAttribute('aria-label', (seg < 0 ? 'Retroceder' : 'Adelantar') + ' 10 segundos'); b.onclick = () => { audio.currentTime = Math.max(0, Math.min(audio.duration || 0, audio.currentTime + seg)); pinta(); }; return b; };
    const tocar = h('button', 'tocar-g'); tocar.innerHTML = I.play; tocar.setAttribute('aria-label', 'Reproducir');
    tocar.onclick = () => { if (audio.paused) audio.play().catch(() => toast('No pudimos reproducir la canción.')); else audio.pause(); };
    toc.querySelector('.tocar-linha').append(pulo(-10, I.volta), tocar, pulo(10, I.vai));
    const estado = on => { tocar.innerHTML = on ? I.pausa : I.play; tocar.setAttribute('aria-label', on ? 'Pausar' : 'Reproducir'); arte.classList.toggle('tocando', on); toc.classList.toggle('tocando', on); };
    audio.onplay = () => estado(true); audio.onpause = () => estado(false);
    audio.ontimeupdate = audio.onloadedmetadata = audio.onended = pinta;

    /* UMA ação principal: compartilhar */
    const reg = h('button', 'btn regalar'); reg.innerHTML = I.compartir + 'Compartir esta canción'; reg.onclick = compartir;
    const regNota = h('p', 'nota', 'Envía el enlace a quien quieras.');

    pg.append(barra, amb, dedic, arte, toc, reg, regNota);

    /* a letra */
    if (String(D.letra || '').trim()) {
      const cx = h('section', 'letra-cx'), box = blocoLetra(D.letra);
      cx.innerHTML = `<div class="letra-topo"><i>${I.nota}</i><h2>La letra</h2></div>`;
      const ver = h('button', 'btn liso', 'Ver toda la letra');
      ver.onclick = () => { const cortada = box.classList.toggle('cortada'); ver.textContent = cortada ? 'Ver toda la letra' : 'Ver menos'; if (cortada) cx.scrollIntoView({ block: 'start', behavior: 'smooth' }); };
      cx.append(box, ver);
      pg.appendChild(cx);
    }

    /* o convite (o mesmo link rastreado de hoje) */
    const c = h('div', 'convite');
    c.innerHTML = `<img src="${LOGO}" alt=""><div><b>¿Te gustó?</b><span>Crea una canción así para alguien especial.</span></div>`;
    const b = h('a', '', 'Crear'); b.href = SITE_URL + '/?utm_source=link_pagina_entrega'; b.target = '_blank'; b.rel = 'noopener';
    c.appendChild(b);
    pg.append(c, h('p', 'nota rodape', 'Hecha con cariño en abcMusic'));
  </script>
</body>
</html>
