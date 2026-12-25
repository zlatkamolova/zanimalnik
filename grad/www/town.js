'use strict';
const $ = selector => document.querySelector(selector);
const game = $('#game');
const place = document.body.dataset.place;
const lessons = [
  ['В овощната градина', 'Какво расте на дърво?', ['Ябълка', 'Чорап', 'Круша'], 1,
    'Този плод наистина расте на дърво. Потърси нещо за обуване.',
    'Отлично грешен отговор! Как ще познаеш, че чорапите са узрели?'],
  ['Шумна сутрин', 'Кой може да те събуди с шум?', ['Будилник', 'Петел', 'Сянката ти'], 2,
    'Това може да те събуди. Кой те следва съвсем тихо?',
    'Покажи как звъни сянката на будилника. Условието е никой да не те чуе!'],
  ['Тайната на джоба', 'Какво можеш да сложиш в джоба си?', ['Целия вторник', 'Копче', 'Сгънато листче'], 0,
    'Това се побира в джоба. Потърси нещо от календара.',
    'В сряда от джоба ти изпада вторник. Колко пъти ще имаш час по рисуване тази седмица?'],
  ['Обядът на директора', 'Какво можеш да ядеш с лъжица?', ['Супа', 'Сладолед', 'Ехо'], 2,
    'Това си е за ядене. Кое можеш само да чуеш?',
    'Кажи „ам“ в празна купа. Сега отговори като ехото. Колко хапки изяде?'],
  ['Голямото междучасие', 'Какво може да се разтопи на слънце?', ['Снежен човек', 'Домашното по математика', 'Ледено кубче'], 1,
    'Потърси онова, което ще трябва да предадеш утре.',
    'Вече имаш ново оправдание! Обясни защо е останала само локвичка с две цифри и един знак плюс.']
];
const cases = [
  ['Кой надникна?', 'Само един е надникнал в кутията. Никой не е казвал как е украсена тортата. Кой се издаде?',
    ['Мечо — „Бях в градината.“', 'Зайо — „Видях Мечо навън.“', 'Пинго — „Дори не съм пипал черешката отгоре!“'], 2,
    'Кой знае какво има върху тортата?', 'Пинго знае за черешката! Значи е надникнал. Дали е взел тортата? Това още не знаем.'],
  ['Следи в калта', 'Под прозореца Пинго видял две успоредни следи от тесни колела. С какво са отнесли тортата?',
    ['С балон', 'С количка с две колела едно до друго', 'С големи ботуши'], 1,
    'Потърси нещо, което се търкаля.', 'Количката е оставила две следи. В калта между тях има и отпечатък от малка лапа.'],
  ['На разклона', 'От моста тръгват три пътеки. Търсиш две следи от колела и малки лапи заедно. Накъде да тръгнеш?',
    ['Към парка има само лапи.', 'Към реката има само следи от колела.', 'Към кметството има и от двете.'], 2,
    'По коя пътека ще видиш и двете улики?', 'Пред кметството стои количката. На дръжката има сметана. Мърчо твърди, че само я е извел на разходка.'],
  ['Високият рафт', 'В кметството има бележка на най-горния рафт. Само най-високият може да я свали. Мечо е по-висок от Зайо, а Зайо е по-висок от Пинго. Кой ще помогне?',
    ['Мечо', 'Пинго', 'Зайо'], 0, 'Кой е по-висок дори от Зайо?', 'Мечо сваля бележката. Почеркът е на Мърчо. Подписал се е с лапа в шоколад.'],
  ['Последната улика', 'На бележката пише „Скрих тортата на студено. Там свети само когато отвориш вратата.“ Къде е тортата?',
    ['Във фурната', 'В хладилника', 'В шкафа с чорапи'], 1,
    'Къде държиш прясното мляко?', 'Тортата е цяла! Мърчо я е прибрал, за да не се разтопи глазурата. Забравил е къде е оставил бележката.']
];
const baskets = [
  ['Мърчо и жабата', [['Балон', 3], ['Два чорапа по 2', 4], ['Невидима жаба', 1]], 10, 1, 'Г-н Мошеников въздъхна. „Все забравям, че жабата е невидима, и я броя два пъти.“'],
  ['Тихият подарък на Зайо', [['Пакет тишина', 2], ['Малка буря', 1]], 5, 2, 'Този път е точно! Само че бурята вече е отворила пакета с тишината.'],
  ['Октоподът на пазар', [['Шапка за октопод', 2], ['Осем ръкавици по 1', 8]], 20, 9, 'Г-н Мошеников брои на пръсти. Добре, че октоподът е наблизо.'],
  ['Мечо има гости', [['Буркан мед', 6], ['Три лъжици по 2', 6]], 15, 4, 'Този път има една жълтица в повече. Мечо я върна и си облиза и трите лъжици.'],
  ['Покупките на Пинго', [['Карта на морето', 7], ['Два билета по 3', 6], ['Стъкло за очила', 2]], 20, 5, 'Точно! Пинго намери и очилата. Бяха на носа на г-н Мошеников.']
];
const coins = n => n === 1 ? '1 жълтица' : n + ' жълтици';
function shopping([title,items,paid,offer,joke], i) {
  const total = items.reduce((sum, item) => sum + item[1], 0);
  const correct = paid - total;
  const choices = [correct - 1, correct + 1];
  choices.splice(i % 3, 0, correct);
  return [title, 'Получаваш ' + coins(offer) + '. Колко трябва да е рестото?', choices.map(coins), i % 3,
    'Покупките струват ' + coins(total) + '. Колко остават от ' + paid + '?',
    paid + ' − ' + total + ' = ' + coins(correct) + '. ' + joke];
}
const drawings = [
  ['Нарисувай кой се излюпи. Добави нещо, което го прави различен от всички други.', 'M143 253 Q116 212 144 152 L172 177 L197 142 L223 177 L251 150 L276 179 L313 150 Q346 221 302 256 Q280 280 220 281 Q164 280 143 253Z'],
  ['Създанието намери шапка. Какво извади от нея вместо заек?', 'M138 181 L156 273 Q224 297 301 273 L320 181 M138 181 C34 146 417 146 320 181 Q220 213 138 181 M151 236 Q230 258 306 236'],
  ['Следите водят до нов приятел. Нарисувай го и му дай име.', 'M70 244 q-28 3 -22 -21 t34 1 t-12 20 M115 202 q-27 4 -19 -20 t31 2 t-12 18 M166 228 q-27 3 -23 -20 t33 0 t-10 20 M210 182 q-23 4 -19 -20 t32 0 t-13 20'],
  ['Двамата потеглиха с лодка. Нарисувай от какво са направили платното.', 'M72 201L380 201L322 270H130Z M221 201V42 M61 271q20 -14 40 0t40 0t40 0t40 0t40 0t40 0t40 0t40 0'],
  ['Зад тази врата има празник. Дорисувай вратата и покажи кой ги посреща!', 'M82 267V103 Q82 30 157 30 H270 M82 265 H373 M82 103L33 60V211L82 267 M53 162a4 4 0 1 1 1 0']
];
const chapters = ['Излюпването', 'Шапката', 'По следите', 'На път', 'Тайната врата'];
const tasks = {school: lessons, case: cases, store: baskets.map(shopping), art: drawings}[place];
const pages = drawings.map(() => []);
let round = 0;
function button(label, type, act) {
  const b = document.createElement('button');
  b.type = 'button'; b.className = type; b.textContent = label;
  b.addEventListener('click', act);
  return b;
}
const endings = {
  school: 'Вече можеш да преподаваш щуротии. Задай свой въпрос на приятел. Ще успее ли да отговори грешно?',
  case: 'Случаят е разкрит! Коя улика показа, че Пинго е видял тортата, но не доказа, че я е взел?',
  store: 'Касата излезе точно. Измисли две стоки, които заедно струват 10 жълтици, и отвори свой магазин.'
};
function next() {
  round++;
  if (round < tasks.length) return show();
  game.className = 'end';
  game.innerHTML = '<img alt="" src="../assets/marcho.svg"><h2 tabindex="-1">Браво, справи се!</h2><p></p>';
  game.querySelector('p').textContent = endings[place];
  game.append(button('Играй отново','go', () => { round = 0; show(); }));
  game.querySelector('h2').focus();
}
function quiz([title, prompt, choices, correct, hint, success]) {
  const receipt = place === 'store' ? '<div class="receipt">' +
    baskets[round][1].map(([name,price]) => '<div><span>'+name+'</span><b>'+price+'</b></div>').join('') +
    '<div><span>Плащаш с</span><b>'+coins(baskets[round][2])+'</b></div></div>' : '';
  game.innerHTML = '<h2 tabindex="-1"></h2>' + receipt + '<p class="intro"></p><div class="answers"></div><div class="feedback" role="status"></div>';
  game.querySelector('h2').textContent = title;
  $('.intro').textContent = (place === 'school' ? 'Отговори грешно! ' : '') + prompt;
  choices.forEach((name, i) => {
    const b = button(name, 'pick', () => {
      if (i !== correct) {
        b.classList.add('tried');
        $('.feedback').textContent = hint;
        return;
      }
      b.classList.add('good');
      for (const option of $('.answers').children) option.disabled = true;
      $('.feedback').textContent = success;
      const go = button(round === tasks.length - 1 ? 'Завърши' : 'Продължи →', 'go', next);
      game.append(go); go.focus({preventScroll:true});
      go.scrollIntoView({block:'nearest'});
    });
    $('.answers').append(b);
  });
}
function studio() {
  game.innerHTML = '<h2 tabindex="-1"></h2><p class="intro"></p><canvas width="920" height="600" aria-label="Лист за рисуване"></canvas><div class="colors"></div><div class="tools"></div><p role="status" id="notice"></p>';
  game.querySelector('h2').textContent = chapters[round];
  const [prompt, path] = drawings[round];
  $('.intro').textContent = prompt;
  const sheet = $('canvas'), ctx = sheet.getContext('2d');
  ctx.scale(2,2); ctx.lineJoin = ctx.lineCap = 'round';
  let ink, active;
  const strokes = pages[round];
  function paint() {
    ctx.fillStyle = 'white'; ctx.fillRect(0,0,460,300);
    ctx.strokeStyle = '#513424'; ctx.lineWidth = 4;
    ctx.stroke(new Path2D(path));
    for (const {color,points} of strokes) {
      ctx.strokeStyle = color; ctx.lineWidth = 5; ctx.beginPath();
      ctx.moveTo(...points[0]); ctx.lineTo(points[0][0]+.01,points[0][1]);
      for (const point of points) ctx.lineTo(...point);
      ctx.stroke();
    }
  }
  const palette = {'Синьо':'#2454a8','Червено':'#d63030','Оранжево':'#f68421','Жълто':'#f4c51d','Зелено':'#208954','Лилаво':'#7f3d9b','Черно':'#282323'};
  for (const [name,color] of Object.entries(palette)) {
    const b = button('', 'color', () => {
      ink = color;
      for (const option of $('.colors').children) option.setAttribute('aria-pressed',String(option===b));
    });
    b.title = name; b.setAttribute('aria-label',name); b.style.background = color;
    $('.colors').append(b);
  }
  $('.color').click();
  function point(e) {
    const box = sheet.getBoundingClientRect();
    return [(e.clientX-box.left)*460/box.width,(e.clientY-box.top)*300/box.height];
  }
  sheet.onpointerdown = e => {
    if (active !== undefined) return;
    sheet.setPointerCapture(e.pointerId); active = e.pointerId;
    strokes.push({color:ink,points:[point(e)]}); paint();
  };
  sheet.onpointermove = e => {
    if (active!==e.pointerId) return;
    strokes.at(-1).points.push(point(e)); paint();
  };
  sheet.onlostpointercapture = e => { if (active === e.pointerId) active = undefined; };
  $('.tools').append(button('↶ Върни', 'tool', () => { strokes.pop();paint(); }),
    button('Запази рисунка','tool', () => {
      const a = document.createElement('a');
      a.href = sheet.toDataURL(); a.download = 'gradcheto-'+(round+1)+'.png'; a.click();
      $('#notice').textContent='Рисунката се сваля на твоето устройство.';
     }), button('Печат на рисунка', 'tool', () => window.print()));
  if (round > 0) $('.tools').append(button('← Предишен', 'tool', () => { round--; show(); }));
  $('.tools').append(button(round === drawings.length - 1 ? 'Към първия лист' : 'Следващ лист →', 'go', () => {
    round = (round + 1) % drawings.length;
    show();
  }));
  paint();
}
function show(focus = true) {
  game.className = '';
  $('#round').textContent = (round + 1) + ' от ' + tasks.length;
  $('#steps').innerHTML = tasks.map((_, i) => i <= round ? '<span class="active"></span>' : '<span></span>').join('');
  if (place === 'art') studio();
  else quiz(tasks[round]);
  if (focus) {
    game.querySelector('h2').focus({preventScroll:true});
    $('#progress').scrollIntoView({block:'nearest'});
    if (game.getBoundingClientRect().top < 0) $('#progress').scrollIntoView();
  }
}
show(false);
