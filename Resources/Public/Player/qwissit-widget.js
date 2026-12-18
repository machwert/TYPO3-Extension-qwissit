/*!
 * Qwissit quiz widget v1 – 9 free questions, a 3×3 mosaic fills up.
 *
 *   <div data-qwissit-widget data-set="12" data-lang="de"></div>
 *   <div data-qwissit-widget data-mode="daily" data-app="angeln" data-lang="de"></div>   (daily quiz)
 *   <script src="https://www.qwissit.com/widget/v1/qwissit-widget.js" async></script>
 *
 * Options (data-*): set, course, first (id of a question of the set that opens first, e.g. from a link in a mail), mode ("daily": today's daily quiz of the subject in data-app – of the set in data-set
 * if the subject has several –, same 9 questions
 * for everyone, in order, with a clock and a sentence to share), app, lang (de|en|es|fr|hi|zh), bg, text, accent, mosaic, surface, answer-text (#rgb / #rrggbb;
 * surface = background of the answers, default: derived from bg and text; answer-text = text colour of the answers, default: text), title, cta, font ("qwissit" loads the Qwissit fonts, default: the host page's font),
 * verify (check mode: a one-time code of the host page, 8–64 of A–Z a–z 0–9 _ -; the server picks 3 easy, 3 medium and 3 hard
 * questions, grades every answer, wrong ones come again until all are right, then the result is signed).
 * mode "lms" (learning platforms, on the player page /lms/v1/play): data-session, data-origin, data-api, data-theme
 * (light|dark|auto) – a whole level or exam served one question at a time; the signed result goes to the platform
 * page by postMessage to data-origin. With data-embed="inline" the widget sits in the platform's own page (loaded
 * through the platform's proxy): the result is the DOM event "qwissit:result" (bubbles, detail { result, grade }) and
 * the platform answers with the event "qwissit:saved" (detail { ok }) on the same element.
 *
 * At the end the container fires the DOM event "qwissit:finish" (bubbles) with detail { passed, correct, total, set, course },
 * in check mode also { wrong, token }: the host's server confirms the token with GET <origin>/widget/v1/verify?token=…
 *
 * Built for strict Content-Security-Policies: the only requirement is our origin in script-src.
 * Proxy mode: a host may serve this folder under its own domain (e.g. /qwissit/ → https://www.qwissit.com/widget/v1/)
 * and load <script src="/qwissit/qwissit-widget.js">; all requests then stay on the host's domain.
 * Shadow DOM, styles via constructable stylesheets (no <style>, no style attributes),
 * DOM built with createElement/textContent, the question pool comes as a script (no fetch).
 * No cookies. Storage only for a visitor's own sound choice (localStorage qwissit_widget_sound).
 *
 * Picture mosaic (pool/round field "mosaic" {motif, quote, slot}, null = plain tiles): the motif is inlined as cleaned
 * SVG (no data: images, so img-src stays untouched). The finale code (scripts/build-widget-finale.mjs from the app's
 * finaleSurprise.ts + motifSketch.ts) is loaded at the end of a round as qwissit-finale.js?v=FINALE_VERSION from the
 * same folder; without it the round ends with the whole picture. Sounds (on by default) come from
 * <origin>/audio/widget-<name>.mp3, only after a click: Web Audio (fetched and decoded) where they come from
 * the page's own origin (qwissit.com, the proxy of a learning platform), HTMLAudio on other sites (no CORS on
 * /audio/); a host CSP without media-src blocks those, the switch then hides.
 */
