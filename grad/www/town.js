'use strict';
const $ = selector => document.querySelector(selector);
const dialog = $('dialog');
const game = $('#game');
const titles = {
  school: 'Академия за грешни отговори',
  case: 'Детективска агенция',
  store: 'Магазинът на г-н Мошеников',
  art: 'Довърши белята'
};
const lessons = [
  ['Какво расте на дърво? Дай ми грешен отговор!', ['Ябълка', 'Чорап', 'Круша'], 1,
    'Този плод наистина расте на дърво. Потърси нещо за обуване.',
    'Отлично грешен отговор! Ако отглеждаш чорапи, как ще познаеш, че са узрели?'],
  ['Кой може да те събуди с шум? Пак отговори грешно!', ['Будилник', 'Петел', 'Сянката ти'], 2,
    'От това наистина можеш да подскочиш сутрин. Кой те следва съвсем тихо?',
    'Точно така! Как ли звъни сянката на будилника? Покажи с пантомима.'],
  ['Какво можеш да сложиш в джоба си? Грешният отговор печели!', ['Целия вторник', 'Копче', 'Сгънато листче'], 0,
    'Това се побира в джоба. Потърси нещо от календара.',
    'Правилно! А сега измисли оправдание защо в сряда от джоба ти е изпаднал целият вторник.']
];
const cases = [
  ['Само един е надникнал в кутията с тортата. Никой не е казвал как е украсена. Кой се издаде?',
    ['Мечо — „Бях в градината.“', 'Зайо — „Видях Мечо навън.“', 'Пинго — „Дори не съм пипал черешката отгоре!“'], 2,
    'Чуй ги пак. Кой знае какво има върху тортата?',
    'Пинго знае за черешката! Доказахме, че е надникнал. Остава да разберем кой изяде тортата.'],
  ['Край кутията има локва. От нея до кметството водят две тесни следи без стъпки. Как са отнесли тортата?',
    ['С балон', 'С количка на колела', 'С големи ботуши'], 1,
    'Потърси две колела, които се търкалят едно до друго.',
    'Точно така! До вратата на кметството има количка. Мърчо твърди, че само е возил сметаната на разходка.'],
  ['Зайо е по-висок от Пинго. Мечо е по-висок от Зайо. Само най-високият стига горния рафт. Кой скри чинията там?',
    ['Мечо', 'Пинго', 'Зайо'], 0,
    'Подреди ги от най-ниския. Започни с Пинго.',
    'Мечо е най-висок! На чинията има бележка „Поделихме си тортата. За детектива остана загадката.“']
];
const baskets = [
  [['Балон', 3], ['Два чорапа по 2', 4], ['Невидима жаба', 1], 10, 1, 'Търговецът въздъхна. „Все забравям, че жабата е невидима, и я броя два пъти.“'],
  [['Пакет тишина', 2], ['Малка буря', 1], 5, 2, 'Този път е точно! Само че бурята вече е отворила пакета с тишината.'],
  [['Шапка за октопод', 2], ['Осем ръкавици по 1', 8], 20, 9, 'Десет жълтици! Г-н Мошеников брои на пръсти. Добре, че октоподът е наблизо.']
];
const drawings = [
  ['От яйцето се подава… Довърши белята!', 'M143 253 Q116 212 144 152 L172 177 L197 142 L223 177 L251 150 L276 179 L313 150 Q346 221 302 256 Q280 280 220 281 Q164 280 143 253Z'],
  ['От тази шапка излезе нещо. Със сигурност не е заек.', 'M138 181 L156 273 Q224 297 301 273 L320 181 M138 181 C34 146 417 146 320 181 Q220 213 138 181 M151 236 Q230 258 306 236'],
  ['Някой е оставил тези стъпки. Нарисувай го!', 'M70 244 q-28 3 -22 -21 t34 1 t-12 20 M115 202 q-27 4 -19 -20 t31 2 t-12 18 M166 228 q-27 3 -23 -20 t33 0 t-10 20 M210 182 q-23 4 -19 -20 t32 0 t-13 20']
];
let place, round;
function button(label, type, act) {
  const b = document.createElement('button');
  b.type = 'button'; b.className = type; b.textContent = label;
  b.addEventListener('click', act);
  return b;
}
function next() {
  if (round === 2) { dialog.close(); return; }
  round++; show();
  $('#name').focus();
}
function quiz([prompt, choices, correct, hint, success], receipt = '') {
  game.innerHTML = receipt + '<p class="intro"></p><div class="answers"></div><div class="feedback" role="status"></div>';
  $('.intro').textContent = prompt;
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
      const go = button(round === 2 ? 'Към площада' : 'Продължи →', 'go', next);
      game.append(go); go.focus({preventScroll:true});
      go.scrollIntoView({block:'nearest'});
    });
    $('.answers').append(b);
  });
}
function store() {
  const items = baskets[round].slice();
  const success = items.pop(), offer = items.pop(), paid = items.pop();
  const total = items.reduce((sum,item) => sum + item[1],0), correct = paid - total;
  const receipt = '<div class="receipt">' + items.map(([name,price]) =>
    '<div><span>' + name + '</span><b>' + price + '</b></div>').join('') +
    '<div><span>Плащаш с</span><b>' + paid + ' жълтици</b></div></div>';
  const choices = [correct - 1, correct + 1];
  choices.splice(round, 0, correct);
  quiz(['Г-н Мошеников ти връща ' + (offer===1?'1 жълтица':offer+' жълтици') + '. Колко трябва да получиш?',
    choices.map(n => n===1?'1 жълтица':n+' жълтици'),choices.indexOf(correct),
    'Покупките струват ' + total + ' жълтици. Колко остават от ' + paid + '?', success], receipt);
}
function studio() {
  game.innerHTML = '<p class="intro"></p><canvas width="920" height="600" aria-label="Лист за рисуване"></canvas><div class="colors"></div><div class="tools"></div><p role="status" id="notice"></p>';
  const [prompt, path] = drawings[round];
  $('.intro').textContent = prompt;
  const sheet = $('canvas'), ctx = sheet.getContext('2d');
  ctx.scale(2,2); ctx.lineJoin = ctx.lineCap = 'round';
  let ink, active, strokes = [];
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
    }),button(round === 2 ? 'Към площада' : 'Следващ лист →','go',next));
  paint();
}
function show() {
  $('#round').textContent = (round+1)+' от 3';
  $('#name').textContent = titles[place];
  $('#name').tabIndex = -1;
  if (place === 'school') quiz(lessons[round]);
  if (place === 'case') quiz(cases[round]);
  if (place === 'store') store();
  if (place === 'art') studio();
  dialog.scrollTop = 0;
}
for (const door of document.querySelectorAll('.house')) {
  door.onclick = () => {
    $('.speech').classList.remove('show');
    place = door.dataset.id; round = 0;
    dialog.showModal(); show();
  };
}
$('#back').onclick = () => dialog.close();
const phrases = [
  'Аз съм Мърчо. Тук всички ме слушат. Особено когато спят.',
  'На важно заседание съм. Заседнах на слънце.',
  'Ти нямаш ли домашни?',
  'Обявявам днешния ден за утре. Така и двамата сме свободни.',
  'Провери господин Мошеников. Продаде ми невидима жаба. Дали още е тук?'
];
let taps = 0;
$('#cat').onclick = () => {
  $('#meow').textContent = phrases[taps++ % phrases.length];
  $('.speech').classList.add('show');
};
document.addEventListener('click',e => {
  if (!e.target.closest('#cat,.speech')) $('.speech').classList.remove('show');
});