(function () {
  'use strict';

  if (window.QwissitWidget && window.QwissitWidget.version === 1) {
    window.QwissitWidget.scan();
    return;
  }

  var ROUND = 9;
  // Version of qwissit-finale.js (loaded at the end of a round with a picture), set by scripts/build-widget-finale.mjs
  var FINALE_VERSION = 'acf49d8ae618';
  var script = document.currentScript || document.querySelector('script[src*="qwissit-widget.js"]');
  // Folder of this script: every request goes relative to it, so a host may serve the widget through
  // its own domain (proxy, e.g. /qwissit/ → https://www.qwissit.com/widget/v1/) and the visitor's
  // browser never talks to us. HOME is only the "Quiz von Qwissit" link until the pool brings its own.
  var BASE = 'https://www.qwissit.com/widget/v1/';
  var HOME = 'https://www.qwissit.com/';
  // Served by Qwissit itself: a qwissit host AND the widget folder at the root. A platform below a qwissit address
  // (moodle.qwissit.com/mod/qwissit/proxy.php/widget/v1/) is a proxy like any other.
  var OWN = true;
  try {
    if (script) {
      var own = new URL(script.src, location.href);
      BASE = own.origin + own.pathname.replace(/[^/]*$/, '');
      // WordPress without pretty permalinks serves us at /?rest_route=/qwissit/v1/p/widget/v1/qwissit-widget.js:
      // the folder is in the query, and every address appended to BASE stays inside it
      var route = own.searchParams ? own.searchParams.get('rest_route') : null;
      if (route && route.charAt(0) === '/') BASE = own.origin + own.pathname + '?rest_route=' + route.replace(/[^/]*$/, '');
      OWN = /(^|\.)qwissit\./.test(own.hostname) && own.pathname.indexOf('/widget/') === 0;
      if (OWN) HOME = own.origin + '/';
    }
  } catch (e) { /* keep default */ }
  // Served through a proxy: our absolute addresses (question images) go through it too
  var PROXY_ROOT = OWN ? '' : BASE.replace(/widget\/v1\/$/, '');
  function viaProxy(url) {
    if (!PROXY_ROOT || !url) return url;
    var m = /^https?:\/\/[^/]*qwissit\.[^/]+\/(.*)$/.exec(url);
    return m ? PROXY_ROOT + m[1] : url;
  }

  var TEXTS = {
    de: {
      title: 'Teste dein Wissen',
      question: 'Frage %1 von %2',
      countOne: '%d Antwort ist richtig.',
      count: '%d Antworten sind richtig.',
      check: 'Antwort prüfen',
      correct: 'Richtig!',
      wrong: 'Leider falsch.',
      more: 'Mehr zur Frage',
      next: 'Weiter',
      result: 'Ergebnis anzeigen',
      score: '%1 von %2 richtig',
      verdict: ['Da geht noch was – probier eine neue Runde.', 'Guter Anfang!', 'Stark!', 'Perfekt – das Mosaik ist komplett.'],
      again: 'Neue Runde',
      replay: 'Animation noch einmal ansehen',
      cta: 'Weiter üben in Qwissit',
      error: 'Das Quiz konnte gerade nicht geladen werden.',
      mosaic: 'Fortschritt: %1 von %2 Fragen beantwortet',
      by: 'Quiz von Qwissit',
      loading: 'Quiz wird geladen …',
      daily: 'Tagesquiz %1',
      dailyQuestion: 'Tagesquiz Nr. %1 · Frage %2 von %3',
      share: 'Ich habe heute %1 von %2 Fragen im Tagesquiz %3 richtig, in %4. Schaffst du mehr? %5',
      copy: 'Ergebnis kopieren',
      copied: 'Kopiert.',
      unlock: 'Stufe %1 · Kurs freischalten',
      nextIn: 'Nächstes Tagesquiz in %1 Std %2 Min',
      time: 'Zeit: %1',
      open: 'Zum Tagesquiz',
      repeat: 'Wiederholung · Frage %1 von %2',
      allRight: 'Alle %1 Fragen richtig beantwortet.',
      retryNote: 'Falsch beantwortete Fragen kommen am Ende noch einmal.',
      answerError: 'Die Antwort konnte nicht geprüft werden. Bitte noch einmal versuchen.',
      toRepeat: 'Weiter zur Wiederholung',
      soundOn: 'Töne an',
      soundOff: 'Töne aus'
    },
    en: {
      title: 'Test your knowledge',
      question: 'Question %1 of %2',
      countOne: '%d answer is correct.',
      count: '%d answers are correct.',
      check: 'Check answer',
      correct: 'Correct!',
      wrong: 'Not quite.',
      more: 'More on this question',
      next: 'Next',
      result: 'Show result',
      score: '%1 of %2 correct',
      verdict: ['Room to grow – try another round.', 'Good start!', 'Great job!', 'Perfect – the mosaic is complete.'],
      again: 'New round',
      replay: 'Watch the animation again',
      cta: 'Keep practising in Qwissit',
      error: 'The quiz could not be loaded right now.',
      mosaic: 'Progress: %1 of %2 questions answered',
      by: 'Quiz by Qwissit',
      loading: 'Loading quiz …',
      daily: 'Daily Quiz %1',
      dailyQuestion: 'Daily Quiz No. %1 · Question %2 of %3',
      share: 'I got %1 of %2 questions right in today\'s %3 Daily Quiz, in %4. Can you beat that? %5',
      copy: 'Copy result',
      copied: 'Copied.',
      unlock: 'Level %1 · unlock the course',
      nextIn: 'Next Daily Quiz in %1 h %2 min',
      time: 'Time: %1',
      open: 'Open the Daily Quiz',
      repeat: 'Review · Question %1 of %2',
      allRight: 'All %1 questions answered correctly.',
      retryNote: 'Questions you got wrong come back at the end.',
      answerError: 'The answer could not be checked. Please try again.',
      toRepeat: 'Continue with the review',
      soundOn: 'Sound on',
      soundOff: 'Sound off'
    },
    es: {
      title: 'Pon a prueba tus conocimientos',
      question: 'Pregunta %1 de %2',
      countOne: '%d respuesta es correcta.',
      count: '%d respuestas son correctas.',
      check: 'Comprobar respuesta',
      correct: '¡Correcto!',
      wrong: 'No es correcto.',
      more: 'Más sobre esta pregunta',
      next: 'Siguiente',
      result: 'Ver resultado',
      score: '%1 de %2 correctas',
      verdict: ['Aún puedes mejorar: prueba otra ronda.', '¡Buen comienzo!', '¡Muy bien!', 'Perfecto: el mosaico está completo.'],
      again: 'Nueva ronda',
      replay: 'Ver la animación otra vez',
      cta: 'Sigue practicando en Qwissit',
      error: 'No se ha podido cargar el quiz en este momento.',
      mosaic: 'Progreso: %1 de %2 preguntas respondidas',
      by: 'Quiz de Qwissit',
      loading: 'Cargando quiz …',
      daily: 'Quiz diario %1',
      dailyQuestion: 'Quiz diario n.º %1 · Pregunta %2 de %3',
      share: 'Hoy he acertado %1 de %2 preguntas en el Quiz diario %3, en %4. ¿Puedes superarlo? %5',
      copy: 'Copiar resultado',
      copied: 'Copiado.',
      unlock: 'Nivel %1 · desbloquear el curso',
      nextIn: 'Próximo quiz en %1 h %2 min',
      time: 'Tiempo: %1',
      open: 'Ir al Quiz diario',
      repeat: 'Repaso · Pregunta %1 de %2',
      allRight: 'Has respondido bien las %1 preguntas.',
      retryNote: 'Las preguntas falladas vuelven al final.',
      answerError: 'No se ha podido comprobar la respuesta. Inténtalo de nuevo.',
      toRepeat: 'Continuar con el repaso',
      soundOn: 'Sonido activado',
      soundOff: 'Sonido desactivado'
    },
    fr: {
      title: 'Teste tes connaissances',
      question: 'Question %1 sur %2',
      countOne: '%d réponse est correcte.',
      count: '%d réponses sont correctes.',
      check: 'Vérifier la réponse',
      correct: 'Juste !',
      wrong: 'Ce n\'est pas ça.',
      more: 'En savoir plus sur cette question',
      next: 'Suivant',
      result: 'Voir le résultat',
      score: '%1 sur %2 justes',
      verdict: ['Encore un effort : essaie un nouveau tour.', 'Bon début !', 'Très bien !', 'Parfait : la mosaïque est complète.'],
      again: 'Nouveau tour',
      replay: 'Revoir l’animation',
      cta: 'Continuer à s\'entraîner sur Qwissit',
      error: 'Le quiz n\'a pas pu être chargé pour le moment.',
      mosaic: 'Progression : %1 questions sur %2 répondues',
      by: 'Quiz par Qwissit',
      loading: 'Chargement du quiz …',
      daily: 'Quiz du jour %1',
      dailyQuestion: 'Quiz du jour nº %1 · Question %2 sur %3',
      share: 'J\'ai eu %1 bonnes réponses sur %2 au Quiz du jour %3, en %4. Tu fais mieux ? %5',
      copy: 'Copier le résultat',
      copied: 'Copié.',
      unlock: 'Niveau %1 · débloquer le cours',
      nextIn: 'Prochain quiz dans %1 h %2 min',
      time: 'Temps : %1',
      open: 'Ouvrir le Quiz du jour',
      repeat: 'Révision · Question %1 sur %2',
      allRight: 'Les %1 questions sont toutes justes.',
      retryNote: 'Les questions ratées reviennent à la fin.',
      answerError: "La réponse n'a pas pu être vérifiée. Réessaie.",
      toRepeat: 'Passer à la révision',
      soundOn: 'Son activé',
      soundOff: 'Son coupé'
    },
    hi: {
      title: 'अपना ज्ञान परखें',
      question: 'प्रश्न %1 / %2',
      countOne: '%d उत्तर सही है।',
      count: '%d उत्तर सही हैं।',
      check: 'उत्तर जाँचें',
      correct: 'सही!',
      wrong: 'यह सही नहीं है।',
      more: 'इस प्रश्न के बारे में और',
      next: 'आगे',
      result: 'परिणाम दिखाएँ',
      score: '%2 में से %1 सही',
      verdict: ['अभी और गुंजाइश है – एक नया राउंड आज़माएँ।', 'अच्छी शुरुआत!', 'बहुत बढ़िया!', 'परफ़ेक्ट – मोज़ेक पूरा हो गया।'],
      again: 'नया राउंड',
      replay: 'एनिमेशन फिर से देखें',
      cta: 'Qwissit में अभ्यास जारी रखें',
      error: 'क्विज़ अभी लोड नहीं हो सका।',
      mosaic: 'प्रगति: %2 में से %1 प्रश्नों के उत्तर दिए गए',
      by: 'Qwissit का क्विज़',
      loading: 'क्विज़ लोड हो रहा है …',
      daily: 'डेली क्विज़ %1',
      dailyQuestion: 'डेली क्विज़ नं. %1 · प्रश्न %2 / %3',
      share: 'आज के %3 डेली क्विज़ में मैंने %2 में से %1 सवाल सही किए, %4 में। क्या आप इससे बेहतर कर सकते हैं? %5',
      copy: 'नतीजा कॉपी करें',
      copied: 'कॉपी हो गया।',
      unlock: 'स्तर %1 · कोर्स अनलॉक करें',
      nextIn: 'अगला क्विज़ %1 घं %2 मि में',
      time: 'समय: %1',
      open: 'डेली क्विज़ खोलें',
      repeat: 'दोहराव · प्रश्न %1 / %2',
      allRight: 'सभी %1 प्रश्नों के उत्तर सही हैं।',
      retryNote: 'गलत उत्तर वाले प्रश्न अंत में फिर आएँगे।',
      answerError: 'उत्तर की जाँच नहीं हो सकी। कृपया फिर से कोशिश करें।',
      toRepeat: 'दोहराव जारी रखें',
      soundOn: 'ध्वनि चालू',
      soundOff: 'ध्वनि बंद'
    },
    zh: {
      title: '测测你的知识',
      question: '第 %1 题，共 %2 题',
      countOne: '有 %d 个正确答案。',
      count: '有 %d 个正确答案。',
      check: '检查答案',
      correct: '正确！',
      wrong: '答错了。',
      more: '了解此题详情',
      next: '下一题',
      result: '查看结果',
      score: '答对 %1 / %2 题',
      verdict: ['还有进步空间，再来一轮吧。', '好的开始！', '很棒！', '完美：马赛克已经完成。'],
      again: '再来一轮',
      replay: '再看一次动画',
      cta: '在 Qwissit 中继续练习',
      error: '暂时无法加载测验。',
      mosaic: '进度：已回答 %1 / %2 题',
      by: 'Qwissit 测验',
      loading: '正在加载测验 …',
      daily: '每日测验 %1',
      dailyQuestion: '每日测验 第 %1 期 · 第 %2 / %3 题',
      share: '今天的%3每日测验我答对了 %2 题中的 %1 题，用时 %4。你能超过我吗？%5',
      copy: '复制结果',
      copied: '已复制。',
      unlock: '%1 级别 · 解锁课程',
      nextIn: '下一期测验：%1 小时 %2 分后',
      time: '用时：%1',
      open: '打开每日测验',
      repeat: '复习 · 第 %1 题，共 %2 题',
      allRight: '%1 道题全部答对。',
      retryNote: '答错的题目会在最后再出现。',
      answerError: '无法检查答案，请重试。',
      toRepeat: '继续复习',
      soundOn: '声音已开',
      soundOff: '声音已关'
    }
  };

  var DEFAULTS = { bg: '#0F1428', text: '#EEF0F7', accent: '#E8B04B', mosaic: '#1B2340' };
  // Light colours of the player in learning platforms (data-mode="lms" data-theme="light"|"auto")
  var LIGHT = { bg: '#FFFFFF', text: '#1A1F36', accent: '#E8B04B', mosaic: '#2A3352' };

  var CSS = [
    ':host{display:block;contain:content}',
    '*,*::before,*::after{box-sizing:border-box}',
    '[hidden]{display:none!important}',
    '.qw{--qw-surface:color-mix(in srgb,var(--qw-text) 7%,var(--qw-bg));--qw-answer-text:var(--qw-text);--qw-border:color-mix(in srgb,var(--qw-text) 18%,var(--qw-bg));',
    '--qw-muted:color-mix(in srgb,var(--qw-text) 68%,var(--qw-bg));--qw-tile:color-mix(in srgb,#fff 9%,var(--qw-mosaic));',
    '--qw-ok:#3DAE5C;--qw-bad:#D9483B;',
    'background:var(--qw-bg);color:var(--qw-text);border:1px solid var(--qw-border);border-radius:16px;padding:20px;',
    'font:400 16px/1.5 var(--qw-font,inherit);text-align:left;letter-spacing:normal;word-spacing:normal;text-transform:none;text-indent:0;text-shadow:none;font-style:normal;max-width:640px;margin:0 auto;overflow-wrap:break-word;-webkit-font-smoothing:antialiased}',
    '.head{display:flex;gap:16px;align-items:flex-start;justify-content:space-between}',
    '.titles{min-width:0;flex:1}',
    '.eyebrow{margin:0 0 2px;font-size:13px;letter-spacing:.02em;color:var(--qw-muted)}',
    '.title{margin:0;font:700 20px/1.25 var(--qw-font-display,inherit);color:var(--qw-text)}',
    '.mosaic{flex:0 0 auto;width:112px;display:grid;grid-template-columns:repeat(3,1fr);gap:3px;padding:5px;background:var(--qw-mosaic);border-radius:9px;transition:width .5s ease}',
    '.tile{aspect-ratio:4/3;border-radius:3px;background:var(--qw-tile);position:relative}',
    '.tile::after{content:"";position:absolute;left:50%;top:50%;width:4px;height:4px;margin:-2px 0 0 -2px;border-radius:50%;background:var(--qw-accent);opacity:.75}',
    '.tile.is-current{box-shadow:0 0 0 2px var(--qw-accent)}',
    '.tile.is-correct{background:var(--qw-ok)}',
    '.tile.is-wrong{background:var(--qw-bad)}',
    '.tile.is-correct::after,.tile.is-wrong::after{display:none}',
    '.tile.is-flipping{animation:flip .6s ease-out}',
    '@keyframes flip{0%{transform:perspective(200px) rotateY(0);background:var(--qw-tile)}50%{transform:perspective(200px) rotateY(90deg);background:var(--qw-tile)}100%{transform:perspective(200px) rotateY(0)}}',
    '.body{margin-top:18px;transition:opacity .25s ease-out}',
    '.body.is-waiting{opacity:0;pointer-events:none;transition:none}',
    '.body.is-leaving{opacity:0;pointer-events:none}',
    // room for fixed bars of the host page when the widget scrolls to its button or its top
    '.qw{scroll-margin-top:84px}',
    '.actions .btn{scroll-margin-bottom:96px}',
    '.q{overflow-wrap:anywhere;margin:0 0 6px;font-size:18px;font-weight:600;line-height:1.4;color:var(--qw-text)}',
    '.hint{margin:0 0 10px;font-size:14px;color:var(--qw-muted)}',
    '.answers{list-style:none;margin:12px 0 0;padding:0;display:grid;grid-template-columns:minmax(0,1fr);gap:8px}',
    '.answer{all:unset;box-sizing:border-box;display:flex;gap:12px;align-items:flex-start;width:100%;padding:11px 14px;border:1px solid var(--qw-border);border-radius:12px;',
    'background:var(--qw-surface);color:var(--qw-answer-text);font:inherit;line-height:1.4;cursor:pointer;transition:border-color .15s,background .15s}',
    '.answer:hover:not(:disabled){border-color:var(--qw-accent)}',
    '.answer:focus-visible{outline:2px solid var(--qw-accent);outline-offset:2px}',
    '.answer[aria-pressed="true"]{border-color:var(--qw-accent);background:color-mix(in srgb,var(--qw-accent) 14%,var(--qw-surface))}',
    '.answer:disabled{cursor:default}',
    '.answers.is-busy{opacity:.6}',
    '.answer.is-right{border-color:var(--qw-ok);background:color-mix(in srgb,var(--qw-ok) 18%,var(--qw-surface))}',
    '.answer.is-missed{border-color:var(--qw-ok);border-style:dashed;background:color-mix(in srgb,var(--qw-ok) 10%,var(--qw-surface))}',
    '.answer.is-miss{border-color:var(--qw-bad);background:color-mix(in srgb,var(--qw-bad) 16%,var(--qw-surface))}',
    '.letter{flex:0 0 auto;width:24px;height:24px;border-radius:7px;display:inline-flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;',
    'background:color-mix(in srgb,var(--qw-answer-text) 12%,var(--qw-bg));color:var(--qw-answer-text)}',
    '.answer.is-right .letter,.answer.is-missed .letter{background:var(--qw-ok);color:#fff}',
    '.answer.is-miss .letter{background:var(--qw-bad);color:#fff}',
    '.atext{min-width:0;padding-top:1px;overflow-wrap:anywhere}',
    'code{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:.9em;padding:1px 5px;border-radius:5px;background:color-mix(in srgb,var(--qw-text) 12%,var(--qw-bg))}',
    '.answer code{background:color-mix(in srgb,var(--qw-answer-text) 12%,var(--qw-bg))}',
    '.feedback{margin-top:14px;padding:12px 14px;border-radius:12px;background:color-mix(in srgb,var(--qw-ok) 11%,var(--qw-bg))}',
    '.feedback.is-wrong{background:color-mix(in srgb,var(--qw-bad) 10%,var(--qw-bg))}',
    '.verdict{margin:0 0 4px;font-weight:700;color:color-mix(in srgb,var(--qw-ok) 65%,var(--qw-text))}',
    '.is-wrong .verdict{color:color-mix(in srgb,var(--qw-bad) 65%,var(--qw-text))}',
    '.explain{overflow-wrap:anywhere;margin:0;font-size:15px;color:var(--qw-text);opacity:.9}',
    '.more{display:inline-block;margin-top:6px;font-size:14px;color:var(--qw-text);text-decoration:underline;text-underline-offset:3px}',
    '.more:hover{color:var(--qw-accent)}',
    '.actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:16px;align-items:center}',
    '.btn{all:unset;box-sizing:border-box;display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:10px 18px;border-radius:12px;',
    'font:inherit;font-weight:700;cursor:pointer;background:var(--qw-accent);color:var(--qw-on-accent);text-decoration:none;text-align:center}',
    '.btn:hover{filter:brightness(1.08)}',
    '.btn:focus-visible{outline:2px solid var(--qw-text);outline-offset:2px}',
    '.btn:disabled{opacity:.45;cursor:default;filter:none}',
    '.btn.ghost{background:transparent;color:var(--qw-text);box-shadow:inset 0 0 0 1px var(--qw-border)}',
    '.result{text-align:center}',
    '.result .mosaic-slot{position:relative;display:flex;justify-content:center;margin:4px 0 16px}',
    // the stamp on the small mosaic of a finished exam (no picture there): smaller than on the board
    '.result .mosaic-slot .stamp{font-size:18px}',
    '.result .mosaic{width:min(260px,100%);gap:5px;padding:8px;border-radius:14px}',
    '.result .tile{border-radius:5px}',
    '.result .tile::after{width:6px;height:6px;margin:-3px 0 0 -3px}',
    '.result .actions{justify-content:center}',
    '.score{margin:0;font:700 26px/1.2 var(--qw-font-display,inherit);color:var(--qw-text)}',
    '.result .explain{margin-top:4px}',
    '.mosaic.is-complete .tile{animation:pop .5s ease-out both;animation-delay:calc(var(--i) * 60ms)}',
    '@keyframes pop{0%{transform:scale(1)}40%{transform:scale(1.14)}100%{transform:scale(1)}}',
    '.foot{margin-top:18px;display:flex;justify-content:flex-end}',
    '.by{display:inline-flex;align-items:center;gap:7px;font-size:12px;color:var(--qw-muted);text-decoration:none}',
    '.by:hover{color:var(--qw-text)}',
    '.mark{display:grid;grid-template-columns:repeat(2,5px);gap:1.5px}',
    '.mark i{width:5px;height:5px;border-radius:1.5px;background:var(--qw-accent)}',
    '.mark i:nth-child(2),.mark i:nth-child(3){background:#E2683C}',
    '.status{margin:0;color:var(--qw-muted);font-size:15px}',
    '.qw.is-lms{max-width:760px}',
    '.qw.is-lms.is-exam{max-width:none}',
    '.qw.is-lms.is-flat{border:0;border-radius:0}',
    // WordPress and TYPO3 (no badge) pad their element themselves: no padding at the sides, the text lines up with it
    '.qw.is-lms.is-flat.no-badge{padding-left:0;padding-right:0;padding-top:6px}',
    '.qw.is-lms.is-review{padding-left:0;padding-right:0;margin-left:0}',
    '.qw.is-review .bd{margin-left:0}',
    // shown again in the platform's dialog: only the picture and its finale (the dialog plays it, closes it)
    '.qw.is-review .body{display:none}',
    '.qw.is-review .side{margin:0}',
    // nothing around the picture: the sound switch sits on it, top right (the dialog's close button beside it)
    '.qw.is-lms.is-review{position:relative;padding:0;border:0;border-radius:0}',
    '.qw.is-review .head{position:absolute;top:24px;right:66px;z-index:50;margin:0}',
    '.qw.is-review .head .titles{display:none}',
    '.qw.is-review .snd{margin:0;width:34px;height:34px;background:#fff;color:#1d2433;box-shadow:0 1px 4px rgba(0,0,0,.25)}',
    '.qw.is-review .snd:hover{background:#f1f3f6;color:#1d2433}',
    '.qw.is-review .snd svg{width:18px;height:18px}',
    // the course name only as a small badge, the question is the headline
    '.qw.is-lms .title{display:inline-block;max-width:100%;margin-top:4px;padding:3px 9px;border-radius:6px;font:600 12px/1.4 var(--qw-font,inherit);',
    'color:color-mix(in srgb,var(--qw-set,var(--qw-text)) 55%,var(--qw-text));background:color-mix(in srgb,var(--qw-set,var(--qw-text)) 16%,var(--qw-bg))}',
    '.qw.is-lms.no-badge .title{display:none}',
    // without the badge the question follows "Question 1 of 12" closely; the sound button no longer adds height
    '.qw.is-lms.no-badge .snd{margin-bottom:-12px}',
    '.qw.is-lms.no-badge .body{margin-top:6px}',
    '.qw.is-lms .q{font-size:22px;line-height:1.3;margin-bottom:8px}',
    '@media (max-width:420px){.qw.is-lms .q{font-size:20px}}',
    '.qw.is-lms .qimg{max-width:min(400px,100%)}',
    '.qw.is-lms .mosaic{width:136px;gap:2px;padding:4px;background:var(--qw-mini,var(--qw-mosaic))}',
    '.qw.is-lms .tile::after{width:3px;height:3px;margin:-1.5px 0 0 -1.5px}',
    '.tile.is-known{background:var(--qw-done,color-mix(in srgb,var(--qw-ok) 38%,var(--qw-tile)))}',
    '.tile.is-answered{background:var(--qw-done,color-mix(in srgb,var(--qw-accent) 70%,var(--qw-tile)))}',
    '.tile.is-known::after,.tile.is-answered::after{display:none}',
    '.timer{margin:0 0 8px;font-weight:700;font-variant-numeric:tabular-nums;color:var(--qw-text)}',
    '.qimg{display:block;max-width:100%;height:auto;margin:8px 0;border-radius:10px;background:#fff}',
    '@media (min-width:760px){.qsplit{display:grid;grid-template-columns:min(400px,44%) minmax(0,1fr);gap:24px;align-items:start}.qsplit-pic .qimg{margin:4px 0 0;width:100%}.qsplit-main>.q{margin-top:0}}',
    '.review{margin-top:22px;text-align:left}',
    '.review-h{margin:0 0 10px;font:700 18px/1.3 var(--qw-font-display,inherit)}',
    '.timerrow{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:0 0 8px}',
    '.timerrow .timer{margin:0}',
    '.timerrow .btn{min-height:36px;padding:6px 14px}',
    '.paused{margin:8px 0 16px}',
    // "Report a faulty question" (learning platform): a quiet link, then a small form in its place
    '.report{margin-top:12px;font-size:14px}',
    '.report-link{all:unset;cursor:pointer;color:var(--qw-muted);text-decoration:underline;text-underline-offset:3px}',
    '.report-link:focus-visible,.chip:focus-visible{outline:2px solid var(--qw-text);outline-offset:2px}',
    '.report-form{padding:12px 14px;border:1px solid var(--qw-border);border-radius:12px;text-align:left;background:var(--qw-paper,var(--qw-bg))}',
    '.report-h{margin:0 0 8px;font-weight:700;font-size:15px}',
    '.chips{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 10px;padding:0;list-style:none}',
    '.chip{all:unset;box-sizing:border-box;cursor:pointer;min-height:36px;padding:6px 14px;border-radius:999px;display:inline-flex;align-items:center;font-size:14px;color:var(--qw-text);box-shadow:inset 0 0 0 1px var(--qw-border)}',
    // no inverted colours: the background may be transparent (learning platform), so the text colour stays
    '.chip[aria-pressed="true"]{font-weight:700;background:color-mix(in srgb,var(--qw-text) 14%,transparent);box-shadow:inset 0 0 0 2px var(--qw-text)}',
    '.report-text{box-sizing:border-box;display:block;width:100%;min-height:72px;margin:0 0 6px;padding:8px 10px;border:1px solid var(--qw-border);border-radius:10px;background:transparent;color:var(--qw-text);font:inherit;font-size:15px;resize:vertical}',
    '.report-note{margin:0 0 10px;font-size:13px;color:var(--qw-muted)}',
    '.report-row{display:flex;flex-wrap:wrap;gap:8px}',
    '.report-row .btn{min-height:38px;padding:6px 16px}',
    '.report-msg{margin:0;color:var(--qw-muted)}',
    // every reviewed question stands in a frame of its own, with space between them
    '.review-item{margin-top:14px;padding:14px 16px;border:1px solid var(--qw-border);border-radius:12px}',
    '.review-item>.q{margin-top:0}',
    '.review-item>:last-child{margin-bottom:0}',
    '.review-item>.explain{margin-top:10px}',
    '.review-item .answer{cursor:default}',
    // the reviewed questions as a slider: one card at a time, the numbers lead to every question
    '.review-nav{display:flex;align-items:center;gap:10px;margin:0 0 4px}',
    '.review-nav .review-h{margin:0;flex:1 1 auto}',
    '.review-count{font-size:14px;opacity:.75;white-space:nowrap}',
    '.review-nav .btn{min-height:40px;min-width:40px;padding:6px 10px;font-size:18px;line-height:1}',
    '.review-dots{display:flex;flex-wrap:wrap;gap:6px;margin:10px 0 0;padding:0;list-style:none}',
    '.review-dot{all:unset;box-sizing:border-box;display:inline-flex;align-items:center;justify-content:center;min-width:32px;height:32px;padding:0 6px;border-radius:8px;font:600 13px/1 var(--qw-font,inherit);cursor:pointer;color:#fff;background:var(--qw-ok)}',
    '.review-dot.is-wrong{background:var(--qw-bad)}',
    // the ring of the shown question lies inside the dot: outside it, the edge of the frame cut it off at the first dot
    '.review-dot[aria-current=true]{box-shadow:inset 0 0 0 2px var(--qw-text),inset 0 0 0 4px var(--qw-bg)}',
    '.review-nav .btn:focus-visible{outline:2px solid var(--qw-accent);outline-offset:2px}',
    '.review-dot:focus-visible{outline:2px solid var(--qw-accent);outline-offset:-2px}',
    '@media (max-width:420px){.qw.is-lms .mosaic{width:100px}}',
    '.share{margin:12px 0 0;padding:10px 12px;border-radius:12px;background:var(--qw-surface);border:1px solid var(--qw-border);font-size:14px;text-align:left;overflow-wrap:anywhere;user-select:all}',
    '.copied{margin:6px 0 0;min-height:1.2em;font-size:13px;color:var(--qw-ok)}',
    '.sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}',
    '.is-advent{max-width:760px}',
    '.wreath{display:block;width:100%;height:auto;border-radius:12px;background:radial-gradient(120% 90% at 50% 100%,color-mix(in srgb,#fff 6%,var(--qw-mosaic)) 0%,var(--qw-bg) 70%)}',
    '.flame{transform-box:fill-box;transform-origin:50% 100%;animation:flick 2.6s ease-in-out infinite}',
    '.flame.f1{animation-duration:3.1s;animation-delay:-.7s}.flame.f2{animation-duration:2.2s;animation-delay:-1.3s}.flame.f3{animation-duration:2.9s;animation-delay:-.4s}',
    '@keyframes flick{0%,100%{transform:scale(1,1) skewX(0)}25%{transform:scale(.94,1.06) skewX(2deg)}50%{transform:scale(1.04,.95) skewX(-2deg)}75%{transform:scale(.97,1.04) skewX(1deg)}}',
    '.glow{transform-box:fill-box;transform-origin:center;animation:breathe 3.4s ease-in-out infinite}',
    '@keyframes breathe{0%,100%{opacity:.75;transform:scale(1)}50%{opacity:1;transform:scale(1.06)}}',
    '.snow circle{animation:fall linear infinite}',
    '@keyframes fall{from{transform:translateY(-20px)}to{transform:translateY(260px)}}',
    '.advent-status{margin:12px 0 10px;font-size:14px;color:var(--qw-muted)}',
    '.music{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:0 0 12px}',
    '.music button{all:unset;box-sizing:border-box;display:inline-flex;align-items:center;gap:6px;min-height:42px;padding:8px 16px;border-radius:999px;font:inherit;font-size:14px;font-weight:600;cursor:pointer}',
    '.music button:focus-visible{outline:2px solid var(--qw-accent);outline-offset:2px}',
    '.music-play{color:var(--qw-text);box-shadow:inset 0 0 0 1.5px var(--qw-border)}',
    '.music-play:hover{box-shadow:inset 0 0 0 1.5px var(--qw-accent)}',
    '.music-play i{font-style:normal;color:var(--qw-accent)}',
    '.music-play.is-playing{background:var(--qw-accent);color:var(--qw-on-accent);box-shadow:none}',
    '.music-play.is-playing i{color:var(--qw-on-accent)}',
    '.music-choice{display:inline-flex;border-radius:999px;background:var(--qw-surface)}',
    '.music-choice button{color:var(--qw-muted)}',
    '.music-choice button[aria-pressed="true"]{background:var(--qw-tile);color:var(--qw-text)}',
    '.doors{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:8px;perspective:900px}',
    '.door{all:unset;box-sizing:border-box;position:relative;aspect-ratio:4/3;cursor:pointer;border-radius:10px}',
    '.door:focus-visible{outline:2px solid var(--qw-accent);outline-offset:3px}',
    '.door-back,.door-front{position:absolute;inset:0;border-radius:10px;display:flex;align-items:center;justify-content:center}',
    '.door-back{background:radial-gradient(circle at 50% 60%,#3A2E1A,var(--qw-bg) 75%);box-shadow:inset 0 0 18px rgba(255,196,107,.35)}',
    '.door.is-right .door-back{background:radial-gradient(circle at 50% 60%,#2E6B40,#16301F 75%)}',
    '.door.is-wrong .door-back{background:radial-gradient(circle at 50% 60%,#6B2E2A,#301615 75%)}',
    '.door-mark{width:44%;height:44%}',
    '.door-num{position:absolute;right:7px;top:5px;font:700 12px/1 var(--qw-font-display,inherit);font-style:normal;color:var(--qw-muted)}',
    '.door-front{background:linear-gradient(160deg,color-mix(in srgb,#fff 8%,var(--qw-mosaic)),var(--qw-mosaic));transform-origin:0 50%;',
    'transition:transform .9s cubic-bezier(.3,.7,.2,1),box-shadow .9s,filter .9s;box-shadow:inset 0 1px 0 rgba(255,255,255,.06);color:var(--qw-text)}',
    '.door-front b{font:700 clamp(17px,3.4vw,28px)/1 var(--qw-font-display,inherit)}',
    '.door.is-today .door-front{box-shadow:0 0 0 2px var(--qw-accent),0 0 22px color-mix(in srgb,var(--qw-accent) 45%,transparent)}',
    '.door.is-open .door-front{transform:rotateY(-78deg);filter:brightness(.55);box-shadow:6px 0 14px rgba(0,0,0,.45);pointer-events:none}',
    '.door.is-open .door-front b{opacity:0}',
    '.door.is-locked{cursor:default}.door.is-locked .door-front{filter:brightness(.6) saturate(.7)}',
    '.door:not(.is-open) .door-back>*{visibility:hidden}',
    '.door:hover:not(.is-locked):not(.is-open) .door-front{transform:rotateY(-12deg)}',
    '.voucher{margin:14px 0 0;padding:14px 16px;border-radius:12px;background:color-mix(in srgb,var(--qw-accent) 14%,var(--qw-surface))}',
    '.voucher-title{margin:0 0 4px;font:700 18px/1.3 var(--qw-font-display,inherit);color:var(--qw-text)}',
    '.voucher-text{margin:0 0 12px;color:var(--qw-text)}',
    '.voucher-form{display:grid;gap:6px}',
    '.field-label{margin-top:8px;font-size:14px;font-weight:600;color:var(--qw-text)}',
    '.field{box-sizing:border-box;width:100%;min-height:44px;padding:10px 12px;border-radius:10px;border:1px solid var(--qw-border);background:var(--qw-surface);color:var(--qw-text);font:inherit}',
    '.field:focus-visible{outline:2px solid var(--qw-accent);outline-offset:1px}',
    '.voucher-error{margin:0;min-height:1.2em;color:#FF8A7A;font-size:14px}',
    '.is-advent .more{margin-top:4px}',
    '.advent-rule{margin:14px 0 0;font-size:13px;color:var(--qw-muted)}',
    '@media (max-width:520px){.doors{grid-template-columns:repeat(4,minmax(0,1fr))}}',
    '@media (max-width:420px){.qw{padding:16px}.mosaic{width:84px}.title{font-size:18px}.q{font-size:17px}}',
    '.qw.has-board{max-width:none}',
    '.qw.is-side .layout{display:grid;gap:24px;align-items:start}',
    '.side{margin:0 0 18px}',
    '.qw.is-side .side{margin:0;position:sticky;top:12px}',
    '.bd{position:relative;margin:0 auto;background:var(--qw-mosaic);-webkit-user-select:none;user-select:none}',
    // "Passed" pressed onto the finished picture like a stamp (the platform says whether the round reached its pass mark)
    '.stamp{position:absolute;left:50%;top:50%;z-index:40;transform:translate(-50%,-50%) rotate(-14deg);padding:.12em .5em;border:.12em solid #1d7a35;border-radius:.22em;box-shadow:inset 0 0 0 .05em #fff,inset 0 0 0 .1em #1d7a35;background:rgba(255,255,255,.88);color:#1d7a35;font:800 1em/1.15 var(--qw-font-display,inherit);letter-spacing:.08em;text-transform:uppercase;white-space:nowrap;pointer-events:none}',
    '.stamp.is-fail{border-color:#b3261e;color:#b3261e;box-shadow:inset 0 0 0 .05em #fff,inset 0 0 0 .1em #b3261e}',
    '.stamp.is-new{animation:stamp .55s cubic-bezier(.2,.8,.3,1) both}',
    '@keyframes stamp{0%{opacity:0;transform:translate(-50%,-50%) rotate(-14deg) scale(2.6)}55%{opacity:1;transform:translate(-50%,-50%) rotate(-14deg) scale(.92)}75%{transform:translate(-50%,-50%) rotate(-14deg) scale(1.05)}100%{opacity:1;transform:translate(-50%,-50%) rotate(-14deg) scale(1)}}',
    '.bd .pic{position:absolute;overflow:hidden}',
    '.bd .motif{position:absolute;left:0;top:0;display:block}',
    '.bd .sk,.bd .stage,.bd .fx{position:absolute;left:0;top:0;right:0;bottom:0;pointer-events:none}',
    '.bd .sk svg,.bd .stage svg{display:block;width:100%;height:100%}',
    '.bd .cover{position:absolute;left:0;top:0;display:block}',
    '.bd .ab{position:absolute;will-change:transform,opacity}',
    '.bd .ab .face{display:block}',
    '.bd .tface{position:absolute;left:0;top:0;width:100%;height:100%;overflow:hidden;box-shadow:0 0 0 2.5px var(--qw-accent,#E8B04B),0 5px 10px rgba(0,0,0,.45)}',
    '.bd .mini{box-sizing:border-box;display:flex;flex-direction:column;gap:6%;padding:9%;background:#FFF8EC;color:#22305A;text-align:left}',
    '.bd .mini b{font-weight:700;line-height:1}',
    '.bd .mini span{flex:none;font-weight:600;line-height:1.25;overflow:hidden;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow-wrap:anywhere}',
    '.bd .mini i{display:block;height:9%;border-radius:2px;background:rgba(34,48,90,.55)}',
    '.bd .mini i+i{width:62%}',
    '.bd .mini u{margin-top:auto;display:grid;grid-template-columns:1fr 1fr;gap:6%;text-decoration:none}',
    '.bd .mini u s{display:block;height:0;padding-bottom:38%;border-radius:2px;background:#E9E6E0;box-shadow:inset 0 0 0 1px rgba(34,48,90,.35)}',
    '.bd .shard{overflow:hidden}',
    '.bd .shard svg{position:absolute;display:block}',
    '.qt{position:absolute;left:0;top:0;right:0;bottom:0;display:flex;align-items:center;justify-content:center;padding:6%;pointer-events:none}',
    '.qt .band{position:absolute;left:0;right:0;top:50%;background:rgba(255,248,236,.6);-webkit-backdrop-filter:blur(3px);backdrop-filter:blur(3px);box-shadow:0 0 0 1px rgba(255,248,236,.35);opacity:0}',
    '.qt .qi{position:relative;display:flex;flex-wrap:wrap;justify-content:center;align-content:center;text-align:center}',
    '.qt .wd{display:flex}',
    '.qt .gl{position:relative;display:inline-block;font-weight:700;font-family:var(--qw-font-display,inherit);line-height:1.04;white-space:pre}',
    '.qt .gl .s{position:absolute;left:0;top:0;opacity:0}',
    '.foot{align-items:center;gap:12px}',
    '.qw.is-side .result{text-align:left}',
    '.qw.is-side .result .actions{justify-content:flex-start}',
    '.snd{all:unset;box-sizing:border-box;cursor:pointer;flex:none;width:40px;height:40px;margin:-8px -8px 0 0;display:flex;align-items:center;justify-content:center;border-radius:50%;color:var(--qw-muted)}',
    '.snd svg{width:22px;height:22px;display:block}',
    '.snd:hover{color:var(--qw-text);background:var(--qw-surface)}',
    '.snd[aria-pressed="true"]{color:var(--qw-text)}',
    '.snd:focus-visible{outline:2px solid var(--qw-accent);outline-offset:2px}',
    '.snd.x{font-family:inherit;font-size:28px;font-weight:400;line-height:1;color:var(--qw-text)}',
    '@media (prefers-reduced-motion:reduce){.tile.is-flipping,.mosaic.is-complete .tile{animation:none}.mosaic{transition:none}.flame,.glow,.snow circle{animation:none}.door-front{transition:none}}'
  ].join('');

  // ---- helpers ------------------------------------------------------------------

  var sheet = null;
  function styleInto(root) {
    if (root.adoptedStyleSheets !== undefined && typeof CSSStyleSheet === 'function') {
      try {
        if (!sheet) {
          sheet = new CSSStyleSheet();
          sheet.replaceSync(CSS);
        }
        root.adoptedStyleSheets = [sheet];
        return;
      } catch (e) { /* older browser: fall back to <style> */ }
    }
    var style = document.createElement('style');
    style.textContent = CSS;
    root.appendChild(style);
  }

  function el(tag, cls, text) {
    var node = document.createElement(tag);
    if (cls) node.className = cls;
    if (text != null) node.textContent = text;
    return node;
  }

  /** Text with `code` spans and **bold**, built as DOM (never innerHTML) */
  function rich(node, text) {
    String(text).split(/(`[^`]+`)/).forEach(function (part) {
      if (part.length > 1 && part.charAt(0) === '`' && part.charAt(part.length - 1) === '`') {
        node.appendChild(el('code', null, part.slice(1, -1)));
      } else if (part) {
        part.split(/\*\*(.+?)\*\*/).forEach(function (bit, i) {
          if (bit) node.appendChild(i % 2 ? el('strong', null, bit) : document.createTextNode(bit));
        });
      }
    });
    return node;
  }

  function fmt(text) {
    var args = arguments;
    return text.replace(/%(\d)/g, function (m, n) { return args[+n]; });
  }

  function color(value, fallback) {
    return /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test(value || '') ? value : fallback;
  }

  /** A #RRGGBB colour lightened towards white by the share t (0..1) */
  function tint(hex, t) {
    var n = parseInt(hex.slice(1), 16), out = '#';
    [16, 8, 0].forEach(function (s) {
      var v = (n >> s) & 255;
      v = Math.round(v + (255 - v) * t);
      out += (v < 16 ? '0' : '') + v.toString(16);
    });
    return out;
  }

  /** A #RRGGBB colour darkened towards black by the share t (0..1) */
  function shade(hex, t) {
    var n = parseInt(hex.slice(1), 16), out = '#';
    [16, 8, 0].forEach(function (s) {
      var v = Math.round(((n >> s) & 255) * (1 - t));
      out += (v < 16 ? '0' : '') + v.toString(16);
    });
    return out;
  }

  /** Dark or light text on a background colour */
  function onColor(hex) {
    var h = hex.slice(1);
    if (h.length === 3) h = h.replace(/./g, '$&$&');
    var rgb = [0, 2, 4].map(function (i) {
      var c = parseInt(h.substr(i, 2), 16) / 255;
      return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
    });
    var lum = 0.2126 * rgb[0] + 0.7152 * rgb[1] + 0.0722 * rgb[2];
    return lum > 0.35 ? '#0F1428' : '#FFFFFF';
  }

  function clip(text, max) {
    text = String(text || '').trim();
    return text.length > max ? text.slice(0, max) : text;
  }

  function shuffle(list) {
    var a = list.slice();
    for (var i = a.length - 1; i > 0; i--) {
      var j = Math.floor(Math.random() * (i + 1));
      var t = a[i]; a[i] = a[j]; a[j] = t;
    }
    return a;
  }

  function withSource(url) {
    try {
      var u = new URL(url);
      u.searchParams.set('utm_source', location.hostname || 'widget');
      u.searchParams.set('utm_medium', 'widget');
      return u.toString();
    } catch (e) {
      return url;
    }
  }

  // ---- fonts (optional, may be blocked by font-src: then the fallback stays) ----

  var fontsLoaded = false;
  function loadFonts() {
    if (fontsLoaded || typeof FontFace !== 'function' || !document.fonts) return;
    fontsLoaded = true;
    [['Qwissit Figtree', 'Figtree-Regular.ttf', '400'], ['Qwissit Figtree', 'Figtree-SemiBold.ttf', '600'],
      ['Qwissit Bricolage', 'BricolageGrotesque-Bold.ttf', '700']].forEach(function (f) {
      try {
        var face = new FontFace(f[0], 'url(' + BASE + 'font/' + f[1] + ')', { weight: f[2], display: 'swap' });
        document.fonts.add(face);
        face.load().catch(function () { /* blocked or offline */ });
      } catch (e) { /* ignore */ }
    });
  }

  // ---- pool loading: one <script> per set/course/language, shared by all widgets ----

  var pools = {};
  function loadPool(key, params, done, path) {
    var entry = pools[key];
    if (entry && entry.data) { done(entry.data); return; }
    if (entry) { entry.waiting.push(done); return; }
    entry = pools[key] = { data: null, waiting: [done] };
    var s = document.createElement('script');
    s.async = true;
    s.src = BASE + (path || 'pool.js') + '?' + params + '&cb=' + key;
    s.onerror = function () { deliver(key, { ok: false, error: 'network' }); };
    (document.head || document.documentElement).appendChild(s);
  }

  /** Callback name for a request that must not be shared or cached (check mode) */
  var counter = 0;
  function uniqueKey(prefix) {
    counter++;
    return prefix + counter + '_' + Math.random().toString(36).slice(2, 10);
  }

  function deliver(key, data) {
    var entry = pools[key];
    if (!entry || entry.data) return;
    entry.data = data;
    if (!data || !data.ok) delete pools[key];   // allow a retry on the next scan
    entry.waiting.forEach(function (fn) { fn(data); });
  }

  // ---- widget ---------------------------------------------------------------------

  function Widget(host) {
    var d = host.dataset;
    this.host = host;
    this.lang = TEXTS.hasOwnProperty(d.lang) ? d.lang : 'de';
    this.t = TEXTS[this.lang];
    this.set = parseInt(d.set, 10) || 0;
    this.course = parseInt(d.course, 10) || 0;
    this.first = parseInt(d.first, 10) || 0;
    this.daily = d.mode === 'daily';
    this.app = /^[a-z0-9]{1,20}$/.test(d.app || '') ? d.app : '';
    // Check mode: the host's one-time code; answers are graded by our server (no solutions in the browser)
    this.verify = d.verify != null;
    this.nonce = /^[A-Za-z0-9_-]{8,64}$/.test(d.verify || '') ? d.verify : '';
    this.titleText = clip(d.title, 80);
    this.ctaText = clip(d.cta, 50) || this.t.cta;
    this.fallback = host.querySelector('a[href]');
    this.last = [];

    this.root = host.shadowRoot || host.attachShadow({ mode: 'open' });
    while (this.root.firstChild) this.root.removeChild(this.root.firstChild);
    styleInto(this.root);

    var box = this.box = el('div', 'qw');
    var dark = d.theme === 'dark' || (d.theme === 'auto' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
    var base = d.mode === 'lms' && !dark ? LIGHT : DEFAULTS;
    var accent = color(d.accent, base.accent);
    // learning platforms: the page around shows through ("transparent"); tints mix with it and become see-through
    box.style.setProperty('--qw-bg', d.mode === 'lms' && d.bg === 'transparent' ? 'transparent' : color(d.bg, base.bg));
    // a background chosen by the platform fills the frame: no outline of the box inside it
    if (d.mode === 'lms' && (d.bg === 'transparent' || color(d.bg, ''))) box.classList.add('is-flat');
    box.style.setProperty('--qw-text', color(d.text, base.text));
    // a solid ground for forms on tinted boxes, also when the player itself is see-through
    box.style.setProperty('--qw-paper', color(d.bg, base.bg));
    box.style.setProperty('--qw-accent', accent);
    box.style.setProperty('--qw-on-accent', onColor(accent));
    box.style.setProperty('--qw-mosaic', color(d.mosaic, base.mosaic));
    // learning platforms may give the colour of the set: the board in a light and a dark tone of it, the joints
    // between the tiles darker still (no gaps that show the page)
    var setColor = d.mode === 'lms' && /^#[0-9a-f]{6}$/i.test(d.color || '') ? d.color : '';
    this.tones = setColor ? [setColor, shade(setColor, .2)] : null;
    if (setColor) {
      box.style.setProperty('--qw-mosaic', shade(setColor, .5));
      // the small mosaic of a level or exam: open tiles in a very light tone of the colour of the set, answered ones
      // in the colour itself, the frame in between (the joints of the board made orange look brown there)
      box.style.setProperty('--qw-tile', tint(setColor, .85));
      box.style.setProperty('--qw-done', setColor);
      box.style.setProperty('--qw-mini', tint(setColor, .55));
    }
    // Optional: answers in their own colour (e.g. lighter than bg); the inline value beats the .qw rule
    if (color(d.surface, '')) box.style.setProperty('--qw-surface', d.surface);
    // Optional: text colour of the answers only (letters and code follow it), default: text
    if (color(d.answerText, '')) box.style.setProperty('--qw-answer-text', d.answerText);
    if (d.font === 'qwissit') {
      loadFonts();
      box.style.setProperty('--qw-font', "'Qwissit Figtree', system-ui, -apple-system, 'Segoe UI', sans-serif");
      box.style.setProperty('--qw-font-display', "'Qwissit Bricolage', 'Qwissit Figtree', system-ui, sans-serif");
    }
    box.setAttribute('role', 'region');
    box.setAttribute('lang', this.lang);

    var head = el('div', 'head');
    var titles = el('div', 'titles');
    this.eyebrow = el('p', 'eyebrow');
    this.title = el('h3', 'title', this.titleText || this.t.title);
    titles.appendChild(this.eyebrow);
    titles.appendChild(this.title);
    this.mosaic = el('div', 'mosaic');
    this.mosaic.setAttribute('role', 'img');
    this.tiles = [];
    for (var i = 0; i < ROUND; i++) {
      var tile = el('span', 'tile');
      tile.style.setProperty('--i', String(i));
      this.tiles.push(tile);
      this.mosaic.appendChild(tile);
    }
    head.appendChild(titles);
    head.appendChild(this.mosaic);
    this.head = head;

    this.body = el('div', 'body');
    this.live = el('div', 'sr');
    this.live.setAttribute('aria-live', 'polite');

    var foot = el('div', 'foot');
    this.by = el('a', 'by');
    this.by.target = '_blank';
    this.by.rel = 'noopener';
    this.by.href = withSource(HOME);
    var mark = el('span', 'mark');
    mark.setAttribute('aria-hidden', 'true');
    for (var m = 0; m < 4; m++) mark.appendChild(el('i'));
    this.by.appendChild(mark);
    this.by.appendChild(document.createTextNode(this.t.by));
    foot.appendChild(this.by);

    box.appendChild(head);
    box.appendChild(this.body);
    box.appendChild(this.live);
    box.appendChild(foot);
    this.root.appendChild(box);

    this.body.appendChild(el('p', 'status', this.t.loading));
    box.setAttribute('aria-label', this.titleText || this.t.title);

    if (d.mode === 'advent') { this.initAdvent(); return; }
    if (d.mode === 'lms') { this.initLms(); return; }
    var self = this;
    var loaded = function (data) {
      // Daily quiz paused: random questions of the set the server names
      if (self.daily && data && data.error === 'paused' && data.set) {
        self.daily = false;
        self.set = data.set;
        self.course = 0;
        loadPool('s' + self.set + '_c0_' + self.lang, 'set=' + self.set + '&lang=' + self.lang, loaded);
        return;
      }
      if (!data || !data.ok || !data.questions || !data.questions.length) { self.fail(); return; }
      self.pool = data;
      self.loadedAt = Date.now();
      if (!self.titleText) {
        var title = self.daily ? fmt(self.t.daily, data.title) : data.title;
        self.title.textContent = title;
        box.setAttribute('aria-label', title);
      }
      self.by.href = withSource(data.url);
      self.start();
    };
    if (this.daily) {
      if (!this.app) { this.fail(); return; }
      // with data-set: the quiz of that set (subjects with several sets, e.g. TCCD), else of the whole subject
      loadPool('d_' + this.app + '_s' + this.set + '_' + this.lang, 'app=' + this.app + (this.set ? '&set=' + this.set : '') + '&lang=' + this.lang, loaded, 'daily.js');
      return;
    }
    if (!this.set) { this.fail(); return; }
    if (this.verify) {
      if (!this.nonce) { this.fail(); return; }
      loadPool(uniqueKey('v'), 'set=' + this.set + (this.course ? '&course=' + this.course : '') + '&lang=' + this.lang
        + '&nonce=' + encodeURIComponent(this.nonce), loaded, 'verify-start.js');
      return;
    }
    var key = 's' + this.set + '_c' + this.course + '_' + this.lang + (this.first ? '_f' + this.first : '');
    loadPool(key, 'set=' + this.set + (this.course ? '&course=' + this.course : '') + '&lang=' + this.lang
      + (this.first ? '&first=' + this.first : ''), loaded);
  }

  Widget.prototype.fail = function () {
    this.clearBody();
    this.eyebrow.textContent = '';
    this.mosaic.hidden = true;
    this.body.appendChild(el('p', 'status', this.t.error));
    if (this.fallback) {
      var link = el('a', 'more', this.fallback.textContent || 'Qwissit');
      link.href = this.fallback.href;
      link.target = '_blank';
      link.rel = 'noopener';
      this.body.appendChild(link);
    }
  };

  Widget.prototype.clearBody = function () {
    while (this.body.firstChild) this.body.removeChild(this.body.firstChild);
    this.holdNo = (this.holdNo || 0) + 1;
    this.body.classList.remove('is-waiting', 'is-leaving');
  };

  /**
   * Result with the finished picture: a button plays the finale once more (null without picture, without the finale
   * or with less motion). It glides up to the mosaic first. While the finale runs the button waits.
   */
  Widget.prototype.replayButton = function () {
    var self = this, board = this.board;
    if (!board || !board.complete || !board.motif || REDUCE) return null;
    var button = el('button', 'btn ghost', this.t.replay);
    button.type = 'button';
    var free = function () { button.disabled = false; };
    button.disabled = !!board.busy;
    if (board.busy) board.onEnd = free;
    button.addEventListener('click', function () {
      if (board.busy) return;
      button.disabled = true;
      // watched again: the platform waits for its end before it goes back to the finished screen
      if (self.lmsPost && !self.review) self.lmsPost({ type: 'qwissit:replaying' });
      self.toTop();
      board.replay(free);
    });
    return button;
  };

  /** After an answer: a moment later the page glides down until the button is in view (nothing happens if it is) */
  Widget.prototype.toButton = function (button) {
    setTimeout(function () {
      if (button.isConnected) button.scrollIntoView({ behavior: REDUCE ? 'auto' : 'smooth', block: 'nearest' });
    }, SCROLL_DELAY);
  };

  /** On to the next question: the page glides back up to the mosaic, if the top of the widget is out of view */
  Widget.prototype.toTop = function () {
    if (this.box.getBoundingClientRect().top >= 0) return;
    this.box.scrollIntoView({ behavior: REDUCE ? 'auto' : 'smooth', block: 'start' });
  };

  /**
   * The question waits until its tile has tipped away and turned over (Board.show), then fades in. Until then it is
   * in the page for screen readers, but cannot be clicked.
   */
  Widget.prototype.holdBody = function (ms) {
    var self = this, no = this.holdNo;
    this.body.classList.add('is-waiting');
    setTimeout(function () { if (self.holdNo === no) self.body.classList.remove('is-waiting'); }, ms);
  };

  /**
   * Picture mosaic (pool.mosaic on web pages, the level of a learning platform): the widget takes the full width;
   * from SIDE_FROM px of its own width the board stands beside the question and stays in view, below that it stands
   * above the question (at most 560 px). The sound switch goes into the foot.
   */
  Widget.prototype.useBoard = function (mosaic, n, seed) {
    var self = this;
    if (!this.board) {
      var board = this.board = new Board(this);
      board.onIdle = function () { self.fit(false); };
      board.afterFinale = function () {
        if (self.lmsPassed) self.lmsStamp();
        // a round played to its end: the platform goes back to its finished screen a moment later
        if (self.lmsDone && !self.review) self.lmsPost({ type: 'qwissit:finale' });
      };
      this.box.classList.add('has-board');
      this.layout = el('div', 'layout');
      this.side = el('div', 'side');
      var main = el('div', 'main');
      this.box.insertBefore(this.layout, this.head);
      this.layout.appendChild(this.side);
      this.layout.appendChild(main);
      main.appendChild(this.head);
      main.appendChild(this.body);
      this.side.appendChild(board.node);
      this.soundSwitch();
      if (window.ResizeObserver) {
        this.ro = new ResizeObserver(function () { self.fit(false); });
        this.ro.observe(this.box);
      }
    }
    this.mosaic.hidden = true;
    this.board.setup(mosaic, n, seed);
    this.fit(true);
  };

  /** Size and place the board for the widget's width (not during the finale: a new board would end it) */
  Widget.prototype.fit = function (force) {
    var board = this.board;
    if (!board) return;
    var cs = window.getComputedStyle(this.box);
    var W = Math.floor(this.box.clientWidth - (parseFloat(cs.paddingLeft) || 0) - (parseFloat(cs.paddingRight) || 0));
    if (!(W > 0)) {
      if (board.g && !force) return;
      W = 320;   // not laid out yet (hidden): a first board, the observer fits it once it shows
    } else {
      if (!force && (board.busy || Math.abs(W - (this.fitW || 0)) <= 4)) return;
      this.fitW = W;
    }
    var side = !!window.ResizeObserver && W >= SIDE_FROM;
    var size = side ? Math.round(Math.min(480, Math.max(300, W * 0.42))) : Math.min(W, 560);
    this.box.classList.toggle('is-side', side);
    this.layout.style.gridTemplateColumns = side ? size + 'px minmax(0,1fr)' : '';
    board.build(size);
    this.boardLabel();
  };

  Widget.prototype.boardLabel = function () {
    var states = this.board.states;
    this.board.node.setAttribute('aria-label', fmt(this.t.mosaic, states.filter(function (s) { return s === 'done'; }).length, states.length));
  };

  /** Speaker with waves (on) or crossed out (off), drawn in the text colour */
  var SOUND_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 9.5h3.5L12 5.5v13l-4.5-4H4z" fill="currentColor"/>';
  var SOUND_ON = SOUND_ICON + '<path d="M15.5 9a4.2 4.2 0 0 1 0 6"/><path d="M18 6.5a7.8 7.8 0 0 1 0 11"/></svg>';
  var SOUND_OFF = SOUND_ICON + '<path d="M16 9.5l5 5"/><path d="M21 9.5l-5 5"/></svg>';

  /** Sound switch at the top right of the head: on by default, the choice is remembered in this browser */
  Widget.prototype.soundSwitch = function () {
    if (!AUDIO_ROOT || sound.failed) return;
    if (typeof Audio !== 'function' && !(window.AudioContext || window.webkitAudioContext)) return;
    var self = this;
    var button = el('button', 'snd');
    button.type = 'button';
    button.showState = function () {
      var label = sound.on ? self.t.soundOn : self.t.soundOff;
      button.innerHTML = sound.on ? SOUND_ON : SOUND_OFF;
      button.setAttribute('aria-label', label);
      button.setAttribute('aria-pressed', sound.on ? 'true' : 'false');
      button.title = label;
    };
    button.showState();
    button.addEventListener('click', function () {
      sound.on = !sound.on;
      try { localStorage.setItem(SOUND_KEY, sound.on ? '1' : '0'); } catch (e) { /* blocked storage */ }
      soundUnlock();
      sound.switches.forEach(function (b) { b.showState(); });
    });
    sound.switches.push(button);
    this.head.appendChild(button);
    // switched on in an earlier visit: the players come with the learner's first click in the widget
    this.box.addEventListener('click', function () { soundUnlock(); }, true);
    if (this.host.dataset.mode === 'lms') soundTry();
  };

  /** 9 random questions, avoiding the previous round while the pool is big enough */
  Widget.prototype.start = function () {
    if (this.verify) {
      this.round = this.pool.questions;
      this.token = this.pool.token;
      this.index = 0;
      this.solved = this.round.map(function () { return false; });
      this.results = [];
      this.wrong = 0;
      this.repeating = false;
      this.showQuestion(false);
      return;
    }
    var all = this.pool.questions;
    var last = this.last;
    var fresh = all.filter(function (q) { return last.indexOf(q.id) === -1; });
    var picked = this.daily ? all.slice(0, ROUND) : shuffle(fresh).slice(0, ROUND);
    // data-first: that question opens the first round (only once)
    var first = this.first;
    var opening = first && !this.daily ? all.filter(function (q) { return q.id === first; })[0] : null;
    this.first = 0;
    if (opening) picked = [opening].concat(picked.filter(function (q) { return q !== opening; })).slice(0, ROUND);
    if (picked.length < ROUND) {
      picked = picked.concat(shuffle(all.filter(function (q) { return picked.indexOf(q) === -1; })).slice(0, ROUND - picked.length));
    }
    this.round = picked;
    this.last = picked.map(function (q) { return q.id; });
    this.index = 0;
    this.results = [];
    this.startedAt = 0;
    this.tiles.forEach(function (tile) { tile.className = 'tile'; });
    this.mosaic.classList.remove('is-complete');
    this.head.hidden = false;
    this.head.appendChild(this.mosaic);
    this.mosaic.hidden = false;
    // Picture mosaic: wrong ones come again at the end until the picture is complete
    this.solved = picked.map(function () { return false; });
    this.tried = [];
    this.repeating = false;
    if (this.pool.mosaic !== undefined && !this.daily) {
      this.roundNo = (this.roundNo || 0) + 1;
      this.useBoard(this.pool.mosaic, picked.length, 7 * this.roundNo);
    }
    this.showQuestion(false);
  };

  Widget.prototype.updateMosaicLabel = function () {
    this.mosaic.setAttribute('aria-label', fmt(this.t.mosaic, this.results.length, this.round.length));
  };

  Widget.prototype.showQuestion = function (focus) {
    var self = this;
    var q = this.round[this.index];
    var total = this.round.length;
    this.clearBody();
    this.eyebrow.textContent = this.daily
      ? fmt(this.t.dailyQuestion, this.pool.no, this.index + 1, total)
      : fmt(this.repeating ? this.t.repeat : this.t.question, this.index + 1, total);
    if (this.daily && !this.startedAt) this.startedAt = Date.now();
    this.tiles.forEach(function (tile, i) { tile.classList.toggle('is-current', i === self.index); });
    this.updateMosaicLabel();
    if (this.board) {
      var wait = this.board.show(this.board.order[this.index], { no: this.index + 1, text: q.q });
      this.boardLabel();
    }

    if (wait) this.holdBody(wait);

    var text = rich(el('p', 'q'), q.q);
    text.id = 'qw-q';
    text.tabIndex = -1;
    this.body.appendChild(text);

    // check mode and daily quiz: no solutions in the browser, only the number of right answers
    var correctCount = q.n != null ? q.n : q.a.filter(function (a) { return a.c; }).length;
    var multi = correctCount > 1;
    var hint = correctCount === 1 ? this.t.countOne : this.t.count;
    this.body.appendChild(el('p', 'hint', hint.replace('%d', correctCount)));

    var answers = this.daily || q.o ? q.a.slice() : shuffle(q.a);
    var list = el('ul', 'answers');
    list.setAttribute('aria-labelledby', 'qw-q');
    var buttons = [];
    var check = null;
    answers.forEach(function (answer, i) {
      var li = el('li');
      var btn = el('button', 'answer');
      btn.type = 'button';
      btn.appendChild(el('span', 'letter', String.fromCharCode(65 + i)));
      btn.appendChild(rich(el('span', 'atext'), answer.t));
      if (multi) btn.setAttribute('aria-pressed', 'false');
      btn.addEventListener('click', function () {
        if (multi) {
          btn.setAttribute('aria-pressed', btn.getAttribute('aria-pressed') === 'true' ? 'false' : 'true');
          check.disabled = !buttons.some(function (b) { return b.getAttribute('aria-pressed') === 'true'; });
        } else {
          btn.setAttribute('aria-pressed', 'true');
          self.verify ? self.check(q, answers, buttons, list) : self.daily ? self.checkDaily(q, answers, buttons, list) : self.grade(q, answers, buttons);
        }
      });
      buttons.push(btn);
      li.appendChild(btn);
      list.appendChild(li);
    });
    this.body.appendChild(list);

    if (multi) {
      var actions = el('div', 'actions');
      check = el('button', 'btn', this.t.check);
      check.type = 'button';
      check.disabled = true;
      check.addEventListener('click', function () {
        if (self.verify || self.daily) {
          check.disabled = true;
          self[self.verify ? 'check' : 'checkDaily'](q, answers, buttons, list, actions);
          return;
        }
        actions.parentNode.removeChild(actions);
        self.grade(q, answers, buttons);
      });
      actions.appendChild(check);
      this.body.appendChild(actions);
    }
    if (focus) text.focus({ preventScroll: true });
  };

  Widget.prototype.grade = function (q, answers, buttons) {
    var self = this;
    var ok = true;
    answers.forEach(function (answer, i) {
      var btn = buttons[i];
      var chosen = btn.getAttribute('aria-pressed') === 'true';
      btn.disabled = true;
      if (answer.c) btn.classList.add(chosen ? 'is-right' : 'is-missed');
      else if (chosen) btn.classList.add('is-miss');
      if (!!answer.c !== chosen) ok = false;
    });
    if (this.board) {
      // the result counts the first try of every question; a solved one uncovers its tile
      if (!this.tried[this.index]) {
        this.tried[this.index] = true;
        this.results.push(ok);
      }
      if (ok) this.solved[this.index] = true;
      soundPlay(ok ? 'correct' : 'wrong');
      this.board.answer(this.board.order[this.index], ok);
      this.boardLabel();
      if (this.solved.every(Boolean) && this.board.motif && !REDUCE) loadFinale();   // ready by the end
    } else {
      this.results.push(ok);
      var tile = this.tiles[this.index];
      tile.classList.remove('is-current');
      tile.classList.add(ok ? 'is-correct' : 'is-wrong', 'is-flipping');
      setTimeout(function () { tile.classList.remove('is-flipping'); }, 650);
      this.updateMosaicLabel();
    }

    var feedback = el('div', 'feedback' + (ok ? '' : ' is-wrong'));
    feedback.appendChild(el('p', 'verdict', ok ? this.t.correct : this.t.wrong));
    if (q.x) feedback.appendChild(rich(el('p', 'explain'), q.x));
    if (q.u) {
      var more = el('a', 'more', (q.lk === 'unlock' ? fmt(this.t.unlock, q.lv) : this.t.more) + ' →');
      more.href = withSource(q.u);
      more.target = '_blank';
      more.rel = 'noopener';
      feedback.appendChild(more);
    }
    if (this.board && !ok) feedback.appendChild(el('p', 'hint', this.t.retryNote));
    this.body.appendChild(feedback);
    this.live.textContent = ok ? this.t.correct : this.t.wrong;

    // with the picture: the next open question, the wrong ones again at the end
    var nextIndex = -1;
    for (var step = 1; this.board && step <= this.round.length; step++) {
      var j = (this.index + step) % this.round.length;
      if (!this.solved[j]) { nextIndex = j; break; }
    }
    var last = this.board ? nextIndex === -1 : this.index === this.round.length - 1;
    var toRepeat = !!this.board && nextIndex !== -1 && nextIndex <= this.index;
    var actions = el('div', 'actions');
    var next = el('button', 'btn', last ? this.t.result : toRepeat ? this.t.toRepeat : this.t.next);
    next.type = 'button';
    next.addEventListener('click', function () {
      self.toTop();
      if (last) {
        self.showResult();
      } else if (self.board) {
        if (toRepeat) self.repeating = true;
        self.index = nextIndex;
        self.showQuestion(true);
      } else {
        self.index++;
        self.showQuestion(true);
      }
    });
    actions.appendChild(next);
    this.body.appendChild(actions);
    next.focus({ preventScroll: true });
    this.toButton(next);
  };

  /** Check mode: our server grades the answer; the attempt token carries the progress */
  Widget.prototype.check = function (q, answers, buttons, list, actions) {
    var self = this;
    var chosen = [];
    answers.forEach(function (answer, i) {
      if (buttons[i].getAttribute('aria-pressed') === 'true') chosen.push(answer.id);
      buttons[i].disabled = true;
    });
    list.classList.add('is-busy');
    var old = this.body.querySelector('.feedback');
    if (old) old.parentNode.removeChild(old);
    loadPool(uniqueKey('a'), 'token=' + encodeURIComponent(this.token) + '&q=' + q.id + '&a=' + chosen.join(','), function (data) {
      list.classList.remove('is-busy');
      if (!data || !data.ok) {
        // network or an expired attempt: let the visitor try again (an expired token needs a reload of the page)
        buttons.forEach(function (b) { b.disabled = false; });
        if (actions) actions.querySelector('button').disabled = false;
        var note = el('div', 'feedback is-wrong');
        note.appendChild(el('p', 'verdict', self.t.answerError));
        self.body.appendChild(note);
        return;
      }
      if (actions && actions.parentNode) actions.parentNode.removeChild(actions);
      self.token = data.token;
      if (data.result) self.resultToken = data.result;
      answers.forEach(function (answer, i) {
        var right = data.right.indexOf(answer.id) !== -1;
        var picked = chosen.indexOf(answer.id) !== -1;
        if (right) buttons[i].classList.add(picked ? 'is-right' : 'is-missed');
        else if (picked) buttons[i].classList.add('is-miss');
      });
      if (data.correct) self.solved[self.index] = true; else self.wrong++;
      self.afterAnswer(q, data.correct, data.x, data.done);
    }, 'verify-answer.js');
  };

  /** Daily quiz: the server grades the answer (the quiz has paid questions, their solutions stay on the server) */
  Widget.prototype.checkDaily = function (q, answers, buttons, list, actions) {
    var self = this;
    var chosen = [];
    answers.forEach(function (answer, i) {
      if (buttons[i].getAttribute('aria-pressed') === 'true') chosen.push(answer.id);
      buttons[i].disabled = true;
    });
    list.classList.add('is-busy');
    var old = this.body.querySelector('.feedback');
    if (old) old.parentNode.removeChild(old);
    loadPool(uniqueKey('d'), 'quiz=' + this.pool.quiz + '&q=' + q.id + '&a=' + chosen.join(','), function (data) {
      list.classList.remove('is-busy');
      if (!data || !data.ok) {
        buttons.forEach(function (b) { b.disabled = false; });
        if (actions) actions.querySelector('button').disabled = false;
        var note = el('div', 'feedback is-wrong');
        note.appendChild(el('p', 'verdict', self.t.answerError));
        self.body.appendChild(note);
        return;
      }
      if (actions && actions.parentNode) actions.parentNode.removeChild(actions);
      answers.forEach(function (answer) { answer.c = data.right.indexOf(answer.id) !== -1 ? 1 : 0; });
      self.grade(q, answers, buttons);
    }, 'daily-answer.js');
  };

  /** Check mode: tile, feedback and the way on – the next open question, wrong ones again at the end */
  Widget.prototype.afterAnswer = function (q, ok, explanation, done) {
    var self = this;
    var tile = this.tiles[this.index];
    tile.classList.remove('is-current', 'is-correct', 'is-wrong');
    void tile.offsetWidth;   // restart the flip when a repeated question turns over again
    tile.classList.add(ok ? 'is-correct' : 'is-wrong', 'is-flipping');
    setTimeout(function () { tile.classList.remove('is-flipping'); }, 650);
    this.results = this.solved.filter(Boolean);
    this.updateMosaicLabel();

    var feedback = el('div', 'feedback' + (ok ? '' : ' is-wrong'));
    feedback.appendChild(el('p', 'verdict', ok ? this.t.correct : this.t.wrong));
    if (explanation) feedback.appendChild(rich(el('p', 'explain'), explanation));
    if (!ok) feedback.appendChild(el('p', 'hint', this.t.retryNote));
    this.body.appendChild(feedback);
    this.live.textContent = ok ? this.t.correct : this.t.wrong;

    var nextIndex = -1;
    for (var step = 1; step <= this.round.length && !done; step++) {
      var i = (this.index + step) % this.round.length;
      if (!this.solved[i]) { nextIndex = i; break; }
    }
    var toRepeat = nextIndex !== -1 && nextIndex <= this.index;
    var actions = el('div', 'actions');
    var next = el('button', 'btn', done ? this.t.result : toRepeat ? this.t.toRepeat : this.t.next);
    next.type = 'button';
    next.addEventListener('click', function () {
      self.toTop();
      if (done) {
        self.showResult();
        return;
      }
      if (toRepeat) self.repeating = true;
      self.index = nextIndex;
      self.showQuestion(true);
    });
    actions.appendChild(next);
    this.body.appendChild(actions);
    next.focus({ preventScroll: true });
    this.toButton(next);
  };

  /** The host page learns the outcome; in check mode with the signed token for its server */
  Widget.prototype.finish = function (right, total) {
    var detail = { passed: right === total, correct: right, total: total, set: this.set, course: this.course };
    if (this.verify) {
      detail.wrong = this.wrong;
      detail.token = this.resultToken || null;
    }
    var event;
    try {
      event = new CustomEvent('qwissit:finish', { bubbles: true, detail: detail });
    } catch (e) {
      event = document.createEvent('CustomEvent');
      event.initCustomEvent('qwissit:finish', true, false, detail);
    }
    this.host.dispatchEvent(event);
  };

  Widget.prototype.showResult = function () {
    var self = this;
    var total = this.round.length;
    var right = this.results.filter(Boolean).length;
    this.clearBody();
    this.eyebrow.textContent = '';

    var result = el('div', 'result');
    if (this.board) {
      this.board.finish(true);              // the whole picture, the finale and the saying
    } else {
      var slot = el('div', 'mosaic-slot');
      slot.appendChild(this.mosaic);          // the small mosaic moves into the result, large
      this.updateMosaicLabel();
      result.appendChild(slot);
    }
    var score = el('p', 'score', fmt(this.t.score, right, total));
    score.tabIndex = -1;
    result.appendChild(score);
    var level = right === total ? 3 : right >= total * 2 / 3 ? 2 : right >= total / 3 ? 1 : 0;
    if (this.verify) {
      // Check mode: always complete (wrong ones were repeated); no new round – the host would need a new code
      result.appendChild(el('p', 'explain', fmt(this.t.allRight, total)));
      this.mosaic.classList.add('is-complete');
      this.body.appendChild(result);
      this.live.textContent = fmt(this.t.allRight, total);
      score.focus({ preventScroll: true });
      this.finish(right, total);
      return;
    }
    if (!this.daily) result.appendChild(el('p', 'explain', this.t.verdict[level]));   // the verdicts invite to a new round
    if (right === total) this.mosaic.classList.add('is-complete');
    this.finish(right, total);
    if (this.daily) {
      this.showDailyResult(result, right, total);
      this.body.appendChild(result);
      this.live.textContent = fmt(this.t.score, right, total);
      score.focus({ preventScroll: true });
      return;
    }

    var actions = el('div', 'actions');
    var cta = el('a', 'btn', this.ctaText);
    cta.href = withSource(this.pool.appUrl);
    cta.target = '_blank';
    cta.rel = 'noopener';
    var again = el('button', 'btn ghost', this.t.again);
    again.type = 'button';
    again.addEventListener('click', function () {
      self.start();
      var q = self.body.querySelector('.q');
      if (q) q.focus({ preventScroll: true });
    });
    actions.appendChild(cta);
    actions.appendChild(again);
    var replay = this.replayButton();
    if (replay) actions.appendChild(replay);
    result.appendChild(actions);
    this.body.appendChild(result);
    this.live.textContent = fmt(this.t.score, right, total);
    score.focus({ preventScroll: true });
  };

  /** Daily quiz: time, a sentence to share (link to the daily quiz page), when the next one comes; no second round */
  Widget.prototype.showDailyResult = function (result, right, total) {
    var t = this.t;
    var seconds = Math.max(0, Math.round((Date.now() - this.startedAt) / 1000));
    var time = Math.floor(seconds / 60) + ':' + (seconds % 60 < 10 ? '0' : '') + (seconds % 60);
    result.appendChild(el('p', 'explain', fmt(t.time, time)));
    var text = fmt(t.share, right, total, this.pool.title, time, this.pool.url);
    var share = el('p', 'share', text);
    result.appendChild(share);
    var copied = el('p', 'copied');
    copied.setAttribute('aria-live', 'polite');
    var actions = el('div', 'actions');
    var copy = el('button', 'btn', t.copy);
    copy.type = 'button';
    copy.addEventListener('click', function () {
      try {
        navigator.clipboard.writeText(text).then(function () { copied.textContent = t.copied; }, function () { /* the text stays selectable */ });
      } catch (e) { /* no clipboard API: the text stays selectable */ }
    });
    var open = el('a', 'btn ghost', t.open);
    open.href = withSource(this.pool.url);
    open.target = '_blank';
    open.rel = 'noopener';
    actions.appendChild(copy);
    actions.appendChild(open);
    result.appendChild(actions);
    result.appendChild(copied);
    var left = Math.max(0, (this.pool.nextIn || 0) - Math.floor((Date.now() - this.loadedAt) / 1000));
    result.appendChild(el('p', 'hint', fmt(t.nextIn, Math.floor(left / 3600), ('0' + Math.floor(left % 3600 / 60)).slice(-2))));
  };

  // ---- advent calendar (data-mode="advent"): 24 doors, one free question each, from 1 to 24 December ----

  var ADVENT_TEXTS = {
    de: { name: 'Adventskalender', open: '%1 von 24 Türchen offen', answered: '%1 von %2 beantwortet', soon: 'Am 1. Dezember öffnet sich das erste Türchen.',
      door: 'Türchen %1', locked: 'Türchen %1 öffnet sich am %1. Dezember.', back: 'Zurück zum Kalender', wreath: 'Adventskranz mit %1 brennenden Kerzen',
      join: 'Mitmachen und Gutschein sichern',
      oneVoucher: 'Ein Gutschein pro Person, auch bei mehreren Kalendern.',
      mOn: 'Musik an', mOff: 'Musik aus', mInstrumental: 'Instrumental', mVocal: 'Mit Gesang', mChoice: 'Version des Weihnachtslieds',
      vTitle: "Dein Gutschein", vLead: "Du hast alle 24 Türchen beantwortet. Such dir ein Fragenset aus – wir schalten es für deine E-Mail-Adresse frei.", vButton: "Gutschein abholen", vChoose: "Fragenset", vPick: "Bitte wählen …", vEmail: "Deine E-Mail-Adresse", vPrivacy: "Du bekommst eine Mail mit einem Anmeldeknopf. Die Adresse nutzen wir nur dafür und für dein Qwissit-Konto.", vPrivacyLink: "Datenschutz", vSend: "Gutschein einlösen", vSent: "Geschafft! Wir haben eine Mail an %1 geschickt. Tippe dort auf den Knopf – dann ist „%2“ für dich freigeschaltet.", vSentNoMail: "Freigeschaltet! Melde dich in der Qwissit-App mit %1 an – dann ist „%2“ für dich offen.", vClaimed: "Gutschein eingelöst: „%1“. Die Mail mit dem Anmeldeknopf findest du in deinem Postfach.", vErrEmail: "Bitte prüfe die E-Mail-Adresse.", vErrChoice: "Bitte wähle ein Fragenset.", vErrUsed: "Für diese E-Mail-Adresse wurde schon ein Gutschein eingelöst.", vErrOwned: "Dieses Fragenset hast du schon – such dir ein anderes aus.", vErrClaimed: "In diesem Browser wurde schon ein Gutschein eingelöst.", vErr: "Das hat nicht geklappt. Bitte versuch es noch einmal." },
    en: { name: 'Advent calendar', open: '%1 of 24 doors open', answered: '%1 of %2 answered', soon: 'The first door opens on 1 December.',
      door: 'Door %1', locked: 'Door %1 opens on %1 December.', back: 'Back to the calendar', wreath: 'Advent wreath with %1 lit candles',
      join: 'Join in and earn a voucher',
      oneVoucher: 'One voucher per person, even if you do several calendars.',
      mOn: 'Music on', mOff: 'Music off', mInstrumental: 'Instrumental', mVocal: 'With vocals', mChoice: 'Version of the Christmas song',
      vTitle: "Your voucher", vLead: "You answered all 24 doors. Pick a question set – we unlock it for your email address.", vButton: "Get your voucher", vChoose: "Question set", vPick: "Please choose …", vEmail: "Your email address", vPrivacy: "You will get an email with a sign-in button. We use the address only for this and for your Qwissit account.", vPrivacyLink: "Privacy", vSend: "Redeem voucher", vSent: "Done! We sent an email to %1. Tap the button in it – then “%2” is unlocked for you.", vSentNoMail: "Unlocked! Sign in to the Qwissit app with %1 – then “%2” is open for you.", vClaimed: "Voucher redeemed: “%1”. The email with the sign-in button is in your inbox.", vErrEmail: "Please check the email address.", vErrChoice: "Please choose a question set.", vErrUsed: "A voucher has already been redeemed for this email address.", vErrOwned: "You already have this question set – please pick another one.", vErrClaimed: "A voucher has already been redeemed in this browser.", vErr: "That did not work. Please try again." },
    es: { name: 'Calendario de Adviento', open: '%1 de 24 ventanitas abiertas', answered: '%1 de %2 respondidas', soon: 'La primera ventanita se abre el 1 de diciembre.',
      door: 'Ventanita %1', locked: 'La ventanita %1 se abre el %1 de diciembre.', back: 'Volver al calendario', wreath: 'Corona de Adviento con %1 velas encendidas',
      join: 'Participa y consigue un cupón',
      oneVoucher: 'Un cupón por persona, aunque hagas varios calendarios.',
      mOn: 'Activar música', mOff: 'Detener música', mInstrumental: 'Instrumental', mVocal: 'Con letra', mChoice: 'Versión de la canción de Navidad',
      vTitle: "Tu cupón", vLead: "Has respondido las 24 ventanitas. Elige un conjunto de preguntas y lo desbloqueamos para tu correo electrónico.", vButton: "Obtener el cupón", vChoose: "Conjunto de preguntas", vPick: "Elige …", vEmail: "Tu correo electrónico", vPrivacy: "Recibirás un correo con un botón para iniciar sesión. Solo usamos la dirección para esto y para tu cuenta de Qwissit.", vPrivacyLink: "Privacidad", vSend: "Canjear cupón", vSent: "¡Listo! Hemos enviado un correo a %1. Pulsa el botón del correo y «%2» quedará desbloqueado.", vSentNoMail: "¡Desbloqueado! Inicia sesión en la app Qwissit con %1 y tendrás «%2» abierto.", vClaimed: "Cupón canjeado: «%1». El correo con el botón de inicio de sesión está en tu bandeja de entrada.", vErrEmail: "Revisa la dirección de correo.", vErrChoice: "Elige un conjunto de preguntas.", vErrUsed: "Ya se ha canjeado un cupón para esta dirección de correo.", vErrOwned: "Ya tienes este conjunto de preguntas: elige otro.", vErrClaimed: "Ya se ha canjeado un cupón en este navegador.", vErr: "No ha funcionado. Inténtalo de nuevo." },
    fr: { name: 'Calendrier de l’Avent', open: '%1 cases sur 24 ouvertes', answered: '%1 sur %2 répondues', soon: 'La première case s’ouvre le 1er décembre.',
      door: 'Case %1', locked: 'La case %1 s’ouvre le %1 décembre.', back: 'Retour au calendrier', wreath: 'Couronne de l’Avent avec %1 bougies allumées',
      join: 'Participer et gagner un bon',
      oneVoucher: 'Un bon par personne, même si tu fais plusieurs calendriers.',
      mOn: 'Lancer la musique', mOff: 'Couper la musique', mInstrumental: 'Instrumentale', mVocal: 'Chantée', mChoice: 'Version de la chanson de Noël',
      vTitle: "Ton bon", vLead: "Tu as répondu aux 24 cases. Choisis une série de questions : nous la débloquons pour ton adresse e-mail.", vButton: "Obtenir mon bon", vChoose: "Série de questions", vPick: "Choisir …", vEmail: "Ton adresse e-mail", vPrivacy: "Tu reçois un e-mail avec un bouton de connexion. Nous utilisons l’adresse uniquement pour cela et pour ton compte Qwissit.", vPrivacyLink: "Confidentialité", vSend: "Utiliser le bon", vSent: "C’est fait ! Nous avons envoyé un e-mail à %1. Appuie sur le bouton : « %2 » sera débloqué pour toi.", vSentNoMail: "Débloqué ! Connecte-toi à l’app Qwissit avec %1 : « %2 » sera ouvert pour toi.", vClaimed: "Bon utilisé : « %1 ». L’e-mail avec le bouton de connexion est dans ta boîte de réception.", vErrEmail: "Vérifie l’adresse e-mail.", vErrChoice: "Choisis une série de questions.", vErrUsed: "Un bon a déjà été utilisé pour cette adresse e-mail.", vErrOwned: "Tu as déjà cette série de questions – choisis-en une autre.", vErrClaimed: "Un bon a déjà été utilisé dans ce navigateur.", vErr: "Cela n’a pas fonctionné. Réessaie." },
    hi: { name: 'एडवेंट कैलेंडर', open: '24 में से %1 खिड़कियाँ खुली', answered: '%2 में से %1 के जवाब दिए', soon: 'पहली खिड़की 1 दिसंबर को खुलेगी।',
      door: 'खिड़की %1', locked: 'खिड़की %1, %1 दिसंबर को खुलेगी।', back: 'कैलेंडर पर वापस', wreath: '%1 जलती मोमबत्तियों वाली एडवेंट माला',
      join: 'भाग लें और वाउचर पाएँ',
      oneVoucher: 'हर व्यक्ति को एक ही वाउचर मिलता है, चाहे आप कई कैलेंडर पूरे करें।',
      mOn: 'संगीत चालू करें', mOff: 'संगीत बंद करें', mInstrumental: 'केवल धुन', mVocal: 'गीत के साथ', mChoice: 'क्रिसमस गीत का संस्करण',
      vTitle: "आपका वाउचर", vLead: "आपने सभी 24 खिड़कियों के जवाब दे दिए। एक प्रश्न-सेट चुनें – हम उसे आपके ईमेल पते के लिए अनलॉक कर देंगे।", vButton: "वाउचर लें", vChoose: "प्रश्न-सेट", vPick: "कृपया चुनें …", vEmail: "आपका ईमेल पता", vPrivacy: "आपको साइन-इन बटन वाला एक ईमेल मिलेगा। हम पते का उपयोग सिर्फ़ इसी के लिए और आपके Qwissit खाते के लिए करते हैं।", vPrivacyLink: "गोपनीयता", vSend: "वाउचर भुनाएँ", vSent: "हो गया! हमने %1 पर ईमेल भेजा है। उसमें बटन दबाएँ – फिर „%2“ आपके लिए अनलॉक हो जाएगा।", vSentNoMail: "अनलॉक हो गया! Qwissit ऐप में %1 से साइन इन करें – फिर „%2“ आपके लिए खुला है।", vClaimed: "वाउचर भुनाया गया: „%1“। साइन-इन बटन वाला ईमेल आपके इनबॉक्स में है।", vErrEmail: "कृपया ईमेल पता जाँचें।", vErrChoice: "कृपया एक प्रश्न-सेट चुनें।", vErrUsed: "इस ईमेल पते के लिए वाउचर पहले ही भुनाया जा चुका है।", vErrOwned: "यह प्रश्न-सेट आपके पास पहले से है – कोई दूसरा चुनें।", vErrClaimed: "इस ब्राउज़र में वाउचर पहले ही भुनाया जा चुका है।", vErr: "यह काम नहीं किया। कृपया फिर से कोशिश करें।" },
    zh: { name: '降临节日历', open: '24 扇小门已开 %1 扇', answered: '已答 %1 / %2', soon: '第一扇小门将于 12 月 1 日打开。',
      door: '第 %1 扇小门', locked: '第 %1 扇小门将于 12 月 %1 日打开。', back: '返回日历', wreath: '点燃 %1 支蜡烛的降临节花环',
      join: '参与并赢取兑换券',
      oneVoucher: '每人限一张兑换券，即使参加多个日历也是如此。',
      mOn: '播放音乐', mOff: '关闭音乐', mInstrumental: '纯音乐', mVocal: '带歌词', mChoice: '圣诞歌曲版本',
      vTitle: "你的兑换券", vLead: "你已答完全部 24 扇小门。选择一个题库——我们会为你的电子邮箱解锁它。", vButton: "领取兑换券", vChoose: "题库", vPick: "请选择 …", vEmail: "你的电子邮箱", vPrivacy: "你会收到一封带登录按钮的邮件。我们只将该地址用于此目的和你的 Qwissit 账户。", vPrivacyLink: "隐私", vSend: "兑换", vSent: "完成！我们已向 %1 发送邮件。点击邮件中的按钮，即可解锁“%2”。", vSentNoMail: "已解锁！在 Qwissit 应用中用 %1 登录，即可使用“%2”。", vClaimed: "兑换券已兑换：“%1”。带登录按钮的邮件在你的收件箱中。", vErrEmail: "请检查电子邮箱地址。", vErrChoice: "请选择一个题库。", vErrUsed: "此电子邮箱已兑换过兑换券。", vErrOwned: "你已拥有此题库——请另选一个。", vErrClaimed: "此浏览器已兑换过兑换券。", vErr: "操作失败，请重试。" }
  };
  // Doors mixed as on a real calendar, the same order everywhere
  var DOOR_ORDER = [7, 15, 1, 22, 11, 4, 18, 9, 24, 3, 13, 20, 6, 16, 2, 10, 23, 5, 19, 12, 8, 21, 14, 17];
  var SVG_NS = 'http://www.w3.org/2000/svg';
  var svgCount = 0;

  function svg(tag, attrs, parent) {
    var node = document.createElementNS(SVG_NS, tag);
    for (var k in attrs) if (attrs.hasOwnProperty(k)) node.setAttribute(k, attrs[k]);
    if (parent) parent.appendChild(node);
    return node;
  }

  /** Advent wreath with four candles, `lit` of them burning (one per Sunday of Advent reached) */
  function wreath(lit, label) {
    var id = 'qwa' + (++svgCount);
    var root = svg('svg', { viewBox: '0 0 800 230', role: 'img', 'aria-label': label, class: 'wreath' });
    var defs = svg('defs', {}, root);
    var halo = svg('radialGradient', { id: id + 'h' }, defs);
    svg('stop', { offset: '0', 'stop-color': '#FFC46B', 'stop-opacity': '.55' }, halo);
    svg('stop', { offset: '.45', 'stop-color': '#E8B04B', 'stop-opacity': '.18' }, halo);
    svg('stop', { offset: '1', 'stop-color': '#E8B04B', 'stop-opacity': '0' }, halo);
    var fl = svg('linearGradient', { id: id + 'f', x1: '0', y1: '1', x2: '0', y2: '0' }, defs);
    svg('stop', { offset: '0', 'stop-color': '#E8B04B' }, fl);
    svg('stop', { offset: '.6', 'stop-color': '#FFC46B' }, fl);
    svg('stop', { offset: '1', 'stop-color': '#FFE7B0' }, fl);
    var wax = svg('linearGradient', { id: id + 'w', x1: '0', x2: '1' }, defs);
    svg('stop', { offset: '0', 'stop-color': '#C9463B' }, wax);
    svg('stop', { offset: '1', 'stop-color': '#8E2B26' }, wax);

    var snow = svg('g', { class: 'snow', fill: '#fff' }, root);
    for (var s = 0; s < 36; s++) {
      var c = svg('circle', { cx: String((s * 73) % 800), cy: String((s * 41) % 60 - 40), r: String(1 + (s % 3) * 0.6), opacity: String(0.2 + (s % 4) * 0.1) }, snow);
      c.style.setProperty('animation-duration', (8 + (s % 5) * 2.5) + 's');
      c.style.setProperty('animation-delay', (-(s * 1.7) % 8) + 's');
    }
    svg('ellipse', { cx: '400', cy: '186', rx: '290', ry: '16', fill: '#000', opacity: '.4' }, root);
    var greens = ['#173A29', '#1F4A34', '#2B5E42'];
    for (var r = 0; r < 3; r++) {
      for (var i = 0; i < 50; i++) {
        var x = 140 + i * 10.6 + r * 4, y = 150 + r * 8 + Math.sin(i * 1.3 + r) * 6;
        svg('ellipse', { cx: x.toFixed(1), cy: y.toFixed(1), rx: String(16 - r * 2), ry: '6', fill: greens[(i + r) % 3],
          transform: 'rotate(' + ((i + r) % 2 ? 22 : -22) + ' ' + x.toFixed(1) + ' ' + y.toFixed(1) + ')' }, root);
      }
    }
    [230, 330, 470, 570].forEach(function (cx, n) {
      var h = [70, 62, 66, 58][n], top = 150 - h;
      var g = svg('g', {}, root);
      svg('rect', { x: String(cx - 11), y: String(top), width: '22', height: String(h), rx: '3', fill: 'url(#' + id + 'w)' }, g);
      svg('rect', { x: String(cx - 11), y: String(top), width: '5', height: String(h), rx: '2', fill: '#fff', opacity: '.12' }, g);
      svg('path', { d: 'M' + cx + ' ' + top + ' v-7', stroke: '#2A2116', 'stroke-width': '2' }, g);
      if (n < lit) {
        svg('circle', { class: 'glow', cx: String(cx), cy: String(top - 20), r: '46', fill: 'url(#' + id + 'h)' }, g);
        var flame = 'M' + cx + ' ' + (top - 38) + ' C ' + (cx + 9) + ' ' + (top - 24) + ' ' + (cx + 8) + ' ' + (top - 10) + ' ' + cx + ' ' + (top - 6)
          + ' C ' + (cx - 8) + ' ' + (top - 10) + ' ' + (cx - 9) + ' ' + (top - 24) + ' ' + cx + ' ' + (top - 38) + ' Z';
        var core = 'M' + cx + ' ' + (top - 26) + ' C ' + (cx + 4) + ' ' + (top - 18) + ' ' + (cx + 4) + ' ' + (top - 11) + ' ' + cx + ' ' + (top - 8)
          + ' C ' + (cx - 4) + ' ' + (top - 11) + ' ' + (cx - 4) + ' ' + (top - 18) + ' ' + cx + ' ' + (top - 26) + ' Z';
        svg('path', { class: 'flame f' + n, d: flame, fill: 'url(#' + id + 'f)' }, g);
        svg('path', { class: 'flame f' + n, d: core, fill: '#FFF6DA' }, g);
      }
    });
    [205, 282, 400, 520, 612].forEach(function (x, n) {
      svg('rect', { x: String(x), y: String(150 + (n % 2) * 10), width: '12', height: '12', rx: '2', fill: n % 2 ? '#E8B04B' : '#C9463B',
        transform: 'rotate(12 ' + (x + 6) + ' 156)' }, root);
    });
    return root;
  }

  function star() {
    var s = svg('svg', { viewBox: '0 0 24 24', class: 'door-mark', 'aria-hidden': 'true' });
    svg('path', { d: 'M12 2l2.9 6.6 7.1.6-5.4 4.7 1.6 7L12 17.3 5.8 20.9l1.6-7L2 9.2l7.1-.6z', fill: '#FFD58A' }, s);
    return s;
  }

  Widget.prototype.initAdvent = function () {
    var self = this;
    var at = ADVENT_TEXTS[this.lang] || ADVENT_TEXTS.de;
    this.at = at;
    this.box.classList.add('is-advent');
    this.mosaic.hidden = true;
    this.eyebrow.textContent = at.name;
    this.states = {};
    // Answers are kept as visitor progress only on our own pages (data-progress="site"); elsewhere nothing is stored
    this.site = this.host.dataset.progress === 'site' && HOME.indexOf(location.origin + '/') === 0;
    if (!this.set) { this.fail(); return; }
    var today = /[?&]today=(\d{4}-\d{2}-\d{2})/.exec(location.search);
    loadPool('a' + this.set + '_' + this.lang, 'set=' + this.set + '&lang=' + this.lang + (today ? '&today=' + today[1] : ''), function (data) {
      if (!data || !data.ok || !data.advent) { self.fail(); return; }
      self.pool = data;
      self.days = {};
      data.days.forEach(function (day) { self.days[day.d] = day; });
      if (!self.titleText) {
        self.title.textContent = data.title;
        self.box.setAttribute('aria-label', at.name + ' ' + data.title);
      }
      self.by.href = withSource(data.url);
      if (self.site && data.days.length) {
        fetch('/public-api/progress?questions=' + data.days.map(function (d) { return d.id; }).join(','), { credentials: 'same-origin' })
          .then(function (r) { return r.ok ? r.json() : { states: {} }; })
          .then(function (json) { self.states = json.states || {}; self.calendar(); })
          .catch(function () { self.calendar(); });
      } else {
        self.calendar();
      }
    }, 'advent.js');
  };

  /**
   * Christmas song (pool.music: instrumental and sung in the widget language): "Music on/off" and the version,
   * instrumental by default. Never starts by itself; keeps playing while a door is open; the chosen version is
   * remembered in the browser. If the host page blocks our audio (CSP media-src) the control disappears.
   */
  var MUSIC_KEY = 'qwissit_advent_music';
  Widget.prototype.musicRow = function () {
    var self = this, at = this.at, urls = this.pool.music;
    if (!urls || this.musicBlocked || (!urls.instrumental && !urls.vocal)) return;
    if (!this.audio) {
      this.audio = new Audio();
      this.audio.loop = true;
      this.audio.preload = 'none';
      var stored = null;
      try { stored = localStorage.getItem(MUSIC_KEY); } catch (e) { /* blocked storage */ }
      this.variant = stored === 'vocal' && urls.vocal ? 'vocal' : (urls.instrumental ? 'instrumental' : 'vocal');
      this.audio.addEventListener('play', function () { self.musicShow(); });
      this.audio.addEventListener('pause', function () { self.musicShow(); });
      this.audio.addEventListener('error', function () {
        self.musicBlocked = true;
        if (self.musicBox && self.musicBox.parentNode) self.musicBox.parentNode.removeChild(self.musicBox);
      });
    }
    var box = el('div', 'music');
    var play = el('button', 'music-play');
    play.type = 'button';
    play.appendChild(el('i', null, '\u266A'));
    play.appendChild(el('span'));
    play.firstChild.setAttribute('aria-hidden', 'true');
    play.addEventListener('click', function () {
      if (self.audio.paused) self.musicStart(); else self.audio.pause();
    });
    box.appendChild(play);
    if (urls.instrumental && urls.vocal) {
      var choice = el('div', 'music-choice');
      choice.setAttribute('role', 'group');
      choice.setAttribute('aria-label', at.mChoice);
      ['instrumental', 'vocal'].forEach(function (v) {
        var b = el('button', null, v === 'vocal' ? at.mVocal : at.mInstrumental);
        b.type = 'button';
        b.dataset.variant = v;
        b.addEventListener('click', function () {
          if (self.variant === v) return;
          self.variant = v;
          try { localStorage.setItem(MUSIC_KEY, v); } catch (e) { /* blocked storage */ }
          if (!self.audio.paused) self.musicStart(); else self.musicShow();
        });
        choice.appendChild(b);
      });
      box.appendChild(choice);
    }
    this.musicBox = box;
    this.body.appendChild(box);
    this.musicShow();
  };

  Widget.prototype.musicStart = function () {
    var self = this, url = this.pool.music[this.variant];
    if (this.audio.getAttribute('src') !== url) this.audio.src = url;
    var p = this.audio.play();
    if (p && p.catch) p.catch(function () { self.musicShow(); });
  };

  Widget.prototype.musicShow = function () {
    var box = this.musicBox;
    if (!box) return;
    var playing = !this.audio.paused, at = this.at;
    var play = box.querySelector('.music-play');
    play.classList.toggle('is-playing', playing);
    play.lastChild.textContent = playing ? at.mOff : at.mOn;
    var choices = box.querySelectorAll('[data-variant]');
    for (var i = 0; i < choices.length; i++) choices[i].setAttribute('aria-pressed', String(choices[i].dataset.variant === this.variant));
  };

  Widget.prototype.adventCount = function () {
    var self = this;
    return this.pool.days.filter(function (d) { return self.states[d.id]; }).length;
  };

  Widget.prototype.calendar = function (opened) {
    var self = this, at = this.at, pool = this.pool;
    this.clearBody();
    this.body.appendChild(wreath(pool.candles, fmt(at.wreath, pool.candles)));
    var status = el('p', 'advent-status', pool.open ? fmt(at.open, pool.open) + (this.site ? ' · ' + fmt(at.answered, this.adventCount(), 24) : '') : at.soon);
    this.body.appendChild(status);
    this.musicRow();

    var grid = el('div', 'doors');
    DOOR_ORDER.forEach(function (n) {
      var day = self.days[n];
      var state = day ? self.states[day.id] : null;
      var door = el('button', 'door');
      door.type = 'button';
      if (!day) {
        door.classList.add('is-locked');
        door.disabled = n <= pool.open ? false : true;
        door.setAttribute('aria-label', fmt(at.locked, n));
      } else {
        door.setAttribute('aria-label', fmt(at.door, n));
        if (n === pool.open) door.classList.add('is-today');
        if (state) door.classList.add('is-open', state.c ? 'is-right' : 'is-wrong');
      }
      var back = el('span', 'door-back');
      back.appendChild(el('i', 'door-num', String(n)));
      if (state && state.c) back.appendChild(star());
      var front = el('span', 'door-front');
      front.appendChild(el('b', null, String(n)));
      door.appendChild(back);
      door.appendChild(front);
      if (day) {
        door.addEventListener('click', function () {
          if (door.classList.contains('is-open')) { self.adventQuestion(day); return; }
          door.classList.add('is-open');
          setTimeout(function () { self.adventQuestion(day); }, window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 650);
        });
      }
      grid.appendChild(door);
      if (opened === n) setTimeout(function () { door.focus(); }, 0);
    });
    this.body.appendChild(grid);

    if (this.site && this.adventCount() >= 24) this.voucherBox();
    if (!this.site) {
      // The voucher is earned on our own calendar page; its rule is said here too (one per person, 2026-11-30)
      this.body.appendChild(el('p', 'advent-rule', at.oneVoucher));
      var join = el('a', 'more', at.join);
      join.href = withSource(pool.url);
      join.target = '_blank';
      join.rel = 'noopener';
      this.body.appendChild(join);
    }
  };

  Widget.prototype.adventQuestion = function (day) {
    var self = this, t = this.t, at = this.at;
    this.clearBody();
    this.eyebrow.textContent = at.name + ' · ' + fmt(at.door, day.d);
    var wrap = el('div', 'advent-q');
    var q = el('p', 'q');
    rich(q, day.q);
    wrap.appendChild(q);
    var right = day.a.filter(function (a) { return a.c; }).length;
    wrap.appendChild(el('p', 'hint', fmt(right === 1 ? t.countOne : t.count, right).replace('%d', right)));
    var list = el('div', 'answers');
    var buttons = [];
    var answers = shuffle(day.a);
    answers.forEach(function (a, i) {
      var b = el('button', 'answer');
      b.type = 'button';
      b.setAttribute('aria-pressed', 'false');
      b.appendChild(el('span', 'letter', String.fromCharCode(65 + i)));
      var txt = el('span', 'atext');
      rich(txt, a.t);
      b.appendChild(txt);
      b.addEventListener('click', function () {
        if (right === 1) buttons.forEach(function (o) { o.setAttribute('aria-pressed', 'false'); });
        b.setAttribute('aria-pressed', String(b.getAttribute('aria-pressed') !== 'true'));
        check.disabled = !buttons.some(function (o) { return o.getAttribute('aria-pressed') === 'true'; });
      });
      buttons.push(b);
      list.appendChild(b);
    });
    wrap.appendChild(list);
    var actions = el('div', 'actions');
    var check = el('button', 'btn', t.check);
    check.type = 'button';
    check.disabled = true;
    var back = el('button', 'btn ghost', at.back);
    back.type = 'button';
    back.addEventListener('click', function () { self.eyebrow.textContent = at.name; self.calendar(day.d); });
    actions.appendChild(check);
    actions.appendChild(back);
    wrap.appendChild(actions);

    check.addEventListener('click', function () {
      var ok = true, chosen = [];
      buttons.forEach(function (b, i) {
        var sel = b.getAttribute('aria-pressed') === 'true', c = answers[i].c;
        if (sel) chosen.push(answers[i].id);
        if (c && sel) b.classList.add('is-right');
        else if (c) b.classList.add('is-missed');
        else if (sel) b.classList.add('is-miss');
        if (sel !== !!c) ok = false;
        b.disabled = true;
      });
      var prev = self.states[day.id];
      self.states[day.id] = { c: ok ? 1 : 0, w: ok ? 0 : ((prev && prev.w) || 0) + 1 };
      if (self.site) {
        fetch('/public-api/progress', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ questionId: day.id, answerIds: chosen }) }).catch(function () { /* kept in the page anyway */ });
      }
      var fb = el('div', 'feedback' + (ok ? '' : ' is-wrong'));
      fb.appendChild(el('p', 'verdict', ok ? t.correct : t.wrong));
      if (day.x) { var x = el('p', 'explain'); rich(x, day.x); fb.appendChild(x); }
      var more = el('a', 'more', t.more);
      more.href = withSource(day.u);
      more.target = '_blank';
      more.rel = 'noopener';
      fb.appendChild(more);
      wrap.insertBefore(fb, actions);
      check.hidden = true;
      self.live.textContent = ok ? t.correct : t.wrong;
      back.className = 'btn';
      back.focus();
    });
    this.body.appendChild(wrap);
    var first = buttons[0];
    if (first) first.focus({ preventScroll: true });
  };


  // ---- voucher (only on our own pages): all 24 doors answered → choose a paid set, unlocked for an e-mail address ----

  Widget.prototype.voucherUrl = function () {
    var today = /[?&]today=(\d{4}-\d{2}-\d{2})/.exec(location.search);
    return '/public-api/advent-voucher' + (today ? '?today=' + today[1] : '');
  };

  Widget.prototype.voucherBox = function () {
    var self = this, at = this.at;
    var box = el('div', 'voucher');
    this.body.appendChild(box);
    var url = this.voucherUrl();
    fetch(url + (url.indexOf('?') < 0 ? '?' : '&') + 'set=' + this.set + '&lang=' + this.lang, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data.claimed) {
          box.appendChild(el('p', 'voucher-text', fmt(at.vClaimed, data.claimed.name)));
        } else if (data.eligible && data.sets && data.sets.length) {
          box.appendChild(el('p', 'voucher-title', at.vTitle));
          box.appendChild(el('p', 'voucher-text', at.vLead));
          var go = el('button', 'btn', at.vButton);
          go.type = 'button';
          go.addEventListener('click', function () { self.voucherForm(data.sets); });
          box.appendChild(go);
        } else {
          box.hidden = true;
        }
      })
      .catch(function () { box.hidden = true; });
  };

  Widget.prototype.voucherForm = function (subjects) {
    var self = this, at = this.at;
    this.clearBody();
    var form = el('form', 'voucher-form');
    form.noValidate = true;
    form.appendChild(el('p', 'voucher-title', at.vTitle));
    form.appendChild(el('p', 'voucher-text', at.vLead));

    var id = 'qwv' + (++svgCount);
    var l1 = el('label', 'field-label', at.vChoose);
    l1.htmlFor = id + 's';
    var select = el('select', 'field');
    select.id = id + 's';
    select.required = true;
    var pick = el('option', null, at.vPick);
    pick.value = '';
    select.appendChild(pick);
    subjects.forEach(function (subject) {
      var group = el('optgroup');
      group.label = subject.appName;
      subject.sets.forEach(function (set) {
        var o = el('option', null, set.name);
        o.value = String(set.id);
        group.appendChild(o);
      });
      select.appendChild(group);
    });
    var l2 = el('label', 'field-label', at.vEmail);
    l2.htmlFor = id + 'e';
    var email = el('input', 'field');
    email.id = id + 'e';
    email.type = 'email';
    email.autocomplete = 'email';
    email.required = true;
    email.maxLength = 190;
    [l1, select, l2, email].forEach(function (n) { form.appendChild(n); });

    var privacy = el('p', 'hint', at.vPrivacy + ' ');
    var plink = el('a', 'more', at.vPrivacyLink);
    plink.href = this.lang === 'de' ? '/datenschutz/#adventskalender' : '/en/privacy/#advent-calendar';
    plink.target = '_blank';
    plink.rel = 'noopener';
    privacy.appendChild(plink);
    form.appendChild(privacy);
    var msg = el('p', 'voucher-error');
    msg.setAttribute('aria-live', 'polite');
    form.appendChild(msg);

    var actions = el('div', 'actions');
    var send = el('button', 'btn', at.vSend);
    send.type = 'submit';
    var back = el('button', 'btn ghost', at.back);
    back.type = 'button';
    back.addEventListener('click', function () { self.calendar(); });
    actions.appendChild(send);
    actions.appendChild(back);
    form.appendChild(actions);

    var errors = { email: at.vErrEmail, choice: at.vErrChoice, email_used: at.vErrUsed, owned: at.vErrOwned, claimed: at.vErrClaimed };
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      msg.textContent = '';
      if (!select.value) { msg.textContent = at.vErrChoice; select.focus(); return; }
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim())) { msg.textContent = at.vErrEmail; email.focus(); return; }
      send.disabled = true;
      fetch(self.voucherUrl(), { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ set: self.set, lang: self.lang, email: email.value.trim(), choice: +select.value }) })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          if (!data.ok) { msg.textContent = errors[data.error] || at.vErr; send.disabled = false; return; }
          self.clearBody();
          var done = el('div', 'voucher');
          done.appendChild(el('p', 'voucher-title', at.vTitle));
          done.appendChild(el('p', 'voucher-text', fmt(data.mailed ? at.vSent : at.vSentNoMail, data.email, data.name)));
          var again = el('button', 'btn ghost', at.back);
          again.type = 'button';
          again.addEventListener('click', function () { self.calendar(); });
          done.appendChild(again);
          self.body.appendChild(done);
          self.live.textContent = at.vTitle;
          again.focus();
        })
        .catch(function () { msg.textContent = at.vErr; send.disabled = false; });
    });
    this.body.appendChild(form);
    select.focus({ preventScroll: true });
  };

  // ---- learning platforms (data-mode="lms"): a whole level or exam of a course, served by /lms/v1/ ------------
  // The player page (App\Lms\Player) puts the widget into an iframe of the platform. Questions come one by one
  // without solutions (POST question), every answer is graded by our server (POST answer); a level repeats wrong
  // questions at the end, an exam shows nothing until the end. The signed result goes to the platform page with
  // postMessage – only to its own origin (data-origin) – and its server confirms it with us.

  var LMS_TEXTS = {
    de: { level: 'Frage %1 von %2', repeat: 'Wiederholung · noch %1 offen', exam: 'Prüfung · Frage %1 von %2', time: 'Restzeit %1',
      grade: 'Note: %1 %', first: '%1 von %2 Fragen beim ersten Versuch richtig', sending: 'Ergebnis wird an den Kurs übertragen …',
      saved: 'Ergebnis gespeichert.', notSaved: 'Das Ergebnis konnte nicht gespeichert werden. Bitte die Seite neu laden.', previewNote: 'Vorschau – das Ergebnis wird nicht gespeichert.',
      stamp: 'Bestanden', stampFail: 'Nicht bestanden', close: 'Schließen', timeUp: 'Die Zeit ist abgelaufen. Offene Fragen zählen als falsch.', review: 'Auflösung', yours: 'Deine Antwort', prevQ: 'Vorherige Frage', nextQ: 'Nächste Frage',
      known: 'Bereits früher richtig: %1 von %2', session: 'Diese Runde ist abgelaufen. Bitte die Aktivität im Kurs neu laden.', retry: 'Erneut versuchen',
      pause: 'Pause', resume: 'Weiter', paused: 'Die Prüfung ist pausiert. Die Zeit steht.',
      report: 'Fehlerhafte Frage melden', reportWhy: 'Was stimmt nicht?', rAnswer: 'Antwort falsch', rUnclear: 'Frage unklar', rTypo: 'Tippfehler', rOther: 'Sonstiges',
      reportText: 'Was genau? (freiwillig)', reportNote: 'Deine Meldung geht an Qwissit – ohne deinen Namen. Bitte schreibe keine Namen hinein.', send: 'Senden', cancel: 'Abbrechen',
      reportThanks: 'Danke! Die Meldung ist bei Qwissit angekommen.', reportMany: 'Zu viele Meldungen – bitte später noch einmal versuchen.', reportError: 'Die Meldung konnte nicht gesendet werden.', reportNeed: 'Bitte schreibe kurz, was nicht stimmt.' },
    en: { level: 'Question %1 of %2', repeat: 'Review · %1 left', exam: 'Exam · Question %1 of %2', time: 'Time left %1',
      grade: 'Grade: %1 %', first: '%1 of %2 questions right at the first try', sending: 'Sending the result to your course …',
      saved: 'Result saved.', notSaved: 'The result could not be saved. Please reload the page.', previewNote: 'Preview – the result is not saved.',
      stamp: 'Passed', stampFail: 'Not passed', close: 'Close', timeUp: 'Time is up. Open questions count as wrong.', review: 'Answers', yours: 'Your answer', prevQ: 'Previous question', nextQ: 'Next question',
      known: 'Right in earlier rounds: %1 of %2', session: 'This round has expired. Please reload the activity in your course.', retry: 'Try again',
      pause: 'Pause', resume: 'Continue', paused: 'The exam is paused. The clock stands still.',
      report: 'Report a faulty question', reportWhy: 'What is wrong?', rAnswer: 'Wrong answer', rUnclear: 'Question unclear', rTypo: 'Typo', rOther: 'Other',
      reportText: 'What exactly? (optional)', reportNote: 'Your report goes to Qwissit – without your name. Please do not write any names.', send: 'Send', cancel: 'Cancel',
      reportThanks: 'Thank you! Your report has reached Qwissit.', reportMany: 'Too many reports – please try again later.', reportError: 'The report could not be sent.', reportNeed: 'Please say briefly what is wrong.' },
    es: { level: 'Pregunta %1 de %2', repeat: 'Repaso · quedan %1', exam: 'Examen · Pregunta %1 de %2', time: 'Tiempo restante %1',
      grade: 'Nota: %1 %', first: '%1 de %2 preguntas correctas al primer intento', sending: 'Enviando el resultado a tu curso …',
      saved: 'Resultado guardado.', notSaved: 'No se pudo guardar el resultado. Vuelve a cargar la página.', previewNote: 'Vista previa: el resultado no se guarda.',
      stamp: 'Aprobado', stampFail: 'No aprobado', close: 'Cerrar', timeUp: 'Se acabó el tiempo. Las preguntas abiertas cuentan como incorrectas.', review: 'Solución', yours: 'Tu respuesta', prevQ: 'Pregunta anterior', nextQ: 'Pregunta siguiente',
      known: 'Correctas en rondas anteriores: %1 de %2', session: 'Esta ronda ha caducado. Vuelve a cargar la actividad en tu curso.', retry: 'Reintentar',
      pause: 'Pausa', resume: 'Continuar', paused: 'El examen está en pausa. El tiempo no corre.',
      report: 'Informar de una pregunta errónea', reportWhy: '¿Qué está mal?', rAnswer: 'Respuesta incorrecta', rUnclear: 'Pregunta poco clara', rTypo: 'Errata', rOther: 'Otro',
      reportText: '¿Qué exactamente? (opcional)', reportNote: 'Tu aviso llega a Qwissit, sin tu nombre. Por favor, no escribas nombres.', send: 'Enviar', cancel: 'Cancelar',
      reportThanks: '¡Gracias! Tu aviso ha llegado a Qwissit.', reportMany: 'Demasiados avisos; inténtalo de nuevo más tarde.', reportError: 'No se pudo enviar el aviso.', reportNeed: 'Escribe brevemente qué está mal.' },
    fr: { level: 'Question %1 sur %2', repeat: 'Révision · encore %1', exam: 'Examen · Question %1 sur %2', time: 'Temps restant %1',
      grade: 'Note : %1 %', first: '%1 questions sur %2 justes du premier coup', sending: 'Envoi du résultat à ton cours …',
      saved: 'Résultat enregistré.', notSaved: 'Le résultat n’a pas pu être enregistré. Recharge la page.', previewNote: 'Aperçu – le résultat n’est pas enregistré.',
      stamp: 'Réussi', stampFail: 'Pas réussi', close: 'Fermer', timeUp: 'Le temps est écoulé. Les questions sans réponse comptent comme fausses.', review: 'Corrigé', yours: 'Ta réponse', prevQ: 'Question précédente', nextQ: 'Question suivante',
      known: 'Justes lors de tours précédents : %1 sur %2', session: 'Ce tour a expiré. Recharge l’activité dans ton cours.', retry: 'Réessayer',
      pause: 'Pause', resume: 'Continuer', paused: 'L’examen est en pause. Le temps est arrêté.',
      report: 'Signaler une question erronée', reportWhy: 'Qu’est-ce qui ne va pas ?', rAnswer: 'Réponse fausse', rUnclear: 'Question peu claire', rTypo: 'Faute de frappe', rOther: 'Autre',
      reportText: 'Quoi exactement ? (facultatif)', reportNote: 'Ton signalement est envoyé à Qwissit, sans ton nom. Merci de n’y écrire aucun nom.', send: 'Envoyer', cancel: 'Annuler',
      reportThanks: 'Merci ! Ton signalement est arrivé chez Qwissit.', reportMany: 'Trop de signalements – réessaie plus tard.', reportError: 'Le signalement n’a pas pu être envoyé.', reportNeed: 'Écris brièvement ce qui ne va pas.' },
    hi: { level: 'प्रश्न %1 / %2', repeat: 'दोहराव · %1 बाकी', exam: 'परीक्षा · प्रश्न %1 / %2', time: 'शेष समय %1',
      grade: 'अंक: %1 %', first: 'पहली कोशिश में %2 में से %1 प्रश्न सही', sending: 'परिणाम आपके कोर्स में भेजा जा रहा है …',
      saved: 'परिणाम सहेजा गया।', notSaved: 'परिणाम सहेजा नहीं जा सका। कृपया पेज फिर से लोड करें।', previewNote: 'पूर्वावलोकन – परिणाम सहेजा नहीं जाता।',
      stamp: 'उत्तीर्ण', stampFail: 'अनुत्तीर्ण', close: 'बंद करें', timeUp: 'समय समाप्त। खुले प्रश्न गलत गिने जाएंगे।', review: 'उत्तर', yours: 'आपका उत्तर', prevQ: 'पिछला प्रश्न', nextQ: 'अगला प्रश्न',
      known: 'पहले के राउंड में सही: %2 में से %1', session: 'यह राउंड समाप्त हो गया। कृपया कोर्स में गतिविधि फिर से लोड करें।', retry: 'फिर से कोशिश करें',
      pause: 'रोकें', resume: 'जारी रखें', paused: 'परीक्षा रुकी हुई है। समय रुका है।',
      report: 'गलत प्रश्न की सूचना दें', reportWhy: 'क्या गलत है?', rAnswer: 'उत्तर गलत', rUnclear: 'प्रश्न अस्पष्ट', rTypo: 'टाइपिंग की गलती', rOther: 'अन्य',
      reportText: 'ठीक-ठीक क्या? (वैकल्पिक)', reportNote: 'आपकी सूचना Qwissit को जाती है – आपके नाम के बिना। कृपया इसमें कोई नाम न लिखें।', send: 'भेजें', cancel: 'रद्द करें',
      reportThanks: 'धन्यवाद! आपकी सूचना Qwissit तक पहुँच गई है।', reportMany: 'बहुत अधिक सूचनाएँ – कृपया बाद में फिर प्रयास करें।', reportError: 'सूचना भेजी नहीं जा सकी।', reportNeed: 'कृपया संक्षेप में लिखें कि क्या गलत है।' },
    zh: { level: '第 %1 题，共 %2 题', repeat: '复习 · 还剩 %1 题', exam: '考试 · 第 %1 题，共 %2 题', time: '剩余时间 %1',
      grade: '成绩：%1 %', first: '首次作答答对 %1 / %2 题', sending: '正在将结果发送到你的课程 …',
      saved: '结果已保存。', notSaved: '结果无法保存。请重新加载页面。', previewNote: '预览——结果不会保存。',
      stamp: '通过', stampFail: '未通过', close: '关闭', timeUp: '时间到。未作答的题目计为错误。', review: '答案解析', yours: '你的答案', prevQ: '上一题', nextQ: '下一题',
      known: '之前轮次答对：%1 / %2', session: '本轮已过期。请在课程中重新加载该活动。', retry: '重试',
      pause: '暂停', resume: '继续', paused: '考试已暂停，计时停止。',
      report: '报告错误的题目', reportWhy: '哪里有问题？', rAnswer: '答案错误', rUnclear: '题目不清楚', rTypo: '错别字', rOther: '其他',
      reportText: '具体是什么？（可选）', reportNote: '你的报告会发送给 Qwissit，不含你的姓名。请不要写入任何姓名。', send: '发送', cancel: '取消',
      reportThanks: '谢谢！Qwissit 已收到你的报告。', reportMany: '报告过多，请稍后再试。', reportError: '报告无法发送。', reportNeed: '请简单说明哪里有问题。' }
  };

  Widget.prototype.initLms = function () {
    var d = this.host.dataset;
    this.lt = LMS_TEXTS[this.lang] || LMS_TEXTS.de;
    this.session = d.session || '';
    this.api = /^\/[A-Za-z0-9._~/-]*\/$/.test(d.api || '') && !/\.\.|\/\//.test(d.api) ? d.api : '/lms/v1/';
    this.inline = d.embed === 'inline';
    // data-review: a finished round shown again on the start page (picture and finale), its result is not sent again
    this.review = d.review === '1';
    // shown below the platform's finished screen: the picture starts at the left edge, under its small mosaic
    if (this.review) {
      this.box.classList.add('is-review');
      // the player page gives its element 8 px all round (lms-player.css)
      this.host.style.padding = '0';
    }
    // data-report: the platform passes POST report on, so "Report a faulty question" may show
    this.canReport = d.report === '1';
    this.origin = /^https?:\/\/[^/\s]+$/.test(d.origin || '') ? d.origin : '';
    this.box.classList.add('is-lms');
    // data-badge="0": the platform shows the name of the course right above (WordPress), so no badge with it here
    if (d.badge === '0') this.box.classList.add('no-badge');
    this.eyebrow.textContent = '';
    // No "Quiz by Qwissit" in a learning platform: the platform's page names Qwissit below the frame
    var foot = this.by.parentNode;
    foot.removeChild(this.by);
    if (!foot.firstChild) foot.hidden = true;
    this.lmsCount = 0;
    var self = this;
    // The platform's iframe follows the height of the player (no inner scrollbar on phones)
    if (this.origin && window.parent !== window) {
      var report = function () {
        // the content, not the document (that is never smaller than the frame, so the frame would only grow)
        var height = Math.ceil(document.body.getBoundingClientRect().height + (parseFloat(getComputedStyle(document.body).marginTop) || 0) * 2);
        if (height !== self.lastHeight) {
          self.lastHeight = height;
          window.parent.postMessage({ type: 'qwissit:height', height: height }, self.origin);
        }
      };
      if (window.ResizeObserver) new ResizeObserver(report).observe(document.body); else setInterval(report, 1000);
      // The platform says whether it saved the grade
      window.addEventListener('message', function (event) {
        if (event.origin !== self.origin || !event.data) return;
        // a finished round shown again: the platform opened it once more, the finale plays from the start
        // the platform can show notes of the player in a dialog of its page
        if (event.data.type === 'qwissit:host') {
          self.hostDialogs = event.data.dialogs === true;
          // the page may play our sounds while we may not yet (Safari: the click on "Start round" was on the page)
          sound.hostPost = event.data.sound === true ? function (message) { self.lmsPost(message); } : null;
          soundPending();
          return;
        }
        // the report form of the platform's dialog was sent
        if (event.data.type === 'qwissit:report-send') {
          var why = ['answer', 'unclear', 'typo', 'other'].indexOf(event.data.reason) >= 0 ? event.data.reason : 'answer';
          if (self.reportSend) self.reportSend(why, String(event.data.message || '').trim().slice(0, 1000));
          return;
        }
        if (event.data.type === 'qwissit:replay' && self.replayNow) { soundHalt(false); self.replayNow(); return; }
        // the platform closed its dialog: picture and sound stop at once
        if (event.data.type === 'qwissit:stop') { self.lmsStop(); return; }
        // whether the round reached the pass mark of the platform: the stamp at the end of the finale
        if (typeof event.data.passed === 'boolean' && (event.data.type === 'qwissit:saved' || event.data.type === 'qwissit:passed')) {
          self.lmsPassed(event.data.passed);
        }
        if (event.data.type !== 'qwissit:saved') return;
        // the platform has a finished screen to go back to: a close button beside the sound switch
        if (event.data.closable === true && !self.review) self.lmsCloser();
        if (self.savedNote) self.savedNote.textContent = self.savedText(event.data);
      });
    }
    if (this.inline) {
      // The platform page says whether it saved the grade
      this.host.addEventListener('qwissit:saved', function (event) {
        if (event.detail && typeof event.detail.passed === 'boolean') self.lmsPassed(event.detail.passed);
        if (self.savedNote && event.detail) self.savedNote.textContent = self.savedText(event.detail);
      });
    }
    this.lmsLoad();
  };

  /** Line under the result after the platform answered: saved, not saved, or a preview (an editor or a teacher
   *  plays, nothing is saved on purpose; platforms that do not send "preview" get the first two only) */
  Widget.prototype.savedText = function (reply) {
    if (reply.preview) return this.lt.previewNote;
    return reply.ok ? this.lt.saved : this.lt.notSaved;
  };

  /** POST JSON to /lms/v1/<path> (same origin as the player page, no cookies) */
  Widget.prototype.lmsCall = function (path, data, done) {
    var self = this;
    data.session = this.session;
    fetch(this.api + path, { method: 'POST', credentials: 'omit', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
      .then(function (r) { return r.json().then(function (json) { return { status: r.status, json: json }; }); })
      .then(function (res) {
        if (res.status === 401 || res.status === 403 || res.status === 404) { self.lmsFail(self.lt.session, false); return; }
        if (res.status !== 200) { self.lmsFail(self.t.answerError, true); return; }
        done(res.json);
      })
      .catch(function () { self.lmsFail(self.t.answerError, true); });
  };

  /**
   * "Report a faulty question" below an answered question: a link that turns into a small form (reason, optional
   * text). Its own call, so a failure never replaces the round (lmsCall would).
   */
  Widget.prototype.lmsReport = function (parent, questionId) {
    if (!this.canReport || !questionId) return;
    var self = this, t = this.lt;
    var wrap = el('div', 'report');
    var link = el('button', 'report-link', t.report);
    link.type = 'button';
    wrap.appendChild(link);
    parent.appendChild(wrap);
    var done = function (text) {
      while (wrap.firstChild) wrap.removeChild(wrap.firstChild);
      wrap.appendChild(el('p', 'report-msg', text));
      self.live.textContent = text;
    };
    var reasons = [['answer', t.rAnswer], ['unclear', t.rUnclear], ['typo', t.rTypo], ['other', t.rOther]];
    // sent: the platform's dialog shows the answer; this question gets no second report
    var post = function (reason, message, answer) {
      fetch(self.api + 'report', { method: 'POST', credentials: 'omit', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ session: self.session, question: questionId, reason: reason, message: message }) })
        .then(function (r) { answer(r.status === 200 ? t.reportThanks : r.status === 429 ? t.reportMany : '', r.status === 200 || r.status === 429); })
        .catch(function () { answer('', false); });
    };
    link.addEventListener('click', function () {
      // the platform shows the form in a dialog of its page (centred) and gives back what was chosen
      if (self.hostDialogs) {
        self.reportSend = function (reason, message) {
          post(reason, message, function (text, ok) {
            self.lmsPost({ type: 'qwissit:report-done', ok: ok, text: ok ? text : t.reportError });
            if (ok) { self.reportSend = null; if (link.parentNode) link.parentNode.removeChild(link); self.live.textContent = text; }
          });
        };
        self.lmsPost({ type: 'qwissit:report', texts: { label: t.report, title: t.reportWhy, reasons: reasons,
          placeholder: t.reportText, note: t.reportNote, need: t.reportNeed, send: t.send, cancel: t.cancel } });
        return;
      }
      wrap.removeChild(link);
      var form = el('div', 'report-form');
      form.setAttribute('role', 'group');
      form.setAttribute('aria-label', t.report);
      form.appendChild(el('p', 'report-h', t.reportWhy));
      var chips = el('ul', 'chips'), reason = 'answer', buttons = [];
      reasons.forEach(function (r) {
        var b = el('button', 'chip', r[1]);
        b.type = 'button';
        b.setAttribute('aria-pressed', String(r[0] === reason));
        b.addEventListener('click', function () {
          reason = r[0];
          buttons.forEach(function (o) { o.b.setAttribute('aria-pressed', String(o.k === reason)); });
        });
        buttons.push({ k: r[0], b: b });
        var li = el('li');
        li.appendChild(b);
        chips.appendChild(li);
      });
      form.appendChild(chips);
      var text = el('textarea', 'report-text');
      text.maxLength = 1000;
      text.rows = 3;
      text.placeholder = t.reportText;
      text.setAttribute('aria-label', t.reportText);
      form.appendChild(text);
      var note = el('p', 'report-note', t.reportNote);
      form.appendChild(note);
      var row = el('div', 'report-row');
      var send = el('button', 'btn', t.send), cancel = el('button', 'btn ghost', t.cancel);
      send.type = cancel.type = 'button';
      row.appendChild(send);
      row.appendChild(cancel);
      form.appendChild(row);
      wrap.appendChild(form);
      buttons[0].b.focus();
      cancel.addEventListener('click', function () {
        wrap.removeChild(form);
        wrap.appendChild(link);
        link.focus();
      });
      send.addEventListener('click', function () {
        var message = text.value.trim();
        if (reason === 'other' && message.length < 3) { note.textContent = t.reportNeed; self.live.textContent = t.reportNeed; text.focus(); return; }
        send.disabled = cancel.disabled = true;
        var fail = function () { send.disabled = cancel.disabled = false; note.textContent = t.reportError; self.live.textContent = t.reportError; };
        fetch(self.api + 'report', { method: 'POST', credentials: 'omit', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ session: self.session, question: questionId, reason: reason, message: message }) })
          .then(function (r) {
            if (r.status === 200) done(t.reportThanks); else if (r.status === 429) done(t.reportMany); else fail();
          })
          .catch(fail);
      });
    });
  };

  Widget.prototype.lmsFail = function (message, retry) {
    var self = this;
    this.stopTimer();
    this.clearBody();
    var note = el('div', 'feedback is-wrong');
    note.appendChild(el('p', 'verdict', message));
    this.body.appendChild(note);
    if (retry) {
      var actions = el('div', 'actions');
      var again = el('button', 'btn', this.lt.retry);
      again.type = 'button';
      again.addEventListener('click', function () { self.lmsLoad(); });
      actions.appendChild(again);
      this.body.appendChild(actions);
    }
    this.live.textContent = message;
  };

  Widget.prototype.lmsLoad = function () {
    var self = this;
    // The first answer also brings the picture of the level (motif, saying, finale slot), once per round
    this.lmsCall('question', this.mosaicAsked ? {} : { mosaic: 1 }, function (data) {
      if (!self.mosaicAsked) {
        self.mosaicAsked = true;
        if (data.mode === 'level' && data.hasOwnProperty('mosaic')) {
          var seed = data.order.reduce(function (sum, id) { return sum + id; }, 0);
          self.useBoard(data.mosaic, data.total, seed);
        }
      }
      self.lmsState(data);
      if (data.done) self.lmsResult(data); else if (data.paused) self.lmsPaused(data); else self.lmsQuestion(data);
    });
  };

  /** Mosaic of the whole round in the order of the server; tiles of this round, earlier progress dimmed */
  Widget.prototype.lmsState = function (data) {
    // an exam takes the full width of its frame (a level does so with its board)
    if (data && data.mode) this.box.classList.toggle('is-exam', data.mode === 'exam');
    // colour of the set (sent once, with the mosaic): light tint for the badge of the course
    if (data && /^#[0-9A-Fa-f]{6}$/.test(data.color || '')) this.box.style.setProperty('--qw-set', data.color);
    var self = this;
    this.state = data;
    if (this.board) {
      // the question at position k of the server's order (the order of asking) uncovers tile k: the picture is
      // uncovered from the top left to the right, row by row
      var board = this.board, isSolved = {}, isWrong = {};
      data.solved.forEach(function (id) { isSolved[id] = 1; });
      data.wrong.forEach(function (id) { isWrong[id] = 1; });
      this.lmsTile = {};
      data.order.forEach(function (id, k) {
        var i = k;
        self.lmsTile[id] = i;
        board.states[i] = isSolved[id] ? 'done' : isWrong[id] ? 'wrong' : 'open';
      });
      if (!board.complete) board.drawCover();
      this.boardLabel();
      this.lmsClock(data);
      return;
    }
    if (this.lmsCount !== data.total) {
      while (this.mosaic.firstChild) this.mosaic.removeChild(this.mosaic.firstChild);
      this.tiles = [];
      this.tileOf = {};
      var cols = Math.max(3, Math.ceil(Math.sqrt(data.total)));
      this.mosaic.style.gridTemplateColumns = 'repeat(' + cols + ',1fr)';
      data.order.forEach(function (id, i) {
        var tile = el('span', 'tile');
        tile.style.setProperty('--i', String(i));
        self.tiles.push(tile);
        self.tileOf[id] = tile;
        self.mosaic.appendChild(tile);
      });
      this.lmsCount = data.total;
    }
    var solved = {}, wrong = {}, known = {};
    data.solved.forEach(function (id) { solved[id] = 1; });
    data.wrong.forEach(function (id) { wrong[id] = 1; });
    data.known.forEach(function (id) { known[id] = 1; });
    var current = data.question ? data.question.id : 0;
    data.order.forEach(function (id) {
      var tile = self.tileOf[id];
      var cls = 'tile';
      if (solved[id]) cls += data.mode === 'exam' ? ' is-answered' : ' is-correct';
      else if (wrong[id]) cls += ' is-wrong';
      // known from an earlier round: only a level shows it, an exam starts blank every time
      else if (known[id] && data.mode !== 'exam') cls += ' is-known';
      if (id === current) cls += ' is-current';
      if (tile.className.indexOf('is-flipping') !== -1) cls += ' is-flipping';
      tile.className = cls;
    });
    this.mosaic.setAttribute('aria-label', fmt(this.t.mosaic, data.answered, data.total));
    this.lmsClock(data);
  };

  /** The clock of the round: it runs, or it stands while an exam is paused (the time left is kept for the screen) */
  Widget.prototype.lmsClock = function (data) {
    if (data.paused) {
      this.stopTimer();
      this.deadline = 0;
      return;
    }
    this.startTimer(data.seconds_left);
  };

  function clock(seconds) {
    var left = Math.max(0, Math.round(seconds));
    return Math.floor(left / 60) + ':' + ('0' + left % 60).slice(-2);
  }

  /** Stop the clock of an exam or let it run again; the server keeps the time */
  Widget.prototype.lmsPause = function (paused) {
    var self = this;
    this.stopTimer();
    this.lmsCall('pause', { paused: paused }, function (data) {
      self.lmsState(data);
      if (data.done) self.lmsResult(data); else if (data.paused) self.lmsPaused(data); else self.lmsLoad();
    });
  };

  /** A paused exam: the question is gone, only the time left and the way back show */
  Widget.prototype.lmsPaused = function (data) {
    var self = this;
    this.clearBody();
    this.eyebrow.textContent = fmt(this.lt.exam, Math.min(data.answered + 1, data.total), data.total);
    this.timerNode = null;
    var time = el('p', 'timer', fmt(this.lt.time, clock(data.seconds_left || 0)));
    this.body.appendChild(time);
    var note = el('p', 'q paused', this.lt.paused);
    note.tabIndex = -1;
    this.body.appendChild(note);
    var actions = el('div', 'actions');
    var resume = el('button', 'btn', this.lt.resume);
    resume.type = 'button';
    resume.addEventListener('click', function () { resume.disabled = true; self.lmsPause(false); });
    actions.appendChild(resume);
    this.body.appendChild(actions);
    this.live.textContent = this.lt.paused;
    resume.focus({ preventScroll: true });
  };

  Widget.prototype.startTimer = function (seconds) {
    var self = this;
    this.stopTimer();
    if (seconds == null) { this.deadline = 0; return; }
    this.deadline = Date.now() + seconds * 1000;
    var tick = function () {
      var left = Math.max(0, Math.round((self.deadline - Date.now()) / 1000));
      if (self.timerNode) self.timerNode.textContent = fmt(self.lt.time, clock(left));
      if (left === 0) { self.stopTimer(); self.lmsLoad(); }
    };
    this.timer = setInterval(tick, 1000);
    this.tick = tick;
  };

  Widget.prototype.stopTimer = function () {
    if (this.timer) clearInterval(this.timer);
    this.timer = 0;
  };

  Widget.prototype.lmsQuestion = function (data) {
    var self = this;
    var q = data.question;
    var exam = data.mode === 'exam';
    var open = data.total - data.solved.length;
    this.clearBody();
    this.eyebrow.textContent = exam ? fmt(this.lt.exam, data.answered + 1, data.total)
      : q.retry ? fmt(this.lt.repeat, open) : fmt(this.lt.level, data.answered + 1, data.total);
    if (this.deadline) {
      this.timerNode = el('p', 'timer');
      this.timerNode.setAttribute('role', 'timer');
      if (data.pausable) {
        // the clock can be stopped: the button sits beside it, and with it the question disappears
        var row = el('div', 'timerrow');
        var pause = el('button', 'btn ghost', this.lt.pause);
        pause.type = 'button';
        pause.addEventListener('click', function () { pause.disabled = true; self.lmsPause(true); });
        row.appendChild(this.timerNode);
        row.appendChild(pause);
        this.body.appendChild(row);
      } else {
        this.body.appendChild(this.timerNode);
      }
      this.tick();
    } else {
      this.timerNode = null;
    }
    if (!exam && data.known.length && !data.answered) {
      this.body.appendChild(el('p', 'hint', fmt(this.lt.known, data.known.length, data.total)));
    }
    var text = rich(el('p', 'q'), q.q);
    text.id = 'qw-q';
    text.tabIndex = -1;
    var hasImg = !!(q.img && q.img.url);
    // Exam with a picture: from a certain width the picture stands on the left, question and answers beside it,
    // so both are in view at once (as the board of a level). Narrower: one below the other as before.
    var main = this.body;
    var pic = this.body;
    if (exam && hasImg) {
      var split = el('div', 'qsplit');
      pic = el('div', 'qsplit-pic');
      main = el('div', 'qsplit-main');
      split.appendChild(pic);
      split.appendChild(main);
      this.body.appendChild(split);
      main.appendChild(text);
    } else {
      this.body.appendChild(text);
    }
    if (hasImg) {
      var img = el('img', 'qimg');
      img.src = viaProxy(q.img.url);
      img.alt = q.img.alt || '';
      pic.appendChild(img);
    }
    var multi = q.n > 1;
    main.appendChild(el('p', 'hint', (q.n === 1 ? this.t.countOne : this.t.count).replace('%d', q.n)));
    var answers = shuffle(q.a);
    var list = el('ul', 'answers');
    list.setAttribute('aria-labelledby', 'qw-q');
    var buttons = [];
    var check = el('button', 'btn', this.t.check);
    check.type = 'button';
    check.disabled = true;
    var submit = function () {
      check.disabled = true;
      var chosen = [];
      answers.forEach(function (a, i) {
        if (buttons[i].getAttribute('aria-pressed') === 'true') chosen.push(a.id);
        buttons[i].disabled = true;
      });
      list.classList.add('is-busy');
      self.lmsCall('answer', { question: q.id, answers: chosen }, function (res) {
        list.classList.remove('is-busy');
        self.lmsAfter(q, answers, buttons, chosen, res);
      });
    };
    answers.forEach(function (answer, i) {
      var li = el('li');
      var btn = el('button', 'answer');
      btn.type = 'button';
      btn.appendChild(el('span', 'letter', String.fromCharCode(65 + i)));
      btn.appendChild(rich(el('span', 'atext'), answer.t));
      btn.setAttribute('aria-pressed', 'false');
      btn.addEventListener('click', function () {
        if (!multi) buttons.forEach(function (b) { b.setAttribute('aria-pressed', 'false'); });
        btn.setAttribute('aria-pressed', btn.getAttribute('aria-pressed') === 'true' ? 'false' : 'true');
        check.disabled = !buttons.some(function (b) { return b.getAttribute('aria-pressed') === 'true'; });
        if (!multi && !exam) submit();
      });
      buttons.push(btn);
      li.appendChild(btn);
      list.appendChild(li);
    });
    main.appendChild(list);
    // Single choice in a level answers at once (as in the widget); multiple choice and the exam need the button
    if (multi || exam) {
      var actions = el('div', 'actions');
      check.addEventListener('click', submit);
      actions.appendChild(check);
      main.appendChild(actions);
    }
    if (this.board && this.lmsTile[q.id] != null) {
      var wait = this.board.show(this.lmsTile[q.id], { no: data.answered + 1, text: q.q });
      if (wait) this.holdBody(wait);
    }
    this.lmsShown = (this.lmsShown || 0) + 1;
    if (this.lmsShown > 1) text.focus({ preventScroll: true });
  };

  Widget.prototype.lmsAfter = function (q, answers, buttons, chosen, res) {
    var self = this;
    var actions0 = this.body.querySelector('.actions');
    if (actions0) actions0.parentNode.removeChild(actions0);
    if (res.mode === 'exam') {
      // no feedback in an exam: straight on
      this.toTop();
      this.lmsState(res);
      if (res.done) this.lmsResult(res); else this.lmsLoad();
      return;
    }
    answers.forEach(function (answer, i) {
      var right = res.right.indexOf(answer.id) !== -1;
      var picked = chosen.indexOf(answer.id) !== -1;
      if (right) buttons[i].classList.add(picked ? 'is-right' : 'is-missed');
      else if (picked) buttons[i].classList.add('is-miss');
    });
    var from = this.board ? this.board.states[this.lmsTile[q.id]] : null;
    this.lmsState(res);
    if (this.board) {
      soundPlay(res.correct ? 'correct' : 'wrong');
      this.board.play(this.lmsTile[q.id], from, !!res.correct);
      if (res.done) {
        this.lmsLive = true;   // finished on this page: the finale plays
        if (this.board.motif && !REDUCE) loadFinale();
      }
    }
    var tile = this.board ? null : this.tileOf[q.id];
    if (tile) {
      tile.classList.remove('is-current');
      void tile.offsetWidth;
      tile.classList.add('is-flipping');
      setTimeout(function () { tile.classList.remove('is-flipping'); }, 650);
    }
    var feedback = el('div', 'feedback' + (res.correct ? '' : ' is-wrong'));
    feedback.appendChild(el('p', 'verdict', res.correct ? this.t.correct : this.t.wrong));
    if (res.x) feedback.appendChild(rich(el('p', 'explain'), res.x));
    if (!res.correct) feedback.appendChild(el('p', 'hint', this.t.retryNote));
    this.lmsReport(feedback, q.id);
    this.body.appendChild(feedback);
    this.live.textContent = res.correct ? this.t.correct : this.t.wrong;
    var actions = el('div', 'actions');
    var next = el('button', 'btn', res.done ? this.t.result : this.t.next);
    next.type = 'button';
    next.addEventListener('click', function () {
      if (next.disabled) return;
      next.disabled = true;
      var go = function () {
        self.toTop();
        if (res.done) self.lmsResult(res); else self.lmsLoad();
      };
      // the answered question fades out; the next one fades in when it is there (clearBody takes the class away)
      if (REDUCE) { go(); return; }
      self.body.classList.add('is-leaving');
      setTimeout(go, 230);
    });
    actions.appendChild(next);
    this.body.appendChild(actions);
    next.focus({ preventScroll: true });
    this.toButton(next);
  };

  Widget.prototype.lmsResult = function (data) {
    var self = this;
    this.lmsDone = true;
    this.stopTimer();
    this.clearBody();
    this.eyebrow.textContent = '';
    var result = el('div', 'result');
    if (this.board) {
      // shown again from the platform's finished screen: a board without a picture has no finale to replay, so it
      // ends as if just finished (celebration, then the stamp)
      this.board.finish(!!this.lmsLive || (this.review && !this.board.motif));
    } else {
      var slot = this.resultSlot = el('div', 'mosaic-slot');
      slot.appendChild(this.mosaic);
      result.appendChild(slot);
    }
    if (data.mode === 'exam') {
      // the tiles show right and wrong as far as the review does (the platform may show only the right ones, or none)
      var shown = {};
      (data.review || []).forEach(function (r) { shown[r.id] = r.correct ? 'is-correct' : 'is-wrong'; });
      data.order.forEach(function (id) {
        if (shown[id]) self.tileOf[id].className = 'tile ' + shown[id];
        else if (!data.review_mode || data.review_mode === 'all') self.tileOf[id].className = 'tile is-wrong';
      });
    }
    if (data.grade === 100) this.mosaic.classList.add('is-complete');
    var score = el('p', 'score', fmt(this.lt.grade, data.grade));
    score.tabIndex = -1;
    if (!this.review) {
      result.appendChild(score);
      result.appendChild(el('p', 'explain', fmt(this.lt.first, data.first_correct, data.total)));
      if (data.mode === 'exam' && data.answered < data.total) result.appendChild(el('p', 'hint', this.lt.timeUp));
      this.savedNote = el('p', 'hint saved', this.origin || this.inline ? this.lt.sending : '');
      result.appendChild(this.savedNote);
    }
    var replay = this.replayBtn = this.replayButton();
    if (replay) {
      var actions = el('div', 'actions');
      actions.appendChild(replay);
      result.appendChild(actions);
    }
    this.body.appendChild(result);
    if (data.review && data.review.length) this.lmsReview(data.review);
    if (this.review) {
      // shown again on the platform's page after a click on "See the animation again": the finale plays at once
      if (replay) {
        var go = function () { if (!replay.disabled && replay.isConnected) replay.click(); };
        this.replayNow = go;
        if (this.board.busy) {
          var free = this.board.onEnd;
          this.board.onEnd = function () { if (free) free(); go(); };
        } else {
          setTimeout(go, 300);
        }
      } else if (this.board && !this.board.motif) {
        // no picture, no replay button: opened again, the end comes once more (celebration, the stamp anew)
        var board = this.board;
        this.replayNow = function () { board.replay(); };
      }
      return;
    }
    this.live.textContent = fmt(this.lt.grade, data.grade);
    score.focus({ preventScroll: true });
    if (this.origin && window.parent !== window && !this.sent) {
      this.sent = true;
      window.parent.postMessage({ type: 'qwissit:result', result: data.result, grade: data.grade }, this.origin);
    }
    if (this.inline && !this.sent) {
      this.sent = true;
      this.host.dispatchEvent(new CustomEvent('qwissit:result', { bubbles: true, detail: { result: data.result, grade: data.grade } }));
    }
  };

  /**
   * The platform says whether the round reached its pass mark. Passed: a stamp onto the finished picture at the end
   * of the finale (now, if it is over already; again after every replay).
   */
  Widget.prototype.lmsPassed = function (passed) {
    this.passed = !!passed;
    this.lmsStamp();
  };
  /** A message to the platform's page (only with a known origin) */
  Widget.prototype.lmsPost = function (message) {
    if (this.origin && window.parent !== window) window.parent.postMessage(message, this.origin);
  };

  /** Close button in the head (round over): the platform shows its finished screen */
  Widget.prototype.lmsCloser = function () {
    if (this.closeBtn || !this.head) return;
    var self = this, button = this.closeBtn = el('button', 'snd x', '\u00d7');
    button.type = 'button';
    button.setAttribute('aria-label', this.lt.close || 'Close');
    button.title = this.lt.close || 'Close';
    button.addEventListener('click', function () { self.lmsPost({ type: 'qwissit:close' }); });
    this.head.appendChild(button);
  };

  /** The platform closed the dialog with the finale: it stops at once (no sound goes on), the picture stays finished */
  Widget.prototype.lmsStop = function () {
    var board = this.board;
    soundHalt(true);
    if (!board) return;
    stopAll(board);
    board.gen++;
    board.busy = false;
    board.onEnd = null;
    if (board.complete && board.width) board.build(board.width);
    if (this.replayBtn) this.replayBtn.disabled = false;
  };
  Widget.prototype.lmsStamp = function () {
    var board = this.board;
    if (typeof this.passed !== 'boolean') return;
    if (!board) {
      // an exam: no picture, the stamp goes onto the small mosaic above the result
      var slot = this.resultSlot;
      if (!slot || !this.lmsDone || slot.querySelector('.stamp')) return;
      var node = el('div', 'stamp' + (this.passed ? '' : ' is-fail') + (REDUCE ? '' : ' is-new'),
        this.passed ? this.lt.stamp || 'Passed' : this.lt.stampFail || 'Not passed');
      node.setAttribute('aria-hidden', 'true');
      slot.appendChild(node);
      setTimeout(function () { soundPlay('thud'); }, REDUCE ? 0 : 260);
      return;
    }
    if (!board.complete || board.busy || !board.finaleDone || board.stampText) return;
    if (this.passed) board.stamp(this.lt.stamp || 'Passed', true, false);
    else board.stamp(this.lt.stampFail || 'Not passed', true, true);
  };

  /** Exam: every question with the picked and the right answers */
  Widget.prototype.lmsReview = function (review) {
    var self = this;
    var box = el('div', 'review');
    // a slider: one question at a time, with "previous"/"next", the numbers of all questions, arrow keys and swiping
    var items = [], dots = [], at = 0;
    var nav = el('div', 'review-nav');
    nav.appendChild(el('h4', 'review-h', this.lt.review));
    var count = el('span', 'review-count');
    var prev = el('button', 'btn ghost', '\u2039');
    var next = el('button', 'btn ghost', '\u203A');
    prev.type = next.type = 'button';
    prev.setAttribute('aria-label', this.lt.prevQ);
    next.setAttribute('aria-label', this.lt.nextQ);
    prev.title = this.lt.prevQ;
    next.title = this.lt.nextQ;
    var dotList = el('ul', 'review-dots');
    var go = function (to) {
      at = Math.max(0, Math.min(items.length - 1, to));
      items.forEach(function (item, k) {
        item.hidden = k !== at;
        dots[k].setAttribute('aria-current', k === at ? 'true' : 'false');
      });
      count.textContent = (at + 1) + ' / ' + items.length;
      prev.disabled = at === 0;
      next.disabled = at === items.length - 1;
    };
    prev.addEventListener('click', function () { go(at - 1); });
    next.addEventListener('click', function () { go(at + 1); });
    box.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowLeft') go(at - 1); else if (e.key === 'ArrowRight') go(at + 1);
    });
    var touchX = null, touchY = null;
    box.addEventListener('touchstart', function (e) { touchX = e.touches[0].clientX; touchY = e.touches[0].clientY; }, { passive: true });
    box.addEventListener('touchend', function (e) {
      if (touchX === null) return;
      var dx = e.changedTouches[0].clientX - touchX, dy = e.changedTouches[0].clientY - touchY;
      touchX = null;
      if (Math.abs(dx) > 50 && Math.abs(dx) > 2 * Math.abs(dy)) go(at + (dx < 0 ? 1 : -1));
    }, { passive: true });
    if (review.length > 1) {
      nav.appendChild(prev);
      nav.appendChild(count);
      nav.appendChild(next);
    }
    box.appendChild(nav);
    if (review.length > 1) box.appendChild(dotList);
    review.forEach(function (r, n) {
      var item = el('div', 'review-item' + (r.correct ? '' : ' is-wrong'));
      item.appendChild(rich(el('p', 'q'), (r.n || n + 1) + '. ' + r.q));
      if (r.img && r.img.url) {
        var img = el('img', 'qimg');
        img.src = viaProxy(r.img.url);
        img.alt = r.img.alt || '';
        item.appendChild(img);
      }
      var list = el('ul', 'answers');
      r.a.forEach(function (a, i) {
        var picked = r.chosen.indexOf(a.id) !== -1;
        var li = el('li');
        var row = el('div', 'answer' + (a.c ? (picked ? ' is-right' : ' is-missed') : picked ? ' is-miss' : ''));
        row.appendChild(el('span', 'letter', String.fromCharCode(65 + i)));
        row.appendChild(rich(el('span', 'atext'), a.t));
        if (picked) row.setAttribute('title', self.lt.yours);
        li.appendChild(row);
        list.appendChild(li);
      });
      item.appendChild(list);
      if (r.x) item.appendChild(rich(el('p', 'explain'), r.x));
      self.lmsReport(item, r.id);
      box.appendChild(item);
      items.push(item);
      var dot = el('button', 'review-dot' + (r.correct ? '' : ' is-wrong'), String(r.n || n + 1));
      dot.type = 'button';
      dot.addEventListener('click', function () { go(n); });
      var li = el('li');
      li.appendChild(dot);
      dotList.appendChild(li);
      dots.push(dot);
    });
    go(0);
    this.body.appendChild(box);
  };

  // ---- picture mosaic (OpenSpec add-mosaic-widget): the app's mosaic with its animations, finale and sounds ----
  // Geometry from MosaicArt.tsx, times and values from MosaicProgress.tsx (TileTip, TileFlip, WrongFlip) and
  // MosaicFinale.tsx (useFinale, Glyph); reference player: .claude/skills/qwissit-widget/mosaik-entwurf/fx.js.
  // Built with createElement(NS) and CSSOM only, the motif as inline SVG (a data: image would need img-src).

  var REDUCE = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  /** From this inner width of the widget the mosaic stands beside the question */
  var SIDE_FROM = 680;
  var PAPER = '#FFF8EC', INK = '#22305A', GOLD = '#E8B04B', APRICOT = '#E2683C', TONES = ['#34477C', '#2B3A6A'];
  var QUOTE_ALPHA = 0.3;
  var SCROLL_DELAY = 700;
  var FLIP_DELAY = 150, FLIP_DURATION = 1300, WRONG_FLIP = 900;
  var TIP_DURATION = 600, TIP_BACK = 350, TIP_ANGLE = 8, TIP_SHIFT = 0.094, TURN = 800, TURN_SCALE = 1.3;
  // the turned tile reaches at most this far over the board, and shrinks no further than this for it
  var TIP_OUT = 12, TIP_MIN_SCALE = 0.8;
  var SHAKE = 700, SHATTER_AT = 700, SHARD_DURATION = 900, LINES_AT = 1500, LINES = 1200, LINE_STEPS = 24;
  var COLOR_AT = LINES_AT + LINES + 150, COLOR = 1500, ASSEMBLE_SOUND_AT = 1840, DANCE_AT = 2450, DANCE = 1250, DANCE_STEP = 38;
  var WOBBLE = 900, WOBBLE_STEP = 45, SURPRISE_DELAY = 900, SHARD_COLS = 8, SHARD_ROWS = 6;
  /** Combining marks that belong to the letter before (as glyphs() in MosaicFinale.tsx) */
  var MARK = /[̀-ͯऀ-ःऺ-़ा-ॏ॑-ॗॢॣ‌‍︀-️]/;

  function paper(a) { return 'rgba(255,248,236,' + a + ')'; }

  // Easing like React Native's Easing, values piecewise linear like Animated.interpolate
  function bezier(x1, y1, x2, y2) {
    var at = function (a, b, s) { return 3 * (1 - s) * (1 - s) * s * a + 3 * (1 - s) * s * s * b + s * s * s; };
    return function (t) {
      if (t <= 0) return 0;
      if (t >= 1) return 1;
      var lo = 0, hi = 1, s = t;
      for (var i = 0; i < 28; i++) { s = (lo + hi) / 2; if (at(x1, x2, s) < t) lo = s; else hi = s; }
      return at(y1, y2, s);
    };
  }
  var EASE = { linear: function (t) { return t; }, cubic: function (t) { return t * t * t; }, quad: function (t) { return t * t; }, ease: bezier(0.42, 0, 1, 1) };
  function inOut(f) { return function (t) { return t < 0.5 ? f(t * 2) / 2 : 1 - f((1 - t) * 2) / 2; }; }
  function outE(f) { return function (t) { return 1 - f(1 - t); }; }
  function backE(s) { return function (t) { return t * t * ((s + 1) * t - s); }; }
  function lin(t, ins, outs) {
    if (t <= ins[0]) return outs[0];
    for (var k = 1; k < ins.length; k++) {
      if (t <= ins[k]) {
        var a = ins[k - 1], b = ins[k];
        return b === a ? outs[k] : outs[k - 1] + (outs[k] - outs[k - 1]) * (t - a) / (b - a);
      }
    }
    return outs[outs.length - 1];
  }
  function rnd(a, b) { return a + Math.random() * (b - a); }

  // One clock for everything that moves, shared by all widgets of the page; every tween and timer has an owner
  // (a board), so a new round or a new size stops exactly its own animations.
  var running = [], rafId = 0;
  function clockTick(now) {
    rafId = 0;
    running.slice().forEach(function (a) {
      if (running.indexOf(a) === -1) return;
      var p = (now - a.t0) / a.duration;
      if (p < 0) return;
      a.frame(a.easing(Math.min(1, p)));
      if (p >= 1) {
        running.splice(running.indexOf(a), 1);
        if (a.done) a.done();
      }
    });
    if (running.length) rafId = requestAnimationFrame(clockTick);
  }
  function tween(owner, o) {
    var a = { owner: owner, t0: performance.now() + (o.delay || 0), duration: o.duration, easing: o.easing || EASE.linear, frame: o.frame, done: o.done };
    a.frame(a.easing(0));
    running.push(a);
    if (!rafId) rafId = requestAnimationFrame(clockTick);
    return a;
  }
  function later(owner, ms, fn) { owner.timers.push(setTimeout(fn, ms)); }
  function stopAll(owner) {
    running = running.filter(function (a) { return a.owner !== owner; });
    owner.timers.forEach(clearTimeout);
    owner.timers = [];
  }

  // ---- sounds: the app's files, only after the learner switched them on (never by themselves) ----
  // HTML audio, not Web Audio: that would fetch the files and need CORS headers, which the live server does not
  // send for real files; two players per sound for quick repeats (the letters of the saying).
  var SOUND_KEY = 'qwissit_widget_sound';
  // the sounds of the first click (opening a tile) first: they are fetched in this order
  var SOUND_NAMES = ['open', 'turnover', 'correct', 'wrong', 'reveal', 'turn', 'rumble', 'shatter', 'assemble', 'plink1', 'plink2', 'plink3',
    'plink4', 'plink5', 'plink6', 'plink7', 'plink8', 'wobble', 'celebration'];
  // Sounds of the surprise after the finale (scene.sounds from finaleSurprise.ts): one player each, they never overlap themselves
  var SURPRISE_SOUND_NAMES = ['zoom', 'whoosh', 'arrive', 'drop', 'thud', 'lift', 'ufo', 'beam', 'pop', 'gulp', 'wings', 'zap',
    'clank', 'ignite', 'launch', 'bubble', 'wind', 'reel', 'flutter', 'boing', 'poof', 'boom', 'rattle', 'shine'];
  var AUDIO_ROOT = /widget\/v1\/$/.test(BASE) ? BASE.replace(/widget\/v1\/$/, '') + 'audio/' : '';
  // On by default; switched off once, it stays off in this browser
  var AUDIO_SAME = false;
  try { AUDIO_SAME = !!AUDIO_ROOT && new URL(AUDIO_ROOT, location.href).origin === location.origin; } catch (e) { /* old browser */ }
  var sound = { on: true, ready: false, failed: false, players: {}, switches: [], ctx: null, buffers: {}, unlocking: 0, pending: null };
  // The click that unlocks the sounds also wants one (opening a tile): not loaded yet, so it waits this long at most
  var SOUND_WAIT = 600;
  try { sound.on = localStorage.getItem(SOUND_KEY) !== '0'; } catch (e) { /* blocked storage */ }

  /**
   * Inside a click: get the sounds ready. Web Audio where it works (every sound is fetched once and decoded, then
   * starts without delay and overlaps itself – HTMLAudio started seconds late in Safari, above all behind a proxy);
   * if the files cannot be fetched (CORS or connect-src of the host page), HTMLAudio as before.
   */
  function soundUnlock() {
    if (sound.ctx && sound.ctx.state === 'suspended' && sound.ctx.resume) sound.ctx.resume();
    if (sound.ready || !sound.on || !AUDIO_ROOT) return;
    var AC = window.AudioContext || window.webkitAudioContext;
    // Only where the sounds come from the page's own origin (qwissit.com, the proxy of a learning platform): live,
    // nginx serves /audio/ without CORS headers, so on other sites fetch fails – and HTMLAudio players created after
    // that failure would miss the click that unlocks them on iOS.
    if (AC && window.fetch && window.Promise && AUDIO_SAME) {
      try {
        sound.ctx = new AC();
        if (sound.ctx.resume) sound.ctx.resume();
        sound.ready = true;
        soundFetch();
        return;
      } catch (e) { sound.ctx = null; }
    }
    if (typeof Audio !== 'function') return;
    sound.ready = true;
    soundPlayers(true);
  }
  /**
   * Learning platforms only, without a click in the player: it comes right after the learner clicked "Start round" on
   * the platform's page (in a sandboxed frame or as a page of its own), and the first tile opens with a sound. Browsers
   * that count that click for this page (Chrome, Safari) let the sounds start now; else they wait for the first click
   * in the player as before. (No such try in the widget on web pages: nobody clicked there yet.)
   */
  function soundTry() {
    if (sound.ready || sound.tried || !sound.on || !AUDIO_SAME) return;
    sound.tried = true;
    var AC = window.AudioContext || window.webkitAudioContext;
    if (!AC || !window.fetch || !window.Promise) return;
    var ctx;
    try { ctx = new AC(); } catch (e) { return; }
    sound.trying = true;
    var adopt = function () {
      if (sound.ready || ctx.state !== 'running') return false;
      sound.ctx = ctx;
      sound.ready = true;
      soundFetch();
      return true;
    };
    if (adopt()) return;
    // Safari reports "running" by statechange well before the promise of resume() settles
    if (ctx.addEventListener) ctx.addEventListener('statechange', adopt);
    if (ctx.resume) ctx.resume().then(adopt, function () { /* not allowed */ });
    // not allowed without a click here: give it up, the first click gets the sounds ready
    setTimeout(function () {
      sound.trying = false;
      if (sound.ctx !== ctx) { try { if (ctx.close) ctx.close(); } catch (e) { /* ignore */ } }
    }, 1000);
  }
  /** Web Audio: fetch and decode, four at a time (behind a proxy every file is a server call), finale sounds included */
  function soundFetch() {
    var names = SOUND_NAMES.concat(SURPRISE_SOUND_NAMES), next = 0, ctx = sound.ctx;
    var one = function () {
      if (sound.ctx !== ctx || next >= names.length) return;
      var name = names[next++];
      fetch(AUDIO_ROOT + 'widget-' + name + '.mp3').then(function (res) {
        if (!res.ok) return null;   // a missing file: this sound stays silent
        return res.arrayBuffer().then(function (data) {
          return new Promise(function (resolve) { ctx.decodeAudioData(data, resolve, function () { resolve(null); }); });
        });
      }).then(function (buffer) {
        if (buffer && sound.ctx === ctx) sound.buffers[name] = buffer;
        soundPending();
        one();
      }, function () {
        // not allowed to fetch here: the old way
        if (sound.ctx !== ctx) return;
        sound.ctx = null;
        sound.buffers = {};
        try { if (ctx.close) ctx.close(); } catch (e) { /* ignore */ }
        if (typeof Audio === 'function') soundPlayers(false); else soundFailed();
      });
    };
    for (var k = 0; k < 4; k++) one();
  }
  /** HTMLAudio players; unlock: inside a click (Safari on iOS plays only what a tap started) */
  function soundPlayers(unlock) {
    SOUND_NAMES.concat(SURPRISE_SOUND_NAMES).forEach(function (name) {
      sound.players[name] = (SOUND_NAMES.indexOf(name) === -1 ? [0] : [0, 1]).map(function () {
        var a = new Audio(AUDIO_ROOT + 'widget-' + name + '.mp3');
        a.preload = 'auto';
        a.addEventListener('error', soundFailed);
        if (!unlock) return a;
        a.muted = true;
        sound.unlocking++;
        var p = a.play();
        var reset = function () { a.pause(); a.currentTime = 0; a.muted = false; sound.unlocking--; soundPending(); };
        if (p && p.then) p.then(reset, function () { a.muted = false; sound.unlocking--; }); else reset();
        return a;
      });
    });
  }
  /** The host page blocks our audio (CSP media-src) or the files are missing: no switch any more */
  function soundFailed() {
    if (sound.failed) return;
    sound.failed = true;
    sound.on = false;
    sound.switches.forEach(function (b) { b.hidden = true; });
  }
  /**
   * The platform's page plays the sound (qwissit:host with sound): only while we cannot play it ourselves – no
   * sounds of our own yet, or our AudioContext still waits for a click in the player.
   */
  function soundByHost(name, volume) {
    if (!sound.hostPost || (sound.ready && (!sound.ctx || sound.ctx.state === 'running'))) return false;
    var root;
    try { root = new URL(AUDIO_ROOT, location.href).href; } catch (e) { return false; }
    sound.hostPost({ type: 'qwissit:sound', name: name, volume: volume, root: root });
    return true;
  }
  /** A sound asked for while the sounds were still getting ready: play it now if it is not too late */
  function soundPending() {
    var p = sound.pending;
    if (!p) return;
    if (Date.now() > p.until) { sound.pending = null; return; }
    if (soundByHost(p.name, p.volume)) { sound.pending = null; return; }
    var ctx = sound.ctx;
    if (!sound.ready || (ctx ? !sound.buffers[p.name] || ctx.state !== 'running' : sound.unlocking > 0)) {
      if (!sound.pendingTimer) sound.pendingTimer = setTimeout(function () { sound.pendingTimer = 0; soundPending(); }, 40);
      return;
    }
    sound.pending = null;
    soundPlay(p.name, p.volume, p.until);
  }
  /** volume: 0..1, default 1 (quieter for small moves like a tile turning to its question) */
  /** Stop every sound now and play none until released (the platform closed the dialog with the finale) */
  function soundHalt(on) {
    sound.halted = on;
    if (!on) return;
    sound.pending = null;
    try { if (sound.ctx && sound.ctx.suspend) sound.ctx.suspend(); } catch (e) { /* ignore */ }
    Object.keys(sound.players).forEach(function (name) {
      sound.players[name].forEach(function (a) { try { if (a && a.pause) a.pause(); } catch (e) { /* ignore */ } });
    });
  }

  function soundPlay(name, volume, until) {
    if (!sound.on || sound.failed || sound.halted) return;
    var vol = volume > 0 && volume < 1 ? volume : 1;
    var wait = function () {
      sound.pending = { name: name, volume: vol, until: until || Date.now() + SOUND_WAIT };
      soundPending();
    };
    if (soundByHost(name, vol)) return;
    // soundTry() is waiting for the browser to let the sounds start
    if (!sound.ready) { if (sound.trying && !until) wait(); return; }
    if (sound.ctx) {
      var buffer = sound.buffers[name], ctx = sound.ctx;
      // the first click: the file is still on its way
      if (!buffer) { if (!until) wait(); return; }
      // not unlocked yet: wait briefly (resume() is under way), never longer – it would play late at the next click
      if (ctx.state !== 'running') {
        if (ctx.resume) ctx.resume();
        if (!until || Date.now() <= until) wait();
        return;
      }
      try {
        var src = ctx.createBufferSource();
        src.buffer = buffer;
        if (vol < 1 && ctx.createGain) {
          var gain = ctx.createGain();
          gain.gain.value = vol;
          src.connect(gain);
          gain.connect(ctx.destination);
        } else {
          src.connect(ctx.destination);
        }
        src.start(0);
      } catch (e) { /* ignore */ }
      return;
    }
    var pair = sound.players[name];
    if (!pair) return;
    // the players are still being unlocked (muted, paused again right after): this one would be cut off
    if (sound.unlocking > 0) { if (!until || Date.now() <= until) wait(); return; }
    var a = pair[0].paused || pair[0].ended || !pair[1] ? pair[0] : pair[1];
    try {
      a.currentTime = 0;
      a.volume = vol;
      var p = a.play();
      if (p && p.catch) p.catch(function () { /* not allowed yet */ });
    } catch (e) { /* ignore */ }
  }

  // ---- finale: the app's code (finaleSurprise.ts, motifSketch.ts) as qwissit-finale.js, loaded only when needed ----
  var finale = { state: 0, waiting: [] };
  function loadFinale(done) {
    if (window.QwissitFinale) { done(window.QwissitFinale); return; }
    if (done) finale.waiting.push(done);
    if (finale.state) return;
    finale.state = 1;
    var s = document.createElement('script');
    s.async = true;
    s.src = BASE + 'qwissit-finale.js' + (FINALE_VERSION ? '?v=' + FINALE_VERSION : '');
    var flush = function (api) {
      var list = finale.waiting;
      finale.waiting = [];
      list.forEach(function (fn) { fn(api); });
    };
    s.onload = function () { finale.state = window.QwissitFinale ? 2 : 0; flush(window.QwissitFinale || null); };
    s.onerror = function () { finale.state = 0; flush(null); };
    (document.head || document.documentElement).appendChild(s);
  }

  /** Motif text → inline SVG node of this document: without scripts, handlers, foreign links or style attributes */
  function parseSvg(text) {
    if (!text || typeof DOMParser !== 'function') return null;
    try {
      var src = /^\s*<svg\b[^>]*\sxmlns=/.test(text) ? text : String(text).replace(/<svg\b/, '<svg xmlns="' + SVG_NS + '"');
      var doc = new DOMParser().parseFromString(src, 'image/svg+xml');
      var root = doc.documentElement;
      if (!root || root.localName !== 'svg' || root.namespaceURI !== SVG_NS || doc.getElementsByTagName('parsererror').length) return null;
      cleanSvg(root);
      return document.importNode(root, true);
    } catch (e) {
      return null;
    }
  }
  function cleanSvg(node) {
    Array.prototype.slice.call(node.attributes).forEach(function (at) {
      var name = at.name.toLowerCase();
      if (name.indexOf('on') === 0) node.removeAttribute(at.name);
      else if ((name === 'href' || name === 'xlink:href') && at.value.charAt(0) !== '#') node.removeAttribute(at.name);
      else if (name === 'style') {
        // a strict CSP refuses style attributes: as presentation attributes instead
        node.removeAttribute(at.name);
        at.value.split(';').forEach(function (decl) {
          var m = /^\s*([a-z-]+)\s*:\s*(.+?)\s*$/i.exec(decl);
          // only presentation: a "style" must not bring back what is removed above (on…, links)
          if (m && !/^(on|href$|xlink|style$)/i.test(m[1]) && !node.hasAttribute(m[1])) node.setAttribute(m[1], m[2]);
        });
      }
    });
    Array.prototype.slice.call(node.children || []).forEach(function (child) {
      if (/^(script|style|foreignobject|iframe|image)$/i.test(child.localName)) node.removeChild(child);
      else cleanSvg(child);
    });
  }

  /** Columns of a mosaic with n tiles (mosaicColumns in MosaicArt.tsx: nearly square tiles in a 4:3 picture) */
  function mosaicColumns(n) {
    var count = Math.max(1, n);
    var fallback = Math.min(count, Math.max(1, Math.round(Math.sqrt(count * 4 / 3))));
    var best = fallback;
    var bestEmpty = fallback * Math.ceil(count / fallback) - count;
    var bestSkew = Math.abs(Math.log((4 * Math.ceil(count / fallback)) / (3 * fallback)));
    for (var cols = 1; cols <= count; cols++) {
      var rows = Math.ceil(count / cols), aspect = (4 * rows) / (3 * cols);
      if (aspect > 1.25 || aspect < 1 / 1.25) continue;
      var empty = cols * rows - count, skew = Math.abs(Math.log(aspect));
      if (empty < bestEmpty || (empty === bestEmpty && best !== fallback && skew < bestSkew)) {
        best = cols; bestEmpty = empty; bestSkew = skew;
      }
    }
    return best;
  }
  /** Square tiles in the logo style (tileGeometry in MosaicArt.tsx): joint 0.8/9, corner radius 2/9 of a tile */
  function tileGeometry(n, width) {
    var cols = mosaicColumns(n), rows = Math.max(1, Math.ceil(n / cols));
    var u = width / (cols * 9 + (cols - 1) * 0.8);
    var gap = Math.max(1, Math.round(0.8 * u));
    var tile = Math.max(1, Math.floor((width - (cols - 1) * gap) / cols));
    var offset = Math.max(0, Math.floor((width - (cols * tile + (cols - 1) * gap)) / 2));
    return { cols: cols, rows: rows, gap: gap, tile: tile, offset: offset, r: Math.round(2 * u) };
  }
  /** Which tile each question uncovers: spread over the picture, the same for the same seed */
  function tileOrder(n, seed) {
    var o = [];
    for (var i = 0; i < n; i++) o.push(i);
    var x = (Math.abs(Math.round(seed)) % 2147483646) + 1;
    for (var k = n - 1; k > 0; k--) {
      x = x * 16807 % 2147483647;
      var j = x % (k + 1), t = o[k];
      o[k] = o[j]; o[j] = t;
    }
    return o;
  }
  /** Letters of a word that dance on their own (glyphs() in MosaicFinale.tsx: Hindi keeps its syllables) */
  function glyphs(word) {
    var out = [];
    (word.match(/[\s\S]/gu) || []).forEach(function (ch) {
      var last = out[out.length - 1];
      if (last !== undefined && (MARK.test(ch) || /[्‍]$/.test(last))) out[out.length - 1] = last + ch;
      else out.push(ch);
    });
    return out;
  }

  function Board(owner) {
    this.owner = owner;
    this.timers = [];
    this.busy = false;
    this.node = el('div', 'bd');
    this.node.setAttribute('role', 'img');
    this.gen = 0;
  }

  /** New round: n tiles, all covered; mosaic = {motif, quote, slot} or null (tiles without a picture) */
  Board.prototype.setup = function (mosaic, n, seed) {
    stopAll(this);
    this.gen++;
    this.busy = false;
    this.n = n;
    this.order = tileOrder(n, seed);
    this.states = [];
    for (var i = 0; i < n; i++) this.states.push('open');
    this.cur = -1;
    this.complete = false;
    this.mosaic = mosaic || null;
    this.motif = mosaic && mosaic.motif ? parseSvg(mosaic.motif) : null;
    this.quote = this.motif && mosaic.quote ? String(mosaic.quote).trim() : '';
  };

  /** Draw the board at this width (again after a resize: states, tipped tile and the finished picture stay) */
  Board.prototype.build = function (width) {
    stopAll(this);
    this.tipNode = null;
    var bd = this.node;
    while (bd.firstChild) bd.removeChild(bd.firstChild);
    bd.style.transform = '';
    var stamped = this.stampText;
    if (stamped) later(this, 0, function () { if (this.stampText === stamped) this.stamp(stamped, false, this.stampFail); }.bind(this));
    var pad = width < 200 ? 5 : 10;
    var g = this.g = tileGeometry(this.n, width - 2 * pad);
    this.iw = g.cols * g.tile + (g.cols - 1) * g.gap;
    this.ih = g.rows * g.tile + (g.rows - 1) * g.gap;
    this.x0 = pad + g.offset;
    this.y0 = pad;
    this.width = width;
    this.height = this.ih + 2 * pad;
    bd.style.width = width + 'px';
    bd.style.height = this.height + 'px';
    bd.style.borderRadius = Math.max(6, g.r + pad) + 'px';

    var pic = this.pic = el('div', 'pic');
    pic.style.left = this.x0 + 'px';
    pic.style.top = this.y0 + 'px';
    pic.style.width = this.iw + 'px';
    pic.style.height = this.ih + 'px';
    pic.style.borderRadius = g.r + 'px';   // as motifClip in the app
    this.motifNode = null;
    if (this.motif) {
      this.motifNode = this.motifCopy(this.iw, this.ih);
      this.motifNode.setAttribute('class', 'motif');
      pic.appendChild(this.motifNode);
    }
    this.sk = el('div', 'sk');
    this.stage = el('div', 'stage');
    pic.appendChild(this.sk);
    pic.appendChild(this.stage);
    this.qt = null;
    if (this.quote) pic.appendChild(this.quoteLayer());
    bd.appendChild(pic);
    this.cover = svg('svg', { 'class': 'cover', width: String(width), height: String(this.height), viewBox: '0 0 ' + width + ' ' + this.height, 'aria-hidden': 'true' }, bd);
    this.fx = el('div', 'fx');
    bd.appendChild(this.fx);
    this.drawCover();
    this.setupQuote(this.complete ? 1 : 0);
    if (this.cur >= 0 && !this.complete) this.tip(this.cur, this.states[this.cur], 'still');
  };

  Board.prototype.motifCopy = function (w, h) {
    var node = this.motif.cloneNode(true);
    node.setAttribute('width', String(w));
    node.setAttribute('height', String(h));
    if (!node.getAttribute('preserveAspectRatio')) node.setAttribute('preserveAspectRatio', 'xMidYMid slice');
    node.setAttribute('aria-hidden', 'true');
    return node;
  };

  Board.prototype.pos = function (i) {
    var g = this.g;
    return { x: this.x0 + (i % g.cols) * (g.tile + g.gap), y: this.y0 + Math.floor(i / g.cols) * (g.tile + g.gap) };
  };
  Board.prototype.tone = function (i) {
    return (this.owner.tones || TONES)[((i % this.g.cols) + Math.floor(i / this.g.cols)) % 2 ? 1 : 0];
  };

  /**
   * The cover: one mask with holes for the revealed tiles (revealed neighbours grow together, no seams), covered
   * tiles in two tones of blue, wrong ones apricot with stripes and a ring (never only the colour). Without a
   * motif a revealed tile turns green instead of showing a piece of the picture.
   */
  Board.prototype.drawCover = function () {
    var c = this.cover, self = this;
    while (c.firstChild) c.removeChild(c.firstChild);
    if (this.complete && this.motif) return;
    var g = this.g, t = g.tile, gp = g.gap, R = g.r, n = this.n, id = 'qwm' + (++svgCount);
    var done = function (i) { return i >= 0 && i < n && self.states[i] === 'done'; };
    var defs = svg('defs', {}, c);
    var stripes = svg('pattern', { id: id + 'w', width: '6', height: '6', patternUnits: 'userSpaceOnUse', patternTransform: 'rotate(45)' }, defs);
    svg('rect', { width: '2', height: '6', fill: 'rgba(255,255,255,.18)' }, stripes);
    var mask = svg('mask', { id: id }, defs);
    svg('rect', { width: String(this.width), height: String(this.height), fill: '#fff' }, mask);
    var holes = svg('g', { fill: '#000' }, mask);
    var base = svg('rect', { x: String(this.x0), y: String(this.y0), width: String(this.iw), height: String(this.ih), rx: String(R) }, c);
    base.style.setProperty('fill', 'var(--qw-mosaic)');
    if (this.motif) base.setAttribute('mask', 'url(#' + id + ')');
    var rect = function (p, fill, parent) {
      return svg('rect', { x: String(p.x), y: String(p.y), width: String(t), height: String(t), rx: String(R), fill: fill }, parent || c);
    };
    for (var i = 0; i < n; i++) {
      var p = this.pos(i), s = this.states[i];
      if (s === 'done' && this.motif) {
        rect(p, '#000', holes);
        var right = (i % g.cols) < g.cols - 1 && done(i + 1), down = done(i + g.cols);
        if (right) svg('rect', { x: String(p.x + t - R), y: String(p.y), width: String(gp + 2 * R), height: String(t) }, holes);
        if (down) svg('rect', { x: String(p.x), y: String(p.y + t - R), width: String(t), height: String(gp + 2 * R) }, holes);
        if (right && down && done(i + g.cols + 1)) svg('rect', { x: String(p.x + t - R), y: String(p.y + t - R), width: String(gp + 2 * R), height: String(gp + 2 * R) }, holes);
      } else if (s === 'done') {
        rect(p, '').style.setProperty('fill', 'var(--qw-ok)');
      } else if (s === 'wrong') {
        this.wrongFace(c, p.x, p.y, id + 'w');
      } else {
        rect(p, this.tone(i));
      }
      if (REDUCE && i === this.cur && !this.complete) {
        svg('rect', { x: String(p.x - 1.5), y: String(p.y - 1.5), width: String(t + 3), height: String(t + 3), rx: String(R + 1.5), fill: 'none', 'stroke-width': '2.5' }, c)
          .style.setProperty('stroke', 'var(--qw-accent)');
      }
    }
  };

  /** Apricot tile with stripes and a white ring */
  Board.prototype.wrongFace = function (parent, x, y, stripes) {
    var t = this.g.tile, R = this.g.r, sw = Math.max(1, Math.min(2, t * 0.05));
    svg('rect', { x: String(x), y: String(y), width: String(t), height: String(t), rx: String(R), fill: APRICOT }, parent);
    svg('rect', { x: String(x), y: String(y), width: String(t), height: String(t), rx: String(R), fill: 'url(#' + stripes + ')' }, parent);
    svg('circle', { cx: String(x + t / 2), cy: String(y + t / 2), r: String(t * 0.28 - sw / 2), fill: 'none', stroke: 'rgba(255,255,255,.7)', 'stroke-width': String(sw) }, parent);
  };

  /** Face of a covered or wrong tile on its own (for tipping and flipping) */
  Board.prototype.face = function (state, i) {
    var t = this.g.tile, R = this.g.r, id = 'qwf' + (++svgCount);
    var root = svg('svg', { width: String(t), height: String(t), 'class': 'face' });
    if (state === 'wrong') {
      var stripes = svg('pattern', { id: id, width: '6', height: '6', patternUnits: 'userSpaceOnUse', patternTransform: 'rotate(45)' }, svg('defs', {}, root));
      svg('rect', { width: '2', height: '6', fill: 'rgba(255,255,255,.18)' }, stripes);
      this.wrongFace(root, 0, 0, id);
    } else {
      svg('rect', { width: String(t), height: String(t), rx: String(R), fill: this.tone(i) }, root);
    }
    return root;
  };

  function box(cls, x, y, w, h) {
    var node = el('div', 'ab' + (cls ? ' ' + cls : ''));
    node.style.left = x + 'px';
    node.style.top = y + 'px';
    node.style.width = w + 'px';
    node.style.height = h + 'px';
    return node;
  }

  /**
   * Show the current question's tile: it tips away, then turns over and shows the question in small on its back
   * (or lies turned already). info = {no, text}: number and text of the question for the back.
   * Returns how long that takes in ms (0 without motion).
   */
  Board.prototype.show = function (i, info) {
    this.removeTip();
    this.cur = i;
    this.info = info || null;
    this.drawCover();
    if (i >= 0) this.tip(i, this.states[i], 'in');
    return i >= 0 && !REDUCE ? TIP_DURATION + TURN : 0;
  };

  Board.prototype.removeTip = function () {
    if (this.tipNode && this.tipNode.parentNode) this.tipNode.parentNode.removeChild(this.tipNode);
    this.tipNode = null;
  };

  /** Back of the active tile: the question in small (number, first words, four answer fields) on paper */
  Board.prototype.miniFace = function () {
    var t = this.g.tile, info = this.info || {}, node = el('div', 'tface mini');
    node.style.borderRadius = this.g.r + 'px';
    // grows with the tile (a board of one or four tiles shows a big card), up to 28 px
    node.style.fontSize = Math.min(28, Math.max(6, Math.round(t * 0.08))) + 'px';
    if (info.no) node.appendChild(el('b', null, String(info.no)));
    var text = String(info.text || '').replace(/[`*]/g, '').replace(/\s+/g, ' ').trim();
    if (text && t >= 48) node.appendChild(el('span', null, text));
    else { node.appendChild(el('i')); node.appendChild(el('i')); }
    var fields = el('u');
    for (var k = 0; k < 4; k++) fields.appendChild(el('s'));
    node.appendChild(fields);
    return node;
  };

  /**
   * The active tile tips away to the right like the fourth tile of the app icon (about 8°, a little to the right and
   * down) and leaves its slot empty, then turns over, grows a little and shows the question in small (miniFace).
   * A golden frame marks it. Before the flip it turns back, shrinks and tips back (from TileTip in MosaicProgress.tsx).
   * mode: 'in' tips and turns now, 'still' lies turned already, 'back' goes back into its slot (then calls done).
   */
  Board.prototype.tip = function (i, state, mode, done) {
    // less motion: no tipping at all (as in the app), a ring marks the current tile
    if (REDUCE) { if (done) done(); return; }
    var p = this.pos(i), t = this.g.tile, R = this.g.r;
    var wrap = el('div');
    var slot = box('', p.x - 0.5, p.y - 0.5, t + 1, t + 1);
    slot.style.borderRadius = (R + 0.5) + 'px';
    slot.style.background = 'var(--qw-mosaic)';
    var tile = box('tipped', p.x, p.y, t, t);
    var front = el('div', 'tface');
    front.style.borderRadius = R + 'px';
    front.appendChild(this.face(state, i));
    var back = this.miniFace();
    tile.appendChild(front);
    tile.appendChild(back);
    wrap.appendChild(slot);
    wrap.appendChild(tile);
    this.fx.appendChild(wrap);
    // Big tiles (rounds with few questions): shift and growth go with the tile, so the turned tile would reach far
    // over the board into the question. It stays within TIP_OUT px around the board: smaller, shifted back inwards.
    var cs = Math.cos(TIP_ANGLE * Math.PI / 180) + Math.sin(TIP_ANGLE * Math.PI / 180);
    var k = Math.max(TIP_MIN_SCALE, Math.min(TURN_SCALE, (this.width + 2 * TIP_OUT) / (t * cs), (this.height + 2 * TIP_OUT) / (t * cs)));
    var half = t * k * cs / 2;
    var inside = function (c, size) {
      var lo = half - TIP_OUT, hi = size + TIP_OUT - half;
      return lo > hi ? size / 2 : Math.min(hi, Math.max(lo, c));
    };
    var dx = inside(p.x + t / 2 + t * TIP_SHIFT, this.width) - (p.x + t / 2);
    var dy = inside(p.y + t / 2 + t * TIP_SHIFT, this.height) - (p.y + t / 2);
    // v: tipped (0..1), w: turned (0..1), z: grown (0..1); the faces swap at 90° as in flip()
    var set = function (v, w, z) {
      tile.style.transform = 'translate(' + (dx * v) + 'px,' + (dy * v) + 'px) rotate(' + (TIP_ANGLE * v) + 'deg) scale(' + (1 + (k - 1) * z) + ')';
      front.style.opacity = w < 0.5 ? 1 : 0;
      back.style.opacity = w < 0.5 ? 0 : 1;
      front.style.transform = 'perspective(500px) rotateY(' + (180 * w) + 'deg)';
      back.style.transform = 'perspective(500px) rotateY(' + (180 * w - 180) + 'deg)';
    };
    if (mode === 'back') {
      // tips back and shrinks to the slot, the question side stays up for the flip
      tween(this, { duration: TIP_BACK, easing: inOut(EASE.quad), frame: function (v) { set(1 - v, 1, 1 - v); },
        done: function () { if (wrap.parentNode) wrap.parentNode.removeChild(wrap); if (done) done(); } });
      return;
    }
    this.tipNode = wrap;
    if (mode === 'still') { set(1, 1, 1); return; }
    var self = this;
    // the tile tips out of its slot to show its question: the sound starts with the move
    soundPlay('open');
    tween(this, { duration: TIP_DURATION, easing: outE(backE(1.6)), frame: function (v) { set(v, 0, 0); },
      done: function () {
        // tipped out, the tile turns over to its question side: the second sound, once the turn is under way
        later(self, TURN * 0.2, function () { soundPlay('turnover'); });
        tween(self, { duration: TURN, easing: inOut(EASE.cubic), frame: function (w) { set(1, w, w); } });
      } });
  };

  /**
   * After an answer: the tipped tile goes back into its slot, then it turns over. The cover underneath shows the new
   * state already, the overlay hides it until the flip is done.
   */
  Board.prototype.play = function (i, from, ok) {
    var self = this;
    this.removeTip();
    this.cur = -1;
    this.drawCover();
    if (REDUCE) return;
    // the flip starts from the question side (taken now: the next question may set new info meanwhile)
    var mini = this.info ? this.miniFace() : null;
    this.tip(i, from, 'back', function () { self.flip(i, from, ok, mini); });
  };

  /** Right: the tile lifts, turns away, a golden glint turns in, sparks fly (TileFlip). Wrong: it turns over once (WrongFlip). */
  Board.prototype.flip = function (i, from, ok, mini) {
    var p = this.pos(i), t = this.g.tile, wrap = el('div');
    var shadow = box('', p.x, p.y, t, t);
    shadow.style.borderRadius = '6px';
    shadow.style.background = 'rgba(0,0,0,.9)';
    var front = box('', p.x, p.y, t, t);
    front.appendChild(mini || this.face(from, i));
    var back = box('', p.x, p.y, t, t);
    if (ok) {
      back.style.borderRadius = '4px';
      // the accent colour of the platform (the gold of Qwissit by default)
      back.style.border = '2px solid var(--qw-accent, ' + GOLD + ')';
      back.style.background = 'color-mix(in srgb, var(--qw-accent, ' + GOLD + ') 28%, transparent)';
    } else {
      back.appendChild(this.face('wrong', i));
    }
    var sparks = [], dots = [];
    if (ok) {
      for (var k = 0; k < 10; k++) {
        var a = (k / 10) * Math.PI * 2 + Math.random() * 0.5, d = t * (0.9 + Math.random() * 0.8), size = 3 + Math.random() * 3;
        sparks.push({ dx: Math.cos(a) * d, dy: Math.sin(a) * d });
        var dot = box('', p.x + t / 2 - size / 2, p.y + t / 2 - size / 2, size, size);
        dot.style.borderRadius = '50%';
        dot.style.background = 'var(--qw-accent, ' + GOLD + ')';
        dots.push(dot);
      }
      wrap.appendChild(shadow);
    }
    wrap.appendChild(front);
    wrap.appendChild(back);
    dots.forEach(function (dot) { wrap.appendChild(dot); });
    this.fx.appendChild(wrap);
    tween(this, {
      delay: 0, duration: ok ? FLIP_DURATION : WRONG_FLIP, easing: inOut(EASE.cubic),
      done: function () { if (wrap.parentNode) wrap.parentNode.removeChild(wrap); },
      frame: function (v) {
        var L = ok ? [0, 0.15, 0.8, 1] : [0, 0.2, 0.8, 1];
        var lift = lin(v, L, ok ? [1, 1.22, 1.12, 1] : [1, 1.18, 1.1, 1]);
        var ft = lin(v, [0, L[1], 0.5, 1], [0, 0, 90, 90]), bt = lin(v, [0, 0.5, 0.8, 1], [-90, -90, 0, 0]);
        front.style.opacity = v < 0.5 ? 1 : 0;
        front.style.transform = 'perspective(500px) scale(' + lift + ') rotateY(' + ft + 'deg)';
        back.style.opacity = ok ? lin(v, [0, 0.499, 0.5, 0.8, 1], [0, 0, 1, 1, 0]) : (v < 0.5 ? 0 : 1);
        back.style.transform = 'perspective(500px) scale(' + lift + ') rotateY(' + bt + 'deg)';
        if (ok) {
          shadow.style.opacity = lin(v, [0, 0.15, 0.4, 0.5, 1], [0, 0.55, 0.35, 0, 0]);
          shadow.style.transform = 'translateY(6px) scale(' + lift + ')';
          var sp = lin(v, [0, 0.45, 1], [0, 0, 1]), so = lin(v, [0, 0.45, 0.55, 1], [0, 0, 1, 0]);
          dots.forEach(function (dot, k) {
            dot.style.opacity = so;
            dot.style.transform = 'translate(' + sparks[k].dx * sp + 'px,' + sparks[k].dy * sp + 'px) scale(' + lin(sp, [0, 0.3, 1], [0.4, 1.2, 0.2]) + ')';
          });
        }
      }
    });
    if (ok) later(this, FLIP_DURATION * 0.42, function () { soundPlay('reveal'); });
    else later(this, WRONG_FLIP * 0.45, function () { soundPlay('turn'); });
  };

  /** Web pages: an answer turns its tile (tipping back, flipping after FLIP_DELAY as in the app, without the sheet) */
  Board.prototype.answer = function (i, ok) {
    var self = this, from = this.states[i];
    this.states[i] = ok ? 'done' : 'wrong';
    if (REDUCE) { this.removeTip(); this.cur = -1; this.drawCover(); return; }
    // the tile stays tipped for a moment, then tips back and turns over
    later(this, FLIP_DELAY, function () { self.play(i, from, ok); });
  };

  /** The saying in the picture: a faint outline while playing, dark on a light band at the end */
  Board.prototype.quoteLayer = function () {
    var text = this.quote, iw = this.iw;
    var fs = iw * Math.min(0.105, 0.6 / Math.sqrt(text.length)), sw = Math.max(1, fs * 0.028);
    var qt = this.qt = el('div', 'qt');
    qt.style.fontSize = fs + 'px';
    var band = el('div', 'band');
    var qi = el('div', 'qi');
    qi.style.columnGap = fs * 0.28 + 'px';
    qi.style.rowGap = fs * 0.02 + 'px';
    var ring = [[2, 0], [-2, 0], [0, 2], [0, -2], [1.5, 1.5], [-1.5, 1.5], [1.5, -1.5], [-1.5, -1.5]]
      .map(function (o) { return o[0] + 'px ' + o[1] + 'px 0 ' + PAPER; }).join(',');
    var letters = [];
    text.split(/\s+/).forEach(function (word) {
      if (!word) return;
      var wd = el('span', 'wd');
      glyphs(word).forEach(function (ch) {
        var gl = el('span', 'gl');
        var o = el('span', 'o', ch);
        o.style.color = paper(QUOTE_ALPHA * 0.08);
        o.style.setProperty('-webkit-text-stroke', sw + 'px ' + paper(QUOTE_ALPHA));
        var s = el('span', 's', ch);
        s.style.color = INK;
        s.style.textShadow = '0 0 1px ' + PAPER + ',' + ring + ',0 0 14px ' + paper(0.55);
        gl.appendChild(o);
        gl.appendChild(s);
        wd.appendChild(gl);
        letters.push(gl);
      });
      qi.appendChild(wd);
    });
    qt.appendChild(band);
    qt.appendChild(qi);
    this.Q = { letters: letters, offs: [], band: band, qi: qi, fs: fs };
    return qt;
  };

  Board.prototype.setupQuote = function (solid) {
    var Q = this.Q;
    if (!this.qt || !Q) return;
    var h = Q.qi.offsetHeight + Q.fs * 0.55;
    Q.band.style.height = h + 'px';
    Q.band.style.marginTop = -h / 2 + 'px';
    Q.offs = Q.letters.map(function () { return { x: 0, y: 0, r: 0, s: 1, land: 0 }; });
    this.setSolid(solid);
    for (var i = 0; i < Q.letters.length; i++) this.setGlyph(i, solid ? 3 : 0);
  };

  Board.prototype.setSolid = function (v) {
    var Q = this.Q;
    if (!this.qt || !Q) return;
    Q.band.style.opacity = v;
    Q.band.style.transform = 'scaleX(' + v + ')';
    Q.letters.forEach(function (l) { l.firstChild.style.opacity = 1 - v; l.lastChild.style.opacity = v; });
  };

  /** One letter: 0 → 1 flies off, 1 → 2 dances back, 2 → 3 wobbles (Glyph in MosaicFinale.tsx) */
  Board.prototype.setGlyph = function (i, t) {
    var Q = this.Q, o = Q.offs[i], fs = Q.fs, A = [0, 1, 1.35, 1.6, 1.8, 2, 3], W = [0, 2, 2.25, 2.55, 2.8, 3];
    var x = lin(t, A, [0, o.x, o.x * 0.45, o.x * 0.15, 0, 0, 0]);
    var y = lin(t, [0, 1, 1.35, 1.6, 1.8, 2, 2.25, 2.55, 2.8, 3], [0, o.y, o.y * 0.45 - 40, -18, -10, 0, -0.2 * fs, 0.08 * fs, -0.03 * fs, 0]);
    var r = lin(t, A, [0, o.r, o.r * 0.3, -o.r * 0.12, o.land, 0, 0]);
    var s = lin(t, A, [1, o.s, 1.2, 0.9, 1.08, 1, 1]);
    var sx = lin(t, W, [1, 1, 1.12, 0.94, 1.02, 1]), sy = lin(t, W, [1, 1, 0.9, 1.08, 0.98, 1]), k = lin(t, W, [0, 0, -8, 6, -2, 0]);
    Q.letters[i].style.transform = 'translate(' + x + 'px,' + y + 'px) rotate(' + r + 'deg) scale(' + s + ') scaleX(' + sx + ') scaleY(' + sy + ') skewX(' + k + 'deg)';
  };

  /**
   * End of the round. live: the learner just uncovered the last tile → the finale (code loaded now); otherwise
   * (page opened again later) the finished picture with the saying. Without the finale file: picture and saying only.
   */
  Board.prototype.finish = function (live, onEnd) {
    var self = this, gen = this.gen;
    this.removeTip();
    this.cur = -1;
    var all = this.states.every(function (s) { return s === 'done'; });
    if (!all) { this.drawCover(); if (onEnd) onEnd(); return; }
    this.complete = true;
    this.drawCover();
    if (!this.motif || !live) {
      this.setupQuote(1);
      // a round just finished without a picture (own sets of a platform): no finale to play, but its end comes –
      // the stamp "Passed"/"Not passed" and the platform's finished screen wait for it
      if (live) { soundPlay('celebration'); this.idle(onEnd); return; }
      if (onEnd) onEnd();
      return;
    }
    this.setupQuote(0);
    this.busy = true;
    var plain = function () {
      tween(self, { duration: 600, frame: function (v) { self.setSolid(v); } });
      soundPlay('celebration');
      for (var i = 0; self.Q && i < self.Q.letters.length; i++) self.setGlyph(i, 3);
      self.idle(onEnd);
    };
    if (REDUCE) { plain(); return; }
    loadFinale(function (F) {
      if (gen !== self.gen) return;
      if (!F) { plain(); return; }
      try {
        self.runFinale(F, onEnd);
      } catch (e) {
        plain();
      }
    });
  };

  /** The finale once more, from the finished picture (replayButton) */
  Board.prototype.replay = function (onEnd) {
    if (this.busy || !this.complete) return;
    // the stamp comes again at the end of the finale
    this.stampText = '';
    this.finaleDone = false;
    this.build(this.width);
    this.finish(true, onEnd);
  };

  /** The stamp onto the board; animate: pressed on now (with a thud), else just there (after a resize) */
  Board.prototype.stamp = function (text, animate, fail) {
    if (this.stampNode && this.stampNode.parentNode) this.stampNode.parentNode.removeChild(this.stampNode);
    var node = this.stampNode = el('div', 'stamp' + (fail ? ' is-fail' : '') + (animate && !REDUCE ? ' is-new' : ''), text);
    node.setAttribute('aria-hidden', 'true');
    // a tenth of the board, smaller for long words ("Nicht bestanden") so the stamp stays on the picture
    var w = this.width || 300;
    node.style.fontSize = Math.max(14, Math.round(Math.min(w * 0.1, w * 0.8 / (Math.max(1, text.length) * 0.78 + 1.2)))) + 'px';
    this.stampText = text;
    this.stampFail = !!fail;
    this.node.appendChild(node);
    if (animate) later(this, REDUCE ? 0 : 260, function () { soundPlay('thud'); });
  };

  Board.prototype.idle = function (onEnd) {
    this.busy = false;
    this.finaleDone = true;
    if (this.afterFinale) this.afterFinale();
    if (onEnd) onEnd();
    // someone waiting for the end of a finale that ran already (replayButton)
    if (this.onEnd) { var end = this.onEnd; this.onEnd = null; end(); }
    if (this.onIdle) this.onIdle();
  };

  /** The finale of a finished mosaic (useFinale in MosaicFinale.tsx) */
  Board.prototype.runFinale = function (F, onEnd) {
    var self = this, bd = this.node, motif = this.motifNode, sk = this.sk, Q = this.Q || { letters: [], offs: [] };
    var xml = this.mosaic.motif;
    var split = F.splitHero(xml);
    var scene = split ? F.buildScene(split, F.slotCombo(this.mosaic.slot != null ? this.mosaic.slot : 0)) : null;
    var sketch = F.motifSketch(xml, 'rgba(255,248,236,0.85)');
    var n = Q.letters.length, W = this.iw, H = this.ih;
    var at = function (ms, fn) { later(self, ms, fn); };
    // 1) Shake, growing stronger
    at(0, function () {
      var fr = { x: [], y: [], r: [] }, ins = [];
      for (var k = 0; k <= 14; k++) {
        var f = k / 14, a = k === 14 ? 0 : f * 7;
        ins.push(f); fr.x.push(rnd(-a, a)); fr.y.push(rnd(-a, a)); fr.r.push(k === 14 ? 0 : rnd(-f, f) * 1.4);
      }
      soundPlay('rumble');
      tween(self, { duration: SHAKE,
        frame: function (v) { bd.style.transform = 'translate(' + lin(v, ins, fr.x) + 'px,' + lin(v, ins, fr.y) + 'px) rotate(' + lin(v, ins, fr.r) + 'deg)'; },
        done: function () { bd.style.transform = ''; } });
    });
    // 2) Shards fly off and vanish; the letters fly off with them
    Q.offs = Q.letters.map(function () { return { x: rnd(-W * 0.45, W * 0.45), y: rnd(-H * 0.45, H * 0.45), r: rnd(-160, 160), s: rnd(0.5, 1.4), land: rnd(-12, 12) }; });
    at(SHATTER_AT, function () {
      soundPlay('shatter');
      var sw = W / SHARD_COLS, sh = H / SHARD_ROWS;
      for (var row = 0; row < SHARD_ROWS; row++) {
        for (var col = 0; col < SHARD_COLS; col++) {
          (function (row, col) {
            var cx = (col + 0.5) * sw - W / 2, cy = (row + 0.5) * sh - H / 2, dist = rnd(0.5, 1.1);
            var s = { x: cx * dist + rnd(-24, 24), y: cy * dist + rnd(-24, 24), r: rnd(-60, 60), s: rnd(0.55, 0.85) };
            var shard = box('shard', self.x0 + col * sw, self.y0 + row * sh, sw + 0.6, sh + 0.6);
            var piece = self.motifCopy(W, H);
            piece.style.left = -col * sw + 'px';
            piece.style.top = -row * sh + 'px';
            shard.appendChild(piece);
            self.fx.appendChild(shard);
            tween(self, {
              delay: rnd(0, 90), duration: SHARD_DURATION, easing: bezier(0.2, 0.7, 0.3, 1),
              done: function () { if (shard.parentNode) shard.parentNode.removeChild(shard); },
              frame: function (v) {
                shard.style.opacity = lin(v, [0, 0.35, 1], [1, 0.85, 0]);
                shard.style.transform = 'translate(' + s.x * v + 'px,' + s.y * v + 'px) rotate(' + s.r * v + 'deg) scale(' + (1 + (s.s - 1) * v) + ')';
              }
            });
          })(row, col);
        }
      }
      motif.style.opacity = 0;
      Q.letters.forEach(function (_, i) {
        tween(self, { duration: 620, easing: bezier(0.2, 0.8, 0.3, 1), frame: function (v) { self.setGlyph(i, v); } });
      });
    });
    // 3) After a moment of empty picture all outlines draw in at once, then the colours fade in
    var ease = inOut(EASE.ease);
    var draw = function (p) {
      var node = parseSvg(sketch(p));
      while (sk.firstChild) sk.removeChild(sk.firstChild);
      if (node) sk.appendChild(node);
    };
    at(LINES_AT, function () { sk.style.opacity = 1; draw(0); });
    for (var k = 1; k <= LINE_STEPS; k++) {
      (function (k) { at(LINES_AT + (k * LINES) / LINE_STEPS, function () { draw(ease(k / LINE_STEPS)); }); })(k);
    }
    at(COLOR_AT, function () {
      tween(self, { duration: COLOR, easing: ease, frame: function (v) { motif.style.opacity = v; } });
      tween(self, { delay: COLOR * 0.55, duration: COLOR * 0.6, easing: ease, frame: function (v) { sk.style.opacity = 1 - v; } });
    });
    at(COLOR_AT + COLOR * 1.2, function () { while (sk.firstChild) sk.removeChild(sk.firstChild); });
    at(ASSEMBLE_SOUND_AT, function () { soundPlay('assemble'); });
    // 4) Letters dance to their places and turn dark on the band
    at(DANCE_AT, function () {
      tween(self, { duration: 900, easing: outE(EASE.quad), frame: function (v) { self.setSolid(v); } });
      Q.letters.forEach(function (_, i) {
        tween(self, { delay: i * DANCE_STEP, duration: DANCE, easing: bezier(0.35, 0, 0.25, 1), frame: function (v) { self.setGlyph(i, 1 + v); } });
        later(self, i * DANCE_STEP + DANCE * 0.97, function () { soundPlay('plink' + ((i % 8) + 1)); });
      });
    });
    // 5) One more wobble running through the saying
    var wobbleAt = DANCE_AT + n * DANCE_STEP + DANCE + 200;
    at(wobbleAt, function () {
      soundPlay('wobble');
      later(self, 500, function () { soundPlay('celebration'); });
      Q.letters.forEach(function (_, i) {
        tween(self, { delay: i * WOBBLE_STEP, duration: WOBBLE, easing: inOut(EASE.ease), frame: function (v) { self.setGlyph(i, 2 + v); } });
      });
    });
    // 6) Surprise with the main figure of the motif
    var sAt = wobbleAt + n * WOBBLE_STEP + WOBBLE + SURPRISE_DELAY;
    if (scene) at(sAt, function () { self.runSurprise(F, split, scene, onEnd); });
    else at(sAt - SURPRISE_DELAY + 600, function () { self.idle(onEnd); });
  };

  /** Main figure drives off and back, gets caught and returns (scene data from finaleSurprise.ts) */
  Board.prototype.runSurprise = function (F, split, scene, onEnd) {
    var self = this, motif = this.motifNode, qt = this.qt, stage = this.stage;
    var lay = function (z) {
      return scene.layers.filter(function (l) { return l.z === z; }).map(function (l) { return '<g data-k="' + l.key + '">' + l.svg + '</g>'; }).join('');
    };
    var node = parseSvg(split.head + split.back + lay('behind') + lay('hero') + split.front + lay('front') + '</svg>');
    if (!node) { this.idle(onEnd); return; }
    node.setAttribute('width', String(this.iw));
    node.setAttribute('height', String(this.ih));
    while (stage.firstChild) stage.removeChild(stage.firstChild);
    stage.appendChild(node);
    motif.style.opacity = 0;
    var gs = scene.layers.map(function (l) {
      var times = l.times || l.frames.map(function (_, i) { return i * scene.step; });
      return { l: l, g: node.querySelector('g[data-k="' + l.key + '"]'), times: times };
    });
    var o0 = scene.quoteOut[0], o1 = scene.quoteOut[1], i0 = scene.quoteIn[0], i1 = scene.quoteIn[1];
    var keys = ['x', 'y', 'r', 'sx', 'sy', 'o'];
    (scene.sounds || []).forEach(function (cue) { later(self, cue[0], function () { soundPlay(cue[1]); }); });
    tween(this, {
      duration: scene.duration,
      frame: function (v) {
        var ms = v * scene.duration;
        if (qt) qt.style.opacity = lin(ms, [0, o0, o1, i0, i1, scene.duration], [1, 1, 0, 0, 1, 1]);
        gs.forEach(function (it) {
          if (!it.g) return;
          var l = it.l, times = it.times, k = 0;
          while (k < times.length - 1 && times[k + 1] <= ms) k++;
          var a = l.frames[k], b = l.frames[Math.min(k + 1, l.frames.length - 1)];
          var next = times[k + 1] != null ? times[k + 1] : times[k];
          var span = next - times[k], f = span > 0 ? Math.min(1, (ms - times[k]) / span) : 0;
          var m = {};
          keys.forEach(function (key) { m[key] = a[key] + (b[key] - a[key]) * f; });
          it.g.setAttribute('transform', F.frameTransform(m, l.origin));
          it.g.setAttribute('opacity', String(m.o));
        });
      },
      done: function () {
        while (stage.firstChild) stage.removeChild(stage.firstChild);
        motif.style.opacity = 1;
        if (qt) qt.style.opacity = 1;
        self.idle(onEnd);
      }
    });
  };

  // ---- public API -----------------------------------------------------------------

  function scan() {
    var hosts = document.querySelectorAll('[data-qwissit-widget]');
    for (var i = 0; i < hosts.length; i++) {
      if (hosts[i].__qwissit) continue;
      hosts[i].__qwissit = new Widget(hosts[i]);
    }
  }

  window.QwissitWidget = {
    version: 1,
    scan: scan,
    /** Called by pool.js */
    pool: deliver,
    /** Re-render one container after its data-* attributes changed (used by the widget builder) */
    render: function (host) {
      host.__qwissit = new Widget(host);
    }
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', scan);
  } else {
    scan();
  }
})();
